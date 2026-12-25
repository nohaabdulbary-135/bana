<?php

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    // Alerts must not depend on a queue worker.
    Queue::fake();
    $this->customer = Customer::factory()->create(['name' => 'نوره']);
});

/** @return list<string> titles of the staff member's bell notifications */
function bell(User $user): array
{
    return $user->fresh()->notifications()->pluck('data')->map(fn ($data) => (is_array($data) ? $data : json_decode($data, true))['title'])->all();
}

function orderAt(Branch $branch): void
{
    $variant = ProductVariant::factory()->create();
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 5]);
    test()->actingAs(test()->customer, 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
    ])->assertCreated();
}

it('alerts the managers and only the staff of the order branch about a new order', function () {
    $branch = Branch::factory()->create(['name' => 'العليا']);
    $manager = User::factory()->create();
    $here = User::factory()->withRole('branch_staff')->create(['branch_id' => $branch->id]);
    $elsewhere = User::factory()->withRole('branch_staff')->create(['branch_id' => Branch::factory()->create()->id]);
    $doctor = User::factory()->withRole('doctor')->create();
    $inactive = User::factory()->create(['is_active' => false]);

    orderAt($branch);
    $number = Order::first()->number;

    expect(bell($manager))->toBe(["طلب جديد {$number}"])
        ->and(bell($here))->toBe(["طلب جديد {$number}"])
        ->and(bell($elsewhere))->toBe([])
        ->and(bell($doctor))->toBe([])
        ->and(bell($inactive))->toBe([]);
    Queue::assertNothingPushed();
});

it('alerts the branch when the customer cancels', function () {
    $branch = Branch::factory()->create();
    $manager = User::factory()->create();
    orderAt($branch);
    $order = Order::first();

    $this->postJson("/api/v1/orders/{$order->number}/cancel")->assertOk();

    expect(bell($manager))->toContain("ألغى العميل الطلب {$order->number}");
});

it('alerts once per burst of customer messages, without the message text', function () {
    $manager = User::factory()->create();
    $this->actingAs($this->customer, 'customer');

    $this->postJson('/api/v1/me/chat/messages', ['body' => 'عيني تؤلمني'])->assertCreated();
    $this->postJson('/api/v1/me/chat/messages', ['body' => 'ومزيد'])->assertCreated();

    expect(bell($manager))->toBe(['رسالة جديدة إلى فني البصريات'])
        ->and(json_encode($manager->fresh()->notifications()->pluck('data')))->not->toContain('تؤلمني');
});

it('alerts only the assignee of an assigned conversation', function () {
    $manager = User::factory()->create();
    $doctor = User::factory()->withRole('doctor')->create();
    $doctor->role->update(['permissions' => ['chat.reply']]);
    $this->customer->conversations()->create(['topic' => 'doctor', 'assigned_to' => $doctor->id]);

    $this->actingAs($this->customer, 'customer')->postJson('/api/v1/me/chat/messages', ['body' => 'سؤال', 'with' => 'doctor'])->assertCreated();

    expect(bell($doctor))->toBe(['رسالة جديدة إلى الطبيب'])->and(bell($manager))->toBe([]);
});

it('alerts reviewers of all prescriptions about a new one', function () {
    Storage::fake('local');
    $manager = User::factory()->create();
    $staff = User::factory()->withRole('branch_staff')->create(['branch_id' => Branch::factory()->create()->id]);

    $this->actingAs($this->customer, 'customer')->postJson('/api/v1/me/prescriptions', [
        'consent' => true, 'right' => ['sph' => -1.25, 'cyl' => 0, 'axis' => 0], 'left' => ['sph' => -1, 'cyl' => 0, 'axis' => 0],
    ])->assertCreated();

    expect(bell($manager))->toBe(['وصفة جديدة بانتظار المراجعة'])
        ->and(bell($staff))->toBe([])
        ->and(json_encode($manager->fresh()->notifications()->pluck('data')))->not->toContain('-1.25');
});

it('shows the bell in the dashboard', function () {
    $this->actingAs(User::factory()->create(), 'web')->get('/admin')->assertOk()->assertSee('database-notifications', false);
});
