<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PushToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The signed-in customer's inbox and push tokens. Every query goes through the customer.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        // `per_page=0` returns only `meta.unread` (a cheap badge count); the list never exceeds 50.
        $limit = min(max($request->integer('per_page', 50), 0), 50);

        return response()->json([
            'data' => $customer->notifications()->latest()->limit($limit)->get()->map(fn (DatabaseNotification $n): array => [
                'id' => $n->id,
                'title' => $n->data['title'],
                'body' => $n->data['body'],
                'data' => $n->data['data'] ?? [],
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at->toIso8601String(),
            ]),
            'meta' => ['unread' => $customer->unreadNotifications()->count()],
        ]);
    }

    public function read(Request $request, ?string $id = null): JsonResponse
    {
        $query = $this->customer($request)->unreadNotifications();
        $id === null ? $query->update(['read_at' => now()]) : $query->whereKey($id)->update(['read_at' => now()]);

        return response()->json(null, 204);
    }

    public function storeToken(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255', 'regex:/^(Expo|Exponent)PushToken\[.+\]$/'], 'platform' => ['nullable', 'string', 'max:20']]);

        // A device that changes account keeps one row: the token moves to the signed-in customer.
        PushToken::updateOrCreate(['token' => $data['token']], ['customer_id' => $this->customer($request)->id, 'platform' => $data['platform'] ?? null]);

        return response()->json(null, 204);
    }

    public function destroyToken(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string']]);
        $this->customer($request)->pushTokens()->where('token', $data['token'])->delete();

        return response()->json(null, 204);
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
