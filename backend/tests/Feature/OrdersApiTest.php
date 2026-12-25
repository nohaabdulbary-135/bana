<?php

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\LensAddon;
use App\Models\LensPrice;
use App\Models\LensType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockHold;
use App\Models\User;
use App\Services\OrderPlacer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->branch = Branch::factory()->create();
    $this->variant = ProductVariant::factory()->create(['price' => 1000000]);
    BranchStock::factory()->create(['product_variant_id' => $this->variant->id, 'branch_id' => $this->branch->id, 'quantity' => 3]);
    $this->address = $this->customer->addresses()->create(['city' => 'الرياض', 'street' => 'شارع 1', 'is_default' => true]);
    $this->actingAs($this->customer, 'customer');
});

function pickupPayload(ProductVariant $variant, Branch $branch, array $item = [], array $extra = []): array
{
    return [
        'fulfillment' => 'pickup',
        'branch_id' => $branch->id,
        'payment_method' => 'pay_at_branch',
        ...$extra,
        'items' => [['variant_id' => $variant->id, 'quantity' => 1, ...$item]],
    ];
}

it('lists the checkout options', function () {
    $this->getJson('/api/v1/checkout/options')->assertOk()
        ->assertJsonCount(3, 'data.payment_methods')
        ->assertJsonPath('data.branches.0.id', $this->branch->id);
});

it('requires sign in', function () {
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/orders', [])->assertUnauthorized();
});

it('places a pickup order priced by the server and holds the stock', function () {
    Currency::query()->delete();

    $response = $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['quantity' => 2]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.subtotal', 2000000);

    $order = Order::first();
    expect($order->number)->toBe('BN-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT))
        ->and($response->json('data.number'))->toBe($order->number)
        ->and(StockHold::heldAt($this->variant->id, $this->branch->id))->toBe(2);
});

it('ignores any price sent by the app', function () {
    $payload = pickupPayload($this->variant, $this->branch, ['price' => 1, 'frame_price' => 1], ['subtotal' => 1]);

    $this->postJson('/api/v1/orders', $payload)->assertCreated()->assertJsonPath('data.subtotal', 1000000);
});

it('prices the lens and add-ons on the server and keeps the prescription private', function () {
    $type = LensType::factory()->create();
    LensPrice::factory()->for($type)->create(['price' => 500000]);
    $addon = LensAddon::factory()->create(['group' => 'coating', 'price' => 100000]);

    $rx = ['mode' => 'manual', 'consent' => true, 'prescription' => ['right' => ['sph' => -1.5, 'cyl' => -0.5, 'axis' => 90], 'left' => ['sph' => -1.0, 'cyl' => 0], 'pd' => 62]];
    $response = $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['lens' => ['type_id' => $type->id, 'addon_ids' => [$addon->id], 'rx' => $rx]]))
        ->assertCreated()
        ->assertJsonPath('data.subtotal', 1600000)
        ->assertJsonPath('data.is_estimated', false)
        ->assertJsonPath('data.items.0.rx_mode', 'manual');

    expect($response->getContent())->not->toContain('prescription')->not->toContain('-1.5');

    $item = OrderItem::first();
    expect($item->prescription['right']['sph'])->toEqual(-1.5)
        ->and(DB::table('order_items')->value('prescription'))->not->toContain('sph');
});

it('uses the from price and marks the order estimated when the prescription comes later', function () {
    $type = LensType::factory()->create();
    LensPrice::factory()->for($type)->create(['price' => 500000]);

    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['lens' => ['type_id' => $type->id, 'rx' => ['mode' => 'later']]]))
        ->assertCreated()
        ->assertJsonPath('data.subtotal', 1500000)
        ->assertJsonPath('data.is_estimated', true);
});

it('rejects a prescription lens without any prescription info', function () {
    $type = LensType::factory()->create();

    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['lens' => ['type_id' => $type->id]]))->assertUnprocessable();
    expect(Order::count())->toBe(0);
});

