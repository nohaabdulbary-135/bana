<?php

use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    $this->withoutDefer();
    config(['services.whatsapp.token' => 'test-token', 'services.whatsapp.phone_number_id' => '111']);
    $this->branch = Branch::factory()->create(['name' => 'العليا']);
    $this->manager = User::factory()->create(['phone' => '+966500000001']);
});

function placeOrder(): Order
{
    $variant = ProductVariant::factory()->create();
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => test()->branch->id, 'quantity' => 5]);
    test()->actingAs(Customer::factory()->create(), 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => test()->branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
    ])->assertCreated();

    return Order::latest('id')->first();
}

/** @return list<string> recipients of the emails captured by the array mailer */
function mailedTo(): array
{
    return app('mailer')->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage()->getTo()[0]->getAddress())->all();
}

/** @return array<int, array<string, mixed>> WhatsApp request bodies */
function whatsAppBodies(): array
{
    return Http::recorded(fn (Request $request) => str_contains($request->url(), 'graph.facebook.com'))->map(fn (array $pair) => $pair[0]->data())->values()->all();
}

it('sends a new order by email and WhatsApp to the order staff only', function () {
    User::factory()->withRole('doctor')->create(['phone' => '+966500000002']);
    $noPhone = User::factory()->create();

    $order = placeOrder();

    expect(mailedTo())->toEqualCanonicalizing([$this->manager->email, $noPhone->email]);
    $messages = whatsAppBodies();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['to'])->toBe('966500000001')
        ->and($messages[0]['template']['name'])->toBe('bana_new_order')
        ->and(array_column($messages[0]['template']['components'][0]['parameters'], 'text'))->toBe([$order->number, 'العليا']);
});

it('sends nothing outside when both channels are off, and no WhatsApp without an account', function () {
    Setting::put(Setting::EMAIL_ALERTS, false);
    config(['services.whatsapp.token' => null]);

    placeOrder();

    expect(mailedTo())->toBe([])->and(whatsAppBodies())->toBe([])
        ->and($this->manager->notifications()->count())->toBe(1);
});

it('keeps the order when WhatsApp fails', function () {
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'x'], 500), '*' => Http::response(['data' => []])]);

    expect(placeOrder()->status)->toBe('pending');
});

it('reminds about orders left pending, once per period', function () {
    $order = placeOrder();
    $elsewhere = User::factory()->withRole('branch_staff')->create(['branch_id' => Branch::factory()->create()->id]);
    $bell = fn (User $user) => $user->notifications()->count();

    // Still fresh.
    $this->artisan('bana:remind-pending-orders')->assertSuccessful();
    expect($bell($this->manager))->toBe(1);

    $this->travel(3)->hours();
    $this->artisan('bana:remind-pending-orders')->assertSuccessful();
    $this->artisan('bana:remind-pending-orders')->assertSuccessful();

    expect($bell($this->manager))->toBe(2)
        ->and($bell($elsewhere))->toBe(0)
        ->and(mailedTo())->toHaveCount(2);
    $last = collect(whatsAppBodies())->last();
    expect($last['template']['name'])->toBe('bana_pending_orders')
        ->and($last['template']['components'][0]['parameters'][1]['text'])->toBe($order->number);

    // Confirmed orders are no longer pending.
    $order->update(['status' => 'confirmed']);
    $this->travel(3)->hours();
    $this->artisan('bana:remind-pending-orders')->assertSuccessful();
    expect($bell($this->manager))->toBe(2);
});

it('can switch the reminder off', function () {
    placeOrder();
    Setting::put(Setting::PENDING_REMINDER_HOURS, 0);
    $this->travel(2)->days();

    $this->artisan('bana:remind-pending-orders')->assertSuccessful();

    expect($this->manager->notifications()->count())->toBe(1);
});

it('saves the alert settings and a staff WhatsApp number', function () {
    Livewire::actingAs($this->manager, 'web')->test(GeneralSettings::class)
        ->set('data.email_alerts', false)->set('data.pending_hours', 5)->call('save')->assertHasNoFormErrors();
    expect(Setting::emailAlerts())->toBeFalse()->and(Setting::pendingReminderHours())->toBe(5);

    Livewire::actingAs($this->manager, 'web')->test(CreateUser::class)
        ->fillForm(['name' => 'سعد', 'email' => 'saad@bana.test', 'password' => 'secret-pass-1', 'phone' => '0501234567', 'role_id' => Role::where('key', 'general_manager')->value('id')])
        ->call('create')->assertHasNoFormErrors();
    expect(User::where('email', 'saad@bana.test')->value('phone'))->toBe('+966501234567');
});
