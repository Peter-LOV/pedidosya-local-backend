<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Etiquetas del menú (relación N:M con productos).
 * Lectura: cualquier rol. Escritura: admin.
 */
class TagController extends Controller
{
    /** GET /tags */
    public function index(): AnonymousResourceCollection
    {
        return TagResource::collection(
            Tag::query()->withCount('products')->orderBy('name')->get()
        );
    }

    /** POST /tags  {"name": "Vegano"} */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
        ]);

        $slug = Str::slug($data['name']);

        validator(['slug' => $slug], [
            'slug' => ['required', Rule::unique('tags', 'slug')->where('tenant_id', Tenancy::id())],
        ], [
            'slug.required' => 'El nombre de la etiqueta no es válido.',
            'slug.unique' => 'Ya existe una etiqueta con ese nombre.',
        ])->validate();

        $tag = Tag::create(['name' => $data['name'], 'slug' => $slug]);

        return (new TagResource($tag))->response()->setStatusCode(201);
    }

    /** DELETE /tags/{tag}  (se quita de los productos: ON DELETE CASCADE en la tabla puente) */
    public function destroy(Tag $tag): Response
    {
        $tag->delete();

        return response()->noContent();
    }
}
