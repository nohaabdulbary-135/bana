<?php

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Page;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function placedOrder(Customer $customer, string $status): Order
{
    $order = Order::create([
        'number' => 'BN-'.fake()->unique()->numerify('######'), 'customer_id' => $customer->id, 'status' => $status, 'fulfillment' => 'delivery',
        'address' => ['city' => 'الرياض', 'street' => 'شارع'], 'branch_id' => Branch::factory()->create()->id, 'payment_method' => 'cash',
        'deposit_percent' => 0, 'currency_code' => 'SAR', 'currency_decimals' => 2, 'subtotal' => 1000, 'deposit_amount' => 0,
    ]);
    $order->items()->create([
        'product_variant_id' => ProductVariant::factory()->create()->id, 'product_name' => 'إطار', 'sku' => 'X', 'color_name' => 'أسود', 'quantity' => 1,
        'frame_price' => 1000, 'lens_price' => 0, 'addons_price' => 0, 'prescription' => ['right' => ['sph' => -2]], 'rx_mode' => 'manual',
    ]);

    return $order;
}

// --- pages

it('serves a policy page as blocks, and an empty one with no blocks', function () {
    $this->getJson('/api/v1/pages/privacy')->assertOk()->assertJsonPath('data.title', 'سياسة الخصوصية')->assertJsonPath('data.blocks', [])->assertJsonPath('data.updated_at', null);

    Page::where('key', 'privacy')->update(['body' => "# جمع البيانات\n\nنجمع رقم الجوال فقط.\n\n\nسطر ثانٍ"]);
    $this->getJson('/api/v1/pages/privacy')->assertJsonPath('data.blocks', [
        ['type' => 'heading', 'text' => 'جمع البيانات'],
        ['type' => 'paragraph', 'text' => 'نجمع رقم الجوال فقط.'],
        ['type' => 'paragraph', 'text' => 'سطر ثانٍ'],
    ]);

    $this->getJson('/api/v1/pages/about')->assertOk()->assertJsonPath('data.title', 'من نحن');
    $this->getJson('/api/v1/pages/unknown')->assertNotFound();
});

it('keeps a list together when an Arabic line ends with the letter meem', function () {
    $list = "• موقع بالاسم\n• رقم الجوال";
    Page::where('key', 'terms')->update(['body' => "# الأقسام\n\n{$list}"]);

    $this->getJson('/api/v1/pages/terms')->assertOk()->assertJsonPath('data.blocks', [
        ['type' => 'heading', 'text' => 'الأقسام'],
        ['type' => 'paragraph', 'text' => $list],
    ]);
});

it('publishes the pages on the web for the store listings, escaping the text', function () {
    Page::where('key', 'privacy')->update(['body' => '<script>alert(1)</script>']);

    $this->get('/pages/privacy')->assertOk()->assertSee('سياسة الخصوصية')->assertDontSee('<script>alert(1)</script>', false);
    $this->get('/pages/terms')->assertOk()->assertSee('قريبًا');
});

it('lets settings staff edit page text but not create or delete pages', function () {
    $page = Page::where('key', 'terms')->first();
    Livewire::actingAs(User::factory()->create(), 'web')->test(EditPage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['title' => 'الشروط', 'body' => 'نص'])->call('save')->assertHasNoFormErrors();
    expect($page->fresh()->body)->toBe('نص');

    $this->actingAs(User::factory()->withRole('branch_staff')->create(), 'web')->get('/admin/pages')->assertForbidden();
    $this->actingAs(User::factory()->create(), 'web')->get('/admin/pages/create')->assertNotFound();
});

// --- account deletion

it('requires the typed confirmation word', function () {
    $this->actingAs(Customer::factory()->create(), 'customer')->deleteJson('/api/v1/me', ['confirm' => 'yes'])->assertUnprocessable();
});

it('accepts the request while an order is in progress and deletes once it finishes', function () {
    $customer = Customer::factory()->create();
    $order = placedOrder($customer, 'preparing');

    $this->actingAs($customer, 'customer')->deleteJson('/api/v1/me', ['confirm' => 'حذف'])->assertStatus(202)->assertJsonPath('data.deletion_pending', true);
    $this->artisan('bana:finish-account-deletions')->assertSuccessful();
    expect($customer->fresh()->deleted_at)->toBeNull()->and($customer->fresh()->phone)->toBe($customer->phone);

    $order->update(['status' => 'completed']);
    $this->artisan('bana:finish-account-deletions')->assertSuccessful();
    expect($customer->fresh()->deleted_at)->not->toBeNull()->and($customer->fresh()->phone)->toBe('deleted-'.$customer->id);
});

it('keeps the account when the customer takes the request back', function () {
    $customer = Customer::factory()->create();
    $order = placedOrder($customer, 'preparing');
    $this->actingAs($customer, 'customer')->deleteJson('/api/v1/me', ['confirm' => 'حذف'])->assertStatus(202);

    $this->deleteJson('/api/v1/me/deletion-request')->assertOk()->assertJsonPath('data.deletion_pending', false);

    $order->update(['status' => 'completed']);
    $this->artisan('bana:finish-account-deletions')->assertSuccessful();
    expect($customer->fresh()->deleted_at)->toBeNull();
});

it('never touches accounts nobody asked to delete', function () {
    $customer = Customer::factory()->create();
    placedOrder($customer, 'completed');

    $this->artisan('bana:finish-account-deletions')->assertSuccessful();

    expect($customer->fresh()->deleted_at)->toBeNull();
});

it('removes a customer with no orders completely, with their medical photos', function () {
    Storage::fake('local');
    Storage::disk('local')->put('prescriptions/a.jpg', 'x');
    $customer = Customer::factory()->create();
    $customer->prescriptions()->create(['label' => 'x', 'image_path' => 'prescriptions/a.jpg', 'status' => 'pending']);
    $customer->addresses()->create(['city' => 'جدة', 'street' => 'ش']);
    $token = $customer->createToken('app')->plainTextToken;

    $this->withToken($token)->deleteJson('/api/v1/me', ['confirm' => 'حذف'])->assertNoContent();

    expect(Customer::find($customer->id))->toBeNull()
        ->and(Storage::disk('local')->exists('prescriptions/a.jpg'))->toBeFalse()
        ->and(AuditLog::where('action', 'customer.deleted')->count())->toBe(1);
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

it('keeps finished orders for accounting but strips the person and the medical values', function () {
    $customer = Customer::factory()->create(['name' => 'نوره', 'phone' => '+966501234567']);
    $order = placedOrder($customer, 'completed');
    $customer->conversations()->create(['topic' => 'technician'])->messages()->create(['sender' => 'customer', 'body' => 'سؤال']);

    $this->actingAs($customer, 'customer')->deleteJson('/api/v1/me', ['confirm' => 'حذف'])->assertNoContent();

    $kept = Customer::find($customer->id);
    expect($kept->name)->toBeNull()->and($kept->phone)->toBe('deleted-'.$customer->id)->and($kept->deleted_at)->not->toBeNull()
        ->and($order->fresh()->address)->toBeNull()
        ->and($order->items()->first()->prescription)->toBeNull()
        ->and($kept->conversations()->count())->toBe(0);

    // The same number can open a new account afterwards.
    config(['bana.otp.fixed_code' => '123456']);
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567', 'intent' => 'register'])->assertStatus(202);

    $this->actingAs(User::factory()->create(), 'web')->get('/admin/customers')->assertOk()->assertDontSee('deleted-'.$customer->id);
});
