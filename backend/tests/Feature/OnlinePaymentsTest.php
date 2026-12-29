<?php

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\PaymentMethods\Pages\ListPaymentMethods;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.tap.secret_key' => 'sk_test_fake', 'bana.web_url' => 'https://shop.test']);
    PaymentMethod::whereNotNull('provider')->update(['is_active' => true]);

    $this->customer = Customer::factory()->create(['phone' => '+966512345678', 'name' => 'نورة أحمد']);
    $this->branch = Branch::factory()->create();
    $this->variant = ProductVariant::factory()->create(['price' => 50050]);
    BranchStock::factory()->create(['product_variant_id' => $this->variant->id, 'branch_id' => $this->branch->id, 'quantity' => 9]);

    $this->order = function (string $method = 'mada'): Order {
        $number = $this->actingAs($this->customer, 'customer')->postJson('/api/v1/orders', [
            'fulfillment' => 'pickup', 'branch_id' => $this->branch->id, 'payment_method' => $method,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.number');

        return Order::where('number', $number)->sole();
    };

    // Tap's answers: a new charge on POST, and whatever `$this->tap` says on GET.
    $this->tap = ['status' => 'INITIATED', 'amount' => 500.5, 'currency' => 'SAR'];
    $this->charges = 0;
    Http::fake(['api.tap.company/*' => fn (Request $request) => $request->method() === 'POST'
        ? Http::response(['id' => 'chg_'.++$this->charges, 'status' => 'INITIATED', 'transaction' => ['url' => 'https://pay.tap.test/x']])
        : Http::response(['id' => basename($request->url()), ...$this->tap])]);

    $this->pay = fn (Order $order, string $method = 'mada', array $extra = []) => $this->actingAs($this->customer, 'customer')
        ->postJson("/api/v1/orders/{$order->number}/pay", ['method' => $method, ...$extra]);
});

it('hides online methods until the gateway has its key', function () {
    $keys = fn () => collect($this->actingAs($this->customer, 'customer')->getJson('/api/v1/checkout/options')->json('data.payment_methods'));

    expect($keys()->where('online', true)->pluck('key')->all())->toBe(['apple_pay', 'mada', 'card', 'tamara', 'tabby']);

    config(['services.tap.secret_key' => null]);
    expect($keys()->where('online', true))->toBeEmpty()->and($keys())->toHaveCount(3);

    $this->postJson('/api/v1/orders', ['fulfillment' => 'pickup', 'branch_id' => $this->branch->id, 'payment_method' => 'mada',
        'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]]])->assertJsonValidationErrors('payment_method');
});

it('opens a Tap page for each method with the amount from the order', function (string $method, string $source) {
    $order = ($this->order)($method);

    ($this->pay)($order, $method)->assertOk()->assertJsonPath('data.url', 'https://pay.tap.test/x');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer sk_test_fake')
        && $request['source']['id'] === $source
        && $request['amount'] === 500.5 && $request['currency'] === 'SAR'
        && $request['reference']['order'] === $order->number
        && $request['customer']['phone'] === ['country_code' => 966, 'number' => 512345678]
        && str_ends_with($request['redirect']['url'], '/payments/tap/return/web'));

    expect($order->payments()->sole()->only(['status', 'amount', 'method', 'provider_reference']))
        ->toBe(['status' => 'pending', 'amount' => 50050, 'method' => $method, 'provider_reference' => 'chg_1'])
        ->and($order->fresh()->paidAmount())->toBe(0);
})->with([['mada', 'src_sa.mada'], ['card', 'src_card'], ['apple_pay', 'src_apple_pay'], ['tamara', 'src_tamara'], ['tabby', 'src_tabby.installement']]);

it('counts a payment only after Tap confirms it, once, and tells the customer', function () {
    $order = ($this->order)();
    ($this->pay)($order);
    Notification::fake();

    // A forged notice: Tap itself still says the payment is open.
    $this->postJson('/api/v1/payments/tap/webhook', ['id' => 'chg_1', 'status' => 'CAPTURED', 'amount' => 500.5])->assertNoContent();
    expect($order->fresh()->paidAmount())->toBe(0);

    $this->tap['status'] = 'CAPTURED';
    $this->postJson('/api/v1/payments/tap/webhook', ['id' => 'chg_1'])->assertNoContent();
    $this->postJson('/api/v1/payments/tap/webhook', ['id' => 'chg_1'])->assertNoContent();
    $this->get('/payments/tap/return/web?tap_id=chg_1')->assertRedirect("https://shop.test/order/{$order->number}?paid=1");

    expect($order->fresh()->remainingAmount())->toBe(0)->and($order->payments()->count())->toBe(1);
    Notification::assertSentToTimes($this->customer, PaymentReceivedNotification::class, 1);

    // Paid in full: nothing more to open.
    ($this->pay)($order)->assertOk()->assertJsonPath('data.url', null);
});

it('returns to the app, and never to an address from the request', function () {
    $order = ($this->order)();
    ($this->pay)($order, 'mada', ['native' => true]);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request['redirect']['url'], '/return/app'));

    $this->get('/payments/tap/return/app?tap_id=chg_1')->assertRedirect("bana://order/{$order->number}?paid=1");
    $this->get('/payments/tap/return/web?tap_id=unknown&url=https://evil.test')->assertRedirect('https://shop.test/orders');
    $this->get('/payments/other/return/web')->assertNotFound();
});

