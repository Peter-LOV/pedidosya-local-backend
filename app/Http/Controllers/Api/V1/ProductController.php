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

/**
 * Productos del catálogo.
 * - Lectura: cualquier rol autenticado (los no-admin solo ven productos activos).
 * - Escritura: solo admin.
 */
class ProductController extends Controller
{
    /**
     * GET /products?category_id=&search=&is_active=&per_page=
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $isAdmin = $request->user()->isAdmin();

        $products = Product::query()
            ->with('category') // eager loading: evita N+1 (RNF-03.3)
            ->when(! $isAdmin, fn ($q) => $q->active())
            ->when($isAdmin && $request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->query('category_id'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->query('search'), function ($q, $term) {
                $term = addcslashes((string) $term, '%_\\');
                $q->where('name', 'like', "%{$term}%");
            })
            ->orderBy('name')
            ->paginate(min(max((int) $request->query('per_page', 15), 1), 50));

        return ProductResource::collection($products);
    }

    public function show(Request $request, Product $product): ProductResource
    {
        abort_if(! $request->user()->isAdmin() && ! $product->is_active, 404);

        return new ProductResource($product->load('category'));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create(array_merge(
            ['is_active' => true],
            $request->validated()
        ));

        return (new ProductResource($product->load('category')))->response()->setStatusCode(201);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());

        return new ProductResource($product->refresh()->load('category'));
    }

    public function toggle(Product $product): ProductResource
    {
        $product->update(['is_active' => ! $product->is_active]);

        return new ProductResource($product->refresh()->load('category'));
    }

    public function destroy(Product $product): Response
    {
        $product->delete(); // soft delete: los pedidos históricos conservarán la referencia

        return response()->noContent();
    }
}
