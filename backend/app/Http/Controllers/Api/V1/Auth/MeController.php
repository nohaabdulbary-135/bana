<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\AccountDeleter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in customer's own profile and sessions.
 */
class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => (new CustomerResource($this->customer($request)))->resolve($request)]);
    }

    public function update(ProfileRequest $request): JsonResponse
    {
        $customer = $this->customer($request);
        $customer->update($request->validated());

        return response()->json(['data' => (new CustomerResource($customer))->resolve($request)]);
    }

    /**
     * Deletes the account (App Store rule). The customer types the confirmation word shown in the app.
     * With an order still in progress the request is accepted (202) and finished by `bana:finish-account-deletions`.
     */
    public function destroy(Request $request, AccountDeleter $deleter): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'string', 'in:حذف']]);
        $customer = $this->customer($request);

        if (! $deleter->request($customer)) {
            return response()->json(['data' => (new CustomerResource($customer))->resolve($request)], 202);
        }

        return response()->json(null, 204);
    }

    /** The customer changed their mind before the open orders finished. */
    public function keep(Request $request, AccountDeleter $deleter): JsonResponse
    {
        $customer = $this->customer($request);
        $deleter->cancelRequest($customer);

        return response()->json(['data' => (new CustomerResource($customer))->resolve($request)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->customer($request)->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function logoutEverywhere(Request $request): JsonResponse
    {
        $this->customer($request)->tokens()->delete();
        // Signed out everywhere means no device should keep getting this customer's notifications.
        $this->customer($request)->pushTokens()->delete();

        return response()->json(null, 204);
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
