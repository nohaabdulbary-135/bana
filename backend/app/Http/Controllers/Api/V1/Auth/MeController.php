<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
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

    public function logout(Request $request): JsonResponse
    {
        $this->customer($request)->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function logoutEverywhere(Request $request): JsonResponse
    {
        $this->customer($request)->tokens()->delete();

        return response()->json(null, 204);
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
