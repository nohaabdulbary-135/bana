<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckCouponRequest;
use App\Http\Requests\PlaceOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Notifications\OrderStatusNotification;
use App\Services\OrderPlacer;
use App\Services\StaffAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in customer's orders. Every lookup goes through the customer, so another customer's order is a 404.
 */
class OrderController extends Controller
{
    /**
     * Payment methods and pickup branches the checkout can offer right now.
     */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'payment_methods' => PaymentMethod::active()->get()->map(fn (PaymentMethod $method): array => [
                'key' => $method->key,
                'name' => $method->name,
                'fulfillment' => $method->fulfillment,
                'deposit_percent' => $method->deposit_percent,
            ]),
            'branches' => Branch::active()->where('allows_pickup', true)->orderBy('sort_order')->get()->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'city' => $branch->city,
                'address' => $branch->address,
                'working_hours' => $branch->working_hours,
            ]),
        ]]);
    }

    /**
     * Every active branch and which of the cart's lines it cannot cover, for the branch choice at checkout.
     * Says only whether there is enough, never how many are in stock.
     */
    public function availability(Request $request): JsonResponse
    {
        $items = $request->validate([
            'items' => ['required', 'list', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'],
        ])['items'];
        $needed = collect($items)->groupBy('variant_id')->map(fn ($group) => (int) $group->sum('quantity'))->all();

        return response()->json(['data' => Branch::active()->orderBy('sort_order')->get()->map(fn (Branch $branch): array => [
            'id' => $branch->id,
            'name' => $branch->name,
            'city' => $branch->city,
            'address' => $branch->address,
            'working_hours' => $branch->working_hours,
            'allows_pickup' => $branch->allows_pickup,
            'missing' => $branch->missing($needed),
        ])]);
    }

    public function coupon(CheckCouponRequest $request, OrderPlacer $placer): JsonResponse
    {
        return response()->json(['data' => $placer->quoteCoupon($this->customer($request), $request->validated('items'), $request->validated('coupon'))]);
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $this->customer($request)->orders()->with(['branch', 'items'])->latest('id')->limit(50)->get();

        return response()->json(['data' => OrderResource::collection($orders)->resolve($request)]);
    }

    public function show(Request $request, string $number): JsonResponse
    {
        $order = $this->customer($request)->orders()->with(['branch', 'items'])->where('number', $number)->firstOrFail();

        return response()->json(['data' => (new OrderResource($order))->resolve($request)]);
    }

    public function store(PlaceOrderRequest $request, OrderPlacer $placer): JsonResponse
    {
        $order = $placer->place($this->customer($request), $request->validated())->load(['branch', 'items']);
        $this->customer($request)->notify(new OrderStatusNotification($order));
        app(StaffAlerts::class)->orderPlaced($order);

        return response()->json(['data' => (new OrderResource($order))->resolve($request)], 201);
    }

    public function cancel(Request $request, string $number, OrderPlacer $placer): JsonResponse
    {
        $order = $this->customer($request)->orders()->where('number', $number)->firstOrFail();

        $cancelled = $placer->transition($order, 'cancelled', fn (Order $fresh): bool => $fresh->isCancellableByCustomer());

        abort_if($cancelled === null, 422, 'لا يمكن إلغاء الطلب بعد تأكيده، تواصل معنا.');
        app(StaffAlerts::class)->orderCancelledByCustomer($cancelled->load('branch'));

        return response()->json(['data' => (new OrderResource($cancelled->load(['branch', 'items'])))->resolve($request)]);
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
