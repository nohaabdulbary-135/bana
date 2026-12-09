<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in customer's saved addresses. Every query goes through the customer, so another customer's id is a 404.
 */
class AddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $addresses = $this->customer($request)->addresses()->orderByDesc('is_default')->orderByDesc('id')->get();

        return response()->json(['data' => AddressResource::collection($addresses)->resolve($request)]);
    }

    public function store(AddressRequest $request): JsonResponse
    {
        $customer = $this->customer($request);

        if ($customer->addresses()->count() >= Address::MAX_PER_CUSTOMER) {
            throw ValidationException::withMessages(['street' => 'وصلت للحد الأقصى من العناوين، احذف عنوانًا قبل إضافة آخر.']);
        }

        $address = DB::transaction(function () use ($customer, $request): Address {
            $makeDefault = $request->boolean('is_default') || ! $customer->addresses()->exists();

            if ($makeDefault) {
                $customer->addresses()->update(['is_default' => false]);
            }

            return $customer->addresses()->create([...$request->safe()->except('is_default'), 'is_default' => $makeDefault]);
        });

        return response()->json(['data' => (new AddressResource($address))->resolve($request)], 201);
    }

    public function update(AddressRequest $request, int $address): JsonResponse
    {
        $customer = $this->customer($request);
        $record = $customer->addresses()->findOrFail($address);

        DB::transaction(function () use ($customer, $record, $request): void {
            $record->fill($request->safe()->except('is_default'))->save();

            // The default can only move to another address, never be switched off on its own.
            if ($request->boolean('is_default') && ! $record->is_default) {
                $customer->addresses()->update(['is_default' => false]);
                $record->update(['is_default' => true]);
            }
        });

        return response()->json(['data' => (new AddressResource($record->refresh()))->resolve($request)]);
    }

    public function destroy(Request $request, int $address): JsonResponse
    {
        $customer = $this->customer($request);
        $record = $customer->addresses()->findOrFail($address);

        DB::transaction(function () use ($customer, $record): void {
            $wasDefault = $record->is_default;
            $record->delete();

            if ($wasDefault) {
                $customer->addresses()->latest('id')->first()?->update(['is_default' => true]);
            }
        });

        return response()->json(null, 204);
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
