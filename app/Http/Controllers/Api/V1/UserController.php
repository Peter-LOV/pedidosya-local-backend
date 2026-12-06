<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Gestión de usuarios del tenant (solo admin).
 * Gracias al TenantScope, {user} de otro tenant devuelve 404 (anti-IDOR).
 */
class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $users = User::query()
            ->when($request->query('role'), fn ($q, $role) => $q->where('role', $role))
            ->orderBy('name')
            ->paginate(15);

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = User::create($request->validated());

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource|JsonResponse
    {
        $data = $request->validated();

        if ($user->is($request->user()) && isset($data['role']) && $data['role'] !== User::ROLE_ADMIN) {
            return response()->json([
                'message' => 'No puedes quitarte a ti mismo el rol de administrador.',
            ], 422);
        }

        $user->update($data);

        return new UserResource($user->refresh());
    }
}
