<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\RegisterTenantRequest;
use App\Http\Requests\Tenant\UpdateTenantRequest;
use App\Http\Resources\TenantResource;
use App\Http\Resources\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class TenantController extends Controller
{
    /**
     * POST /api/v1/tenants/register  (público)
     * Crea un negocio nuevo y su usuario administrador (RF-01.1).
     */
    public function register(RegisterTenantRequest $request): JsonResponse
    {
        $data = $request->validated();

        [$tenant, $admin] = DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
                'is_active' => true,
            ]);

            // tenant_id explícito: aún no hay contexto de tenant en esta petición.
            $admin = User::create([
                'tenant_id' => $tenant->id,
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => $data['admin_password'],
                'role' => User::ROLE_ADMIN,
            ]);

            return [$tenant, $admin];
        });

        return response()->json([
            'tenant' => (new TenantResource($tenant))->resolve(),
            'user' => (new UserResource($admin))->resolve(),
            'access_token' => JWTAuth::fromUser($admin),
            'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
        ], 201);
    }

    /**
     * GET /api/v1/tenant  (RF-01.3)
     */
    public function show(): TenantResource
    {
        return new TenantResource(Tenancy::current());
    }

    /**
     * PATCH /api/v1/tenant  (RF-01.4, solo admin)
     * Los settings se FUSIONAN con los existentes (no hace falta reenviarlos todos).
     */
    public function update(UpdateTenantRequest $request): TenantResource
    {
        $tenant = Tenancy::current();
        $data = $request->validated();

        if (array_key_exists('settings', $data)) {
            $data['settings'] = array_replace_recursive($tenant->settings ?? [], $data['settings']);

            // Las listas se reemplazan completas (array_replace_recursive las mezclaría por índice)
            if (isset($request->validated()['settings']['delivery_zone']['neighborhoods'])) {
                $data['settings']['delivery_zone']['neighborhoods'] = $request->validated()['settings']['delivery_zone']['neighborhoods'];
            }
        }

        $tenant->update($data); // Tenant::booted() invalida la caché del negocio

        return new TenantResource($tenant->refresh());
    }

    private function uniqueSlug(string $base): string
    {
        $slug = Str::slug($base);
        $candidate = $slug;

        while (Tenant::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $slug . '-' . Str::lower(Str::random(4));
        }

        return $candidate;
    }
}
