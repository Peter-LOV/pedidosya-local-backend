<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;

/**
 * AuthController
 *
 * Todas las rutas públicas de este controlador necesitan el contexto de tenant
 * (header X-Tenant), porque el email solo es único dentro de cada negocio.
 */
class AuthController extends Controller
{
    /**
     * POST /api/v1/auth/register  (cliente final)
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            ...$request->validated(),
            'role' => User::ROLE_CLIENTE, // el auto-registro SIEMPRE es cliente
        ]);

        $token = auth('api')->login($user);

        return $this->tokenResponse($token, $user, 201);
    }

    /**
     * POST /api/v1/auth/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $tenant = Tenancy::current(); // lanza 400 si no hay X-Tenant

        $token = auth('api')->attempt($request->only('email', 'password'));

        if (! $token) {
            Log::warning('auth.login_failed', [
                'tenant_id' => $tenant->id,
                'email' => $request->input('email'),
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Credenciales inválidas.'], 401);
        }

        Log::info('auth.login_ok', [
            'tenant_id' => $tenant->id,
            'user_id' => auth('api')->id(),
        ]);

        return $this->tokenResponse($token, auth('api')->user());
    }

    /**
     * POST /api/v1/auth/refresh
     * Acepta un token vencido siempre que esté dentro de JWT_REFRESH_TTL.
     */
    public function refresh(): JsonResponse
    {
        try {
            $token = auth('api')->refresh();
        } catch (JWTException $e) {
            return response()->json([
                'message' => 'Token inválido o expirado. Inicia sesión nuevamente.',
            ], 401);
        }

        return $this->tokenResponse($token);
    }

    /**
     * POST /api/v1/auth/logout  (invalida el token actual)
     */
    public function logout(): JsonResponse
    {
        auth('api')->logout(true);

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    /**
     * GET /api/v1/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => (new UserResource($request->user()))->resolve(),
            'tenant' => [
                'id' => Tenancy::current()->id,
                'name' => Tenancy::current()->name,
                'slug' => Tenancy::current()->slug,
            ],
        ]);
    }

    private function tokenResponse(string $token, ?User $user = null, int $status = 200): JsonResponse
    {
        $payload = [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
        ];

        if ($user) {
            $payload['user'] = (new UserResource($user))->resolve();
        }

        return response()->json($payload, $status);
    }
}
