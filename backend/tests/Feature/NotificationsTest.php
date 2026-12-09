<?php

use App\Filament\Resources\Conversations\Pages\ViewConversation;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Prescriptions\Pages\ViewPrescription;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Prescription;
use App\Models\ProductVariant;
use App\Models\PushToken;
use App\Models\User;
use App\Notifications\PrescriptionReviewedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    $this->customer = Customer::factory()->create();
});

it('notifies the customer when an order is placed and when staff move it', function () {
    $branch = Branch::factory()->create();
    $variant = ProductVariant::factory()->create();
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 5]);

    $this->actingAs($this->customer, 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
    ])->assertCreated();
    $order = Order::first();

    Livewire::actingAs(User::factory()->create(), 'web')->test(ViewOrder::class, ['record' => $order->id])->callAction('to_confirmed');

    $this->getJson('/api/v1/me/notifications')->assertOk()
        ->assertJsonPath('meta.unread', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['body' => 'تم تأكيد توفر القطع في الفرع.'])
        ->assertJsonFragment(['title' => "طلب {$order->number}"]);
});

it('notifies the customer of a prescription decision without any medical value', function () {
    $prescription = Prescription::factory()->create(['customer_id' => $this->customer->id]);

    Livewire::actingAs(User::factory()->withRole('optics_technician')->create(), 'web')->test(ViewPrescription::class, ['record' => $prescription->id])
        ->callAction('reject', ['notes' => 'غير واضحة']);

    $response = $this->actingAs($this->customer, 'customer')->getJson('/api/v1/me/notifications')->assertOk()->assertJsonCount(1, 'data');
    expect($response->getContent())->not->toContain('sph')->not->toContain('-1.5');
});

it('marks one or all notifications read and keeps inboxes private', function () {
    $this->customer->notify(new PrescriptionReviewedNotification(Prescription::factory()->create(['customer_id' => $this->customer->id, 'status' => 'approved'])));
    $this->customer->notify(new PrescriptionReviewedNotification(Prescription::factory()->create(['customer_id' => $this->customer->id, 'status' => 'approved'])));
    $first = $this->customer->notifications()->first();

    $this->actingAs(Customer::factory()->create(), 'customer')->postJson("/api/v1/me/notifications/{$first->id}/read")->assertNoContent();
    expect($first->refresh()->read_at)->toBeNull();

    $this->actingAs($this->customer, 'customer')->postJson("/api/v1/me/notifications/{$first->id}/read")->assertNoContent();
    $this->getJson('/api/v1/me/notifications')->assertJsonPath('meta.unread', 1);

    $this->postJson('/api/v1/me/notifications/read')->assertNoContent();
    $this->getJson('/api/v1/me/notifications')->assertJsonPath('meta.unread', 0);
});

it('registers a push token once per device and pushes new notifications to it', function () {
    $token = 'ExponentPushToken[abc123]';
    $this->actingAs($this->customer, 'customer');

    $this->postJson('/api/v1/me/push-token', ['token' => 'nope'])->assertUnprocessable();
    $this->postJson('/api/v1/me/push-token', ['token' => $token, 'platform' => 'ios'])->assertNoContent();
    $this->actingAs(Customer::factory()->create(), 'customer')->postJson('/api/v1/me/push-token', ['token' => $token])->assertNoContent();
    expect(PushToken::count())->toBe(1);

    $this->customer->notify(new PrescriptionReviewedNotification(Prescription::factory()->create(['customer_id' => $this->customer->id, 'status' => 'approved'])));
    Http::assertNothingSent();

    $this->actingAs($this->customer, 'customer')->postJson('/api/v1/me/push-token', ['token' => 'ExponentPushToken[def456]'])->assertNoContent();
    $this->customer->notify(new PrescriptionReviewedNotification(Prescription::factory()->create(['customer_id' => $this->customer->id, 'status' => 'approved'])));
    Http::assertSent(fn ($request) => $request->url() === 'https://exp.host/--/api/v2/push/send' && $request[0]['to'] === 'ExponentPushToken[def456]');

    $this->deleteJson('/api/v1/me/push-token', ['token' => 'ExponentPushToken[def456]'])->assertNoContent();
    expect(PushToken::where('customer_id', $this->customer->id)->count())->toBe(0);
});

it('does not break the action when the push service is down', function () {
    Http::fake(['exp.host/*' => fn () => throw new ConnectionException('down')]);
    $this->customer->pushTokens()->create(['token' => 'ExponentPushToken[x]']);

    $this->customer->notify(new PrescriptionReviewedNotification(Prescription::factory()->create(['customer_id' => $this->customer->id, 'status' => 'approved'])));

    expect($this->customer->notifications()->count())->toBe(1);
});

it('returns only the unread count with per_page=0 and caps the list', function () {
    foreach (range(1, 3) as $_) {
        $this->customer->notify(new PrescriptionReviewedNotification(Prescription::factory()->create(['customer_id' => $this->customer->id, 'status' => 'approved'])));
    }
    $this->actingAs($this->customer, 'customer');

    $this->getJson('/api/v1/me/notifications?per_page=0')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unread', 3);
    $this->getJson('/api/v1/me/notifications?per_page=1')->assertJsonCount(1, 'data')->assertJsonPath('meta.unread', 3);
    $this->getJson('/api/v1/me/notifications')->assertJsonCount(3, 'data');
});

it('tells the app which chat thread a reply belongs to, without the message text', function () {
    $conversation = Conversation::create(['customer_id' => $this->customer->id, 'topic' => 'doctor']);
    $conversation->messages()->create(['sender' => 'customer', 'body' => 'سؤال']);

    $page = Livewire::actingAs(User::factory()->create(), 'web')->test(ViewConversation::class, ['record' => $conversation->id]);
    $page->callAction('reply', ['body' => 'نص طبي خاص']);

    $technician = Conversation::create(['customer_id' => $this->customer->id, 'topic' => 'technician']);
    Livewire::actingAs(User::factory()->create(), 'web')->test(ViewConversation::class, ['record' => $technician->id])->callAction('reply', ['body' => 'رد الفني']);

    $response = $this->actingAs($this->customer, 'customer')->getJson('/api/v1/me/notifications')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['data' => ['type' => 'chat', 'topic' => 'doctor']])
        ->assertJsonFragment(['data' => ['type' => 'chat', 'topic' => 'technician']]);
    expect($response->getContent())->not->toContain('نص طبي خاص');
});

it('forgets push tokens that Expo reports as no longer registered', function () {
    // Replace the beforeEach stub: the first matching fake wins.
    Http::swap(new Factory);
    Http::fake(['exp.host/*' => Http::response(['data' => [
        ['status' => 'ok', 'id' => 'a'],
        ['status' => 'error', 'message' => 'gone', 'details' => ['error' => 'DeviceNotRegistered']],
    ]])]);
    $this->customer->pushTokens()->create(['token' => 'ExponentPushToken[alive]']);
    $this->customer->pushTokens()->create(['token' => 'ExponentPushToken[gone]']);

    $this->customer->notify(new PrescriptionReviewedNotification(Prescription::factory()->create(['customer_id' => $this->customer->id, 'status' => 'approved'])));

    expect($this->customer->pushTokens()->pluck('token')->all())->toBe(['ExponentPushToken[alive]']);
});
