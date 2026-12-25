<?php

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\PaymentRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $branch = Branch::factory()->create();
    $variant = ProductVariant::factory()->create(['price' => 50050]);
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 3]);

    $this->actingAs($this->customer, 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'deposit',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
    ])->assertCreated()->assertJsonPath('data.paid_amount', 0)->assertJsonPath('data.remaining_amount', 50050);

    $this->order = Order::sole();
    $this->staff = User::factory()->create();
    $this->page = fn () => Livewire::actingAs($this->staff, 'web')->test(ViewOrder::class, ['record' => $this->order->id]);
});

it('takes a deposit in cash and the rest by card, and shows the customer what is left', function () {
    ($this->page)()->callAction('record_payment', ['amount' => 100.10, 'method' => 'cash', 'note' => 'إيصال 7'])->assertHasNoActionErrors();

    $this->actingAs($this->customer, 'customer')->getJson('/api/v1/orders/'.$this->order->number)
        ->assertJsonPath('data.paid_amount', 10010)
        ->assertJsonPath('data.remaining_amount', 40040);

    ($this->page)()->callAction('record_payment', ['amount' => 400.40, 'method' => 'card_terminal'])->assertHasNoActionErrors()
        ->assertActionHidden('record_payment')
        ->assertSee('إيصال 7');

    expect($this->order->fresh()->remainingAmount())->toBe(0)
        ->and($this->order->payments()->pluck('method')->all())->toBe(['cash', 'card_terminal'])
        ->and($this->order->payments()->first()->user_id)->toBe($this->staff->id)
        ->and(AuditLog::where('action', 'order.payment_recorded')->count())->toBe(2);
});

it('refuses more than what is left, in the form and under the lock', function () {
    ($this->page)()->callAction('record_payment', ['amount' => 500.51, 'method' => 'cash'])->assertHasActionErrors(['amount']);

    $recorder = app(PaymentRecorder::class);
    $stale = Order::with('payments')->sole();
    $recorder->receive($this->order, 50000, 'cash', $this->staff);

    expect(fn () => $recorder->receive($stale, 51, 'cash', $this->staff))->toThrow(ValidationException::class)
        ->and($this->order->payments()->count())->toBe(1);
});

it('gives back no more than was paid', function () {
    ($this->page)()->assertActionHidden('record_refund');
    app(PaymentRecorder::class)->receive($this->order, 10000, 'cash', $this->staff);

    ($this->page)()->callAction('record_refund', ['amount' => 100.01, 'method' => 'cash'])->assertHasActionErrors(['amount']);
    ($this->page)()->callAction('record_refund', ['amount' => 100, 'method' => 'cash'])->assertHasNoActionErrors();

    expect($this->order->fresh()->paidAmount())->toBe(0)->and($this->order->fresh()->remainingAmount())->toBe(50050);
});

it('asks how the rest was received on delivery and records it', function () {
    $this->order->update(['status' => 'ready']);
    app(PaymentRecorder::class)->receive($this->order, 10010, 'cash', $this->staff);

    ($this->page)()->callAction('to_completed', ['received' => null])->assertHasActionErrors(['received']);
    ($this->page)()->callAction('to_completed', ['received' => 'card_terminal'])->assertHasNoActionErrors();

    $order = $this->order->fresh();
    expect($order->status)->toBe('completed')->and($order->remainingAmount())->toBe(0)
        ->and($order->payments->last()->only(['amount', 'method']))->toBe(['amount' => 40040, 'method' => 'card_terminal']);
});

it('can complete an order whose money has not arrived yet', function () {
    $this->order->update(['status' => 'ready']);

    ($this->page)()->callAction('to_completed', ['received' => 'none'])->assertHasNoActionErrors();

    expect($this->order->fresh()->status)->toBe('completed')->and($this->order->fresh()->remainingAmount())->toBe(50050);
});

it('counts only settled rows, and a cancelled order asks for nothing', function () {
    $this->order->payments()->create(['amount' => 10010, 'method' => 'online', 'status' => 'pending']);
    expect($this->order->fresh()->paidAmount())->toBe(0);

    $this->order->update(['status' => 'cancelled']);
    expect($this->order->fresh()->remainingAmount())->toBe(0);
});