it('never oversells: holds count against availability', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['quantity' => 3]))->assertCreated();

    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch))->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(Order::count())->toBe(1)->and(StockHold::heldAt($this->variant->id, $this->branch->id))->toBe(3);
});

it('picks a branch that can cover a delivery order', function () {
    $empty = Branch::factory()->create(['sort_order' => 0]);
    BranchStock::factory()->create(['product_variant_id' => $this->variant->id, 'branch_id' => $empty->id, 'quantity' => 0]);

    $this->postJson('/api/v1/orders', [
        'fulfillment' => 'delivery',
        'address_id' => $this->address->id,
        'payment_method' => 'cash_on_delivery',
        'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
    ])->assertCreated()->assertJsonPath('data.branch.name', $this->branch->name)->assertJsonPath('data.address.city', 'الرياض');
});

it('rejects someone elses address and a payment that does not fit the fulfillment', function () {
    $other = Customer::factory()->create()->addresses()->create(['city' => 'جدة', 'street' => 'x']);
    $delivery = ['fulfillment' => 'delivery', 'payment_method' => 'cash_on_delivery', 'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]]];

    $this->postJson('/api/v1/orders', [...$delivery, 'address_id' => $other->id])->assertUnprocessable();
    $this->postJson('/api/v1/orders', [...$delivery, 'address_id' => $this->address->id, 'payment_method' => 'pay_at_branch'])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, [], ['payment_method' => 'cash_on_delivery']))->assertUnprocessable();
    expect(Order::count())->toBe(0);
});

it('computes the deposit from the payment method', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, [], ['payment_method' => 'deposit']))
        ->assertCreated()->assertJsonPath('data.deposit_amount', 200000)->assertJsonPath('data.deposit_percent', 20);
});

it('freezes prices at order time', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch))->assertCreated();
    $this->variant->update(['price' => 9999999]);

    $this->getJson('/api/v1/orders/'.Order::first()->number)->assertOk()->assertJsonPath('data.items.0.frame_price', 1000000);
});

it('shows a customer only their own orders', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch))->assertCreated();
    $number = Order::first()->number;

    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data');

    $this->actingAs(Customer::factory()->create(), 'customer');
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/orders/{$number}")->assertNotFound();
    $this->postJson("/api/v1/orders/{$number}/cancel")->assertNotFound();
});

it('lets a customer cancel a pending order and releases the hold, but not a confirmed one', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['quantity' => 2]))->assertCreated();
    $order = Order::first();

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(StockHold::heldAt($this->variant->id, $this->branch->id))->toBe(0);

    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch))->assertCreated();
    Order::latest('id')->first()->update(['status' => 'confirmed']);
    $this->postJson('/api/v1/orders/'.Order::latest('id')->first()->number.'/cancel')->assertUnprocessable();
});

it('moves an order through the staff workflow and frees or consumes stock', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['quantity' => 2]))->assertCreated();
    $order = Order::first();
    $staff = User::factory()->create();

    Livewire::actingAs($staff)->test(ViewOrder::class, ['record' => $order->id])
        ->callAction('to_confirmed')->callAction('to_preparing')->callAction('to_ready')->callAction('to_completed', ['received' => 'cash']);

    expect($order->refresh()->status)->toBe('completed')
        ->and(StockHold::heldAt($this->variant->id, $this->branch->id))->toBe(0)
        ->and(BranchStock::where('product_variant_id', $this->variant->id)->value('quantity'))->toBe(1);

    Livewire::actingAs($staff)->test(ViewOrder::class, ['record' => $order->id])->assertActionHidden('to_cancelled');
});

it('limits branch staff to their own branch orders', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch))->assertCreated();
    $otherBranch = Branch::factory()->create();
    $staff = User::factory()->withRole('branch_staff')->create(['branch_id' => $otherBranch->id]);

    $this->actingAs($staff, 'web')->get('/admin/orders')->assertOk()->assertDontSee(Order::first()->number);
    $this->actingAs($staff, 'web')->get('/admin/orders/'.Order::first()->id)->assertNotFound();

    $mine = User::factory()->withRole('branch_staff')->create(['branch_id' => $this->branch->id]);
    $this->actingAs($mine, 'web')->get('/admin/orders/'.Order::first()->id)->assertOk();
});

