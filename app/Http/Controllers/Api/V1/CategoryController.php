<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Categorías del menú.
 * - Lectura: cualquier rol autenticado (los no-admin solo ven las activas).
 * - Escritura: solo admin (middleware role:admin en las rutas).
 * El TenantScope garantiza que {category} de otro tenant devuelve 404.
 */
class CategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Category::query()->orderBy('sort_order')->orderBy('name');

        if ($request->user()->isAdmin()) {
            $query->withCount('products')
                ->when(
                    $request->has('is_active'),
                    fn ($q) => $q->where('is_active', $request->boolean('is_active'))
                );
        } else {
            $query->active();
        }

        return CategoryResource::collection($query->get());
    }

    public function show(Request $request, Category $category): CategoryResource
    {
        abort_if(! $request->user()->isAdmin() && ! $category->is_active, 404);

        return new CategoryResource($category);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create(array_merge(
            ['is_active' => true, 'sort_order' => 0],
            $request->validated()
        ));

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    public function update(UpdateCategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());

        return new CategoryResource($category->refresh());
    }

    public function toggle(Category $category): CategoryResource
    {
        $category->update(['is_active' => ! $category->is_active]);

        return new CategoryResource($category->refresh());
    }

    public function destroy(Category $category): JsonResponse|Response
    {
        if ($category->products()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar una categoría que tiene productos. Muévelos o elimínalos primero.',
            ], 409);
        }

        $category->delete(); // soft delete

        return response()->noContent();
    }
}
