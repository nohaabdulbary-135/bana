<?php

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Models\Banner;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['bana.otp.fixed_code' => '123456']));

function product(array $variant = []): Product
{
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create($variant);

    return $product;
}

// --- banner

it('shows no banner when none is live so the app falls back to its general text', function () {
    $this->getJson('/api/v1/home')->assertOk()->assertJsonPath('data.banner', null)->assertJsonPath('data.banners', []);

    Banner::create(['title' => 'منتهي', 'ends_at' => now()->subDay()]);
    Banner::create(['title' => 'لم يبدأ', 'starts_at' => now()->addDay()]);
    Banner::create(['title' => 'معطّل', 'is_active' => false]);
    $this->getJson('/api/v1/home')->assertJsonPath('data.banner', null);
});

it('serves the first live banner with its target', function () {
    Banner::create(['title' => 'ثانٍ', 'sort_order' => 2]);
    Banner::create(['eyebrow' => 'عرض الشتاء', 'title' => 'خصم 20%', 'button_label' => 'تسوّق الآن', 'target_type' => 'sale', 'sort_order' => 1]);

    $this->getJson('/api/v1/home')->assertOk()
        ->assertJsonPath('data.banner.title', 'خصم 20%')
        ->assertJsonPath('data.banner.button_label', 'تسوّق الآن')
        ->assertJsonPath('data.banner.target', ['type' => 'sale', 'value' => null]);

    Banner::query()->update(['target_type' => 'none']);
    $this->getJson('/api/v1/home')->assertJsonPath('data.banner.target', null);
});

it('serves every live banner in the order staff set, and shows staff why the others are hidden', function () {
    $second = Banner::create(['title' => 'ثانٍ', 'sort_order' => 2]);
    $first = Banner::create(['title' => 'أول', 'sort_order' => 1]);
    $off = Banner::create(['title' => 'معطّل', 'is_active' => false]);
    $later = Banner::create(['title' => 'لم يبدأ', 'starts_at' => now()->addDay()]);
    $ended = Banner::create(['title' => 'منتهي', 'ends_at' => now()->subDay()]);

    $home = $this->getJson('/api/v1/home')->assertOk();
    expect($home->json('data.banners.*.id'))->toBe([$first->id, $second->id])->and($home->json('data.banner.id'))->toBe($first->id)
        ->and($first->fresh()->status())->toBe('يظهر الآن')->and($off->fresh()->status())->toBe('متوقف')->and($later->fresh()->status())->toBe('مجدول')->and($ended->fresh()->status())->toBe('منتهٍ');

    Livewire::actingAs(User::factory()->create(), 'web')->test(ListBanners::class)
        ->call('reorderTable', [$second->id, $first->id])->assertSee('منتهٍ');
    expect($this->getJson('/api/v1/home')->json('data.banners.*.id'))->toBe([$second->id, $first->id]);
});

it('lets catalog staff create a banner from the panel and nobody else', function () {
    Livewire::actingAs(User::factory()->create(), 'web')->test(CreateBanner::class)
        ->fillForm(['title' => 'عرض', 'target_type' => 'sale', 'sort_order' => 0, 'is_active' => true])
        ->call('create')->assertHasNoFormErrors();
    expect(Banner::count())->toBe(1);

    $this->actingAs(User::factory()->withRole('branch_staff')->create(), 'web')->get('/admin/banners')->assertForbidden();
    $this->actingAs(User::factory()->withRole('content_manager')->create(), 'web')->get('/admin/banners')->assertOk();
});

// --- on_sale

it('lists only frames with a real reduction when on_sale is set', function () {
    $sale = product(['price' => 1000, 'compare_at_price' => 1500]);
    product(['price' => 1000, 'compare_at_price' => null]);
    product(['price' => 1000, 'compare_at_price' => 900]);

    $this->getJson('/api/v1/products?on_sale=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $sale->slug);
    $this->getJson('/api/v1/products')->assertJsonCount(3, 'data');
});

// --- favorites

it('keeps favorites per customer, idempotent, and drops products no longer shown', function () {
    $first = product();
    $second = product();
    $customer = Customer::factory()->create();
    $this->actingAs($customer, 'customer');

    $this->putJson("/api/v1/me/favorites/{$first->id}")->assertNoContent();
    $this->putJson("/api/v1/me/favorites/{$first->id}")->assertNoContent();
    $this->putJson("/api/v1/me/favorites/{$second->id}")->assertNoContent();
    expect($customer->favorites()->count())->toBe(2);

    $this->getJson('/api/v1/me/favorites')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $second->id);

    $second->update(['is_active' => false]);
    $this->getJson('/api/v1/me/favorites')->assertJsonCount(1, 'data');

    $this->deleteJson("/api/v1/me/favorites/{$first->id}")->assertNoContent();
    $this->getJson('/api/v1/me/favorites')->assertJsonCount(0, 'data');

    $this->actingAs(Customer::factory()->create(), 'customer')->getJson('/api/v1/me/favorites')->assertJsonCount(0, 'data');
    $this->putJson('/api/v1/me/favorites/999999')->assertNotFound();
});

it('requires sign in for favorites', function () {
    $this->getJson('/api/v1/me/favorites')->assertUnauthorized();
});

// --- chat topics

it('keeps a separate thread for the technician and for the doctor', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'customer')->postJson('/api/v1/me/chat/messages', ['body' => 'للفني'])->assertCreated();
    $this->actingAs($customer->fresh(), 'customer')->postJson('/api/v1/me/chat/messages', ['body' => 'للطبيب', 'with' => 'doctor'])->assertCreated();

    expect(Conversation::pluck('topic')->sort()->values()->all())->toBe(['doctor', 'technician']);

    $this->actingAs($customer->fresh(), 'customer')->getJson('/api/v1/me/chat?with=doctor')->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'للطبيب');
    $this->getJson('/api/v1/me/chat')->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'للفني');
    $this->postJson('/api/v1/me/chat/messages', ['body' => 'x', 'with' => 'hacker'])->assertCreated();
    expect(Conversation::count())->toBe(2);
});

// --- login vs register

it('refuses to log in a number with no account and points to registration', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567', 'intent' => 'login'])->assertNotFound()->assertJsonPath('code', 'no_account');
    expect(OtpCode::count())->toBe(0);
});

it('refuses to register a number that already has an account', function () {
    Customer::factory()->create(['phone' => '+966501234567']);

    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567', 'intent' => 'register'])->assertStatus(409)->assertJsonPath('code', 'account_exists');
});

it('registers a new customer with a name, and logs in an existing one', function () {
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567', 'intent' => 'register'])->assertStatus(202);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456', 'name' => 'نوره'])->assertOk()->assertJsonPath('data.customer.name', 'نوره');

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp', ['phone' => '0501234567', 'intent' => 'login'])->assertStatus(202);
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '0501234567', 'code' => '123456', 'name' => 'اسم آخر'])->assertOk()->assertJsonPath('data.customer.name', 'نوره');

    $this->postJson('/api/v1/auth/otp', ['phone' => '0509999999', 'intent' => 'bogus'])->assertUnprocessable();
});