it('shows checkout prescription values only to prescription reviewers and audits each reveal', function () {
    $type = LensType::factory()->create();
    LensPrice::factory()->for($type)->create(['price' => 500000]);
    $rx = ['mode' => 'manual', 'consent' => true, 'prescription' => ['right' => ['sph' => -2.75, 'cyl' => -0.5, 'axis' => 90], 'left' => ['sph' => -1.25], 'pd' => 62]];
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['lens' => ['type_id' => $type->id, 'rx' => $rx]]))->assertCreated();
    $order = Order::first();

    Role::where('key', 'content_manager')->update(['permissions' => ['orders.manage']]);
    $this->actingAs(User::factory()->withRole('content_manager')->create(), 'web')->get("/admin/orders/{$order->id}")->assertOk()->assertDontSee('-2.75');
    expect(AuditLog::where('action', 'order.prescription_viewed')->count())->toBe(0);

    // Assigned-only reviewers cannot see typed values: they have no assignee.
    Role::where('key', 'content_manager')->update(['permissions' => ['orders.manage', 'prescriptions.review']]);
    $this->actingAs(User::factory()->withRole('content_manager')->create(), 'web')->get("/admin/orders/{$order->id}")->assertOk()->assertDontSee('-2.75');
    expect(AuditLog::where('action', 'order.prescription_viewed')->count())->toBe(0);

    Role::where('key', 'content_manager')->update(['permissions' => ['orders.manage', 'prescriptions.review_all']]);
    $reviewer = User::factory()->withRole('content_manager')->create();
    $this->actingAs($reviewer, 'web')->get("/admin/orders/{$order->id}")->assertOk()->assertSee('SPH -2.75');
    $this->get("/admin/orders/{$order->id}")->assertOk();

    $logs = AuditLog::where('action', 'order.prescription_viewed')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->first()->user_id)->toBe($reviewer->id)
        ->and($logs->first()->subject_id)->toBe($order->id)
        ->and(json_encode($logs->first()->meta))->not->toContain('2.75');
});

it('rejects a status change made on a stale order', function () {
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch))->assertCreated();
    $stale = Order::first();
    Order::whereKey($stale->id)->update(['status' => 'cancelled']);

    expect(app(OrderPlacer::class)->transition($stale, 'confirmed'))->toBeNull()
        ->and($stale->fresh()->status)->toBe('cancelled');

    // Staff confirmed it while the customer's screen still said pending.
    $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch))->assertCreated();
    $pending = Order::latest('id')->first();
    app(OrderPlacer::class)->transition($pending, 'confirmed');
    expect(app(OrderPlacer::class)->transition($pending, 'cancelled', fn (Order $fresh): bool => $fresh->isCancellableByCustomer()))->toBeNull()
        ->and($pending->fresh()->status)->toBe('confirmed')
        ->and($pending->holds()->whereNull('released_at')->count())->toBe(1);
});

it('needs agreement to keep typed prescription values, but not when the optician follows up', function () {
    $type = LensType::factory()->create();
    LensPrice::factory()->for($type)->create(['price' => 500000]);
    $order = fn (array $rx) => $this->postJson('/api/v1/orders', pickupPayload($this->variant, $this->branch, ['lens' => ['type_id' => $type->id, 'rx' => $rx]]));
    $manual = ['mode' => 'manual', 'prescription' => ['right' => ['sph' => -1.5], 'left' => ['sph' => -1], 'pd' => 62]];

    $order($manual)->assertUnprocessable()->assertJsonValidationErrors('items.0.lens.rx.consent');
    expect(Order::count())->toBe(0);

    $order([...$manual, 'consent' => true])->assertCreated();
    expect(OrderItem::latest('id')->first()->rx_consented_at)->not->toBeNull();

    $order(['mode' => 'later'])->assertCreated();
    expect(OrderItem::latest('id')->first()->rx_consented_at)->toBeNull();
});