it('does not count a different amount or currency, keeps it for staff and never gives up on it', function (array $answer) {
    $staff = User::factory()->create();
    $order = ($this->order)();
    ($this->pay)($order);
    $this->tap = [...$this->tap, 'status' => 'CAPTURED', ...$answer];

    $this->postJson("/api/v1/orders/{$order->number}/pay/check")->assertOk()
        ->assertJsonPath('data.paid_amount', 0)->assertJsonPath('data.online_payment', 'pending');
    $this->postJson('/api/v1/payments/tap/webhook', ['id' => 'chg_1'])->assertNoContent();

    $this->travel(25)->hours();
    $this->artisan('bana:check-payments');

    expect($order->payments()->sole()->status)->toBe('review')
        ->and($staff->notifications()->count())->toBe(2)
        ->and($staff->notifications->pluck('data.title')->implode(' '))->toContain('دفعة لا تطابق المطلوب');
})->with([[['amount' => 500.49]], [['currency' => 'USD']]]);

it('reopens the same page when the customer taps pay again, instead of a second charge', function () {
    $order = ($this->order)();

    ($this->pay)($order)->assertJsonPath('data.url', 'https://pay.tap.test/x');
    ($this->pay)($order)->assertJsonPath('data.url', 'https://pay.tap.test/x');
    expect($this->charges)->toBe(1)->and($order->payments()->count())->toBe(1);

    // Another method, or the same one much later, is a new attempt.
    ($this->pay)($order, 'card');
    $this->travel(11)->minutes();
    ($this->pay)($order);
    expect($this->charges)->toBe(3);
});

it('never takes payments with a test key on the live server', function () {
    app()->detectEnvironment(fn () => 'production');

    $keys = $this->actingAs($this->customer, 'customer')->getJson('/api/v1/checkout/options')->json('data.payment_methods');
    expect(collect($keys)->where('online', true))->toBeEmpty();

    config(['services.tap.secret_key' => 'sk_live_fake']);
    $keys = $this->actingAs($this->customer, 'customer')->getJson('/api/v1/checkout/options')->json('data.payment_methods');
    expect(collect($keys)->where('online', true))->toHaveCount(5);
});

it('warns staff before moving on an online order that is not paid', function () {
    $online = ($this->order)();
    $atBranch = ($this->order)('pay_at_branch');
    $staff = User::factory()->create();

    Livewire::actingAs($staff, 'web')->test(ViewOrder::class, ['record' => $online->id])
        ->mountAction('to_confirmed')->assertMountedActionModalSee('لم يدفع بعد');
    Livewire::actingAs($staff, 'web')->test(ViewOrder::class, ['record' => $atBranch->id])
        ->mountAction('to_confirmed')->assertMountedActionModalDontSee('لم يدفع بعد');
});

