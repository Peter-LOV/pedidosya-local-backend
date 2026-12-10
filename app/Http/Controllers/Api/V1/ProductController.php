<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Productos del catálogo.
 * - Lectura: cualquier rol autenticado (los no-admin solo ven productos activos).
 * - Escritura: solo admin.
 */
class ProductController extends Controller
{
    /**
     * GET /products?category_id=&tag=&search=&is_active=&per_page=
     *
     * search usa ILIKE (comparación sin distinguir mayúsculas, propia de PostgreSQL).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $isAdmin = $request->user()->isAdmin();

        $products = Product::query()
            ->with(['category', 'tags']) // eager loading: evita N+1 (RNF-03.3)
            ->when(! $isAdmin, fn ($q) => $q->active())
            ->when($isAdmin && $request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->query('category_id'), fn ($q, $id) => $q->where('category_id', (int) $id))
            ->when($request->query('tag'), fn ($q, $slug) => $q->withTag((string) $slug))
            ->when($request->query('search'), function ($q, $term) {
                $term = addcslashes((string) $term, '%_\\');
                $q->where('name', 'ilike', "%{$term}%");
            })
            ->orderBy('name')
            ->paginate(min(max((int) $request->query('per_page', 15), 1), 50));

        return ProductResource::collection($products);
    }

    public function show(Request $request, Product $product): ProductResource
    {
        abort_if(! $request->user()->isAdmin() && ! $product->is_active, 404);

        return new ProductResource($product->load(['category', 'tags']));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $data = $request->validated();
        $tagIds = $data['tag_ids'] ?? null;
        unset($data['tag_ids']);

        $product = DB::transaction(function () use ($data, $tagIds) {
            $product = Product::create(array_merge(['is_active' => true], $data));

            if ($tagIds !== null) {
                $product->syncTags($tagIds); // tabla puente product_tag (N:M)
            }

            return $product;
        });

        return (new ProductResource($product->load(['category', 'tags'])))->response()->setStatusCode(201);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $data = $request->validated();
        $tagIds = $data['tag_ids'] ?? null;
        unset($data['tag_ids']);

        DB::transaction(function () use ($product, $data, $tagIds) {
            $product->update($data);

            if ($tagIds !== null) {
                $product->syncTags($tagIds);
            }
        });

        return new ProductResource($product->refresh()->load(['category', 'tags']));
    }

    public function toggle(Product $product): ProductResource
    {
        $product->update(['is_active' => ! $product->is_active]);

        return new ProductResource($product->refresh()->load(['category', 'tags']));
    }

    public function destroy(Product $product): Response
    {
        $product->delete(); // soft delete: los pedidos históricos conservarán la referencia

        return response()->noContent();
    }
}
