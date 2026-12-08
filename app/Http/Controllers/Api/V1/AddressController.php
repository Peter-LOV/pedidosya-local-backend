<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Address\StoreAddressRequest;
use App\Http\Requests\Address\UpdateAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Libreta de direcciones del cliente autenticado (RF-05.2).
 * Cada cliente solo ve y edita las suyas: una dirección ajena responde 404.
 */
class AddressController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $addresses = Address::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->orderBy('label')
            ->get();

        return AddressResource::collection($addresses);
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $address = DB::transaction(function () use ($user, $data) {
            // La primera dirección siempre es la predeterminada
            $makeDefault = ($data['is_default'] ?? false)
                || ! Address::query()->where('user_id', $user->id)->exists();

            if ($makeDefault) {
                Address::query()->where('user_id', $user->id)->update(['is_default' => false]);
            }

            return Address::create([...$data, 'user_id' => $user->id, 'is_default' => $makeDefault]);
        });

        return (new AddressResource($address))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $address): AddressResource
    {
        return new AddressResource($this->owned($request, $address));
    }

    public function update(UpdateAddressRequest $request, int $address): AddressResource
    {
        $model = $this->owned($request, $address);
        $data = $request->validated();

        DB::transaction(function () use ($request, $model, $data) {
            if (! empty($data['is_default'])) {
                Address::query()->where('user_id', $request->user()->id)->update(['is_default' => false]);
            }

            $model->update($data);
        });

        return new AddressResource($model->refresh());
    }

    public function destroy(Request $request, int $address): Response
    {
        $this->owned($request, $address)->delete();

        return response()->noContent();
    }

    private function owned(Request $request, int $id): Address
    {
        return Address::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);
    }
}