it('lets the customer try again after a failed payment', function () {
    $order = ($this->order)();
    ($this->pay)($order);
    $this->tap['status'] = 'DECLINED';

    $this->postJson("/api/v1/orders/{$order->number}/pay/check")->assertJsonPath('data.due_now', 50050)->assertJsonPath('data.online_payment', 'failed');
    ($this->pay)($order, 'card')->assertJsonPath('data.url', 'https://pay.tap.test/x');

    expect($order->payments()->orderBy('id')->pluck('status')->all())->toBe(['failed', 'pending']);
});

it('asks for the deposit first, then for the rest', function () {
    $order = ($this->order)('deposit');
    expect($order->dueNow())->toBe(10010);

    ($this->pay)($order);
    $this->tap = ['status' => 'CAPTURED', 'amount' => 100.1, 'currency' => 'SAR'];

    $this->postJson("/api/v1/orders/{$order->number}/pay/check")
        ->assertJsonPath('data.paid_amount', 10010)->assertJsonPath('data.due_now', 40040);
});

it('waits for staff to confirm an estimated price', function () {
    $order = ($this->order)();
    $order->update(['is_estimated' => true]);
    ($this->pay)($order)->assertJsonPath('data.url', null);

    $order->update(['status' => 'confirmed']);
    ($this->pay)($order)->assertJsonPath('data.url', 'https://pay.tap.test/x');
});

it('reports a gateway failure without losing the order', function () {
    $order = ($this->order)();
    Http::swap(new Factory);
    Http::fake(['*' => Http::response(['errors' => [['code' => '1101']]], 500)]);

    ($this->pay)($order)->assertStatus(502);
    expect($order->payments()->sole()->status)->toBe('failed')->and($order->fresh()->dueNow())->toBe(50050);
});

it('is not blocked by a busy checkout', function () {
    $order = ($this->order)();
    foreach (range(1, 15) as $_) {
        $this->postJson('/api/v1/checkout/availability', ['items' => [['variant_id' => $this->variant->id, 'quantity' => 1]]])->assertOk();
    }

    ($this->pay)($order)->assertOk();
});

it('keeps another customer away from the payment', function () {
    $order = ($this->order)();

    $this->actingAs(Customer::factory()->create(), 'customer')->postJson("/api/v1/orders/{$order->number}/pay", ['method' => 'mada'])->assertNotFound();
    $this->postJson("/api/v1/orders/{$order->number}/pay/check")->assertNotFound();
});

it('refuses methods that are off or not online', function (string $method) {
    PaymentMethod::where('key', 'tabby')->update(['is_active' => false]);

    ($this->pay)(($this->order)(), $method)->assertUnprocessable();
})->with(['tabby', 'pay_at_branch', 'nothing']);

it('finds payments whose confirmation was lost, and gives up on old ones', function () {
    $paid = ($this->order)();
    ($this->pay)($paid);
    $this->travel(5)->minutes();
    $this->tap['status'] = 'CAPTURED';
    $this->artisan('bana:check-payments')->assertSuccessful();
    expect($paid->fresh()->remainingAmount())->toBe(0);

    $this->tap['status'] = 'INITIATED';
    $left = ($this->order)();
    ($this->pay)($left);
    $this->travel(25)->hours();
    $this->artisan('bana:check-payments');
    expect($left->payments()->sole()->status)->toBe('failed');
});

it('records money that arrives after a cancellation and tells staff to give it back', function () {
    $staff = User::factory()->create();
    $order = ($this->order)();
    ($this->pay)($order);
    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertOk();

    $this->tap['status'] = 'CAPTURED';
    $this->postJson('/api/v1/payments/tap/webhook', ['id' => 'chg_1']);

    expect($order->fresh()->paidAmount())->toBe(50050)
        ->and($staff->notifications->pluck('data.title')->implode(' '))->toContain('مبلغ يجب إعادته');

    Livewire::actingAs($staff, 'web')->test(ViewOrder::class, ['record' => $order->id])->assertSee('مدى')
        ->callAction('record_refund', ['amount' => 500.5, 'method' => 'online'])->assertHasNoActionErrors();
    expect($order->fresh()->paidAmount())->toBe(0)->and(Payment::where('type', 'refund')->count())->toBe(1);
});

it('shows staff which methods wait for the gateway', function () {
    config(['services.tap.secret_key' => null]);

    Livewire::actingAs(User::factory()->create(), 'web')->test(ListPaymentMethods::class)->assertSee('ينتظر مفاتيح البوابة');
});
