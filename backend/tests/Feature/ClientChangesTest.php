<?php

use App\Filament\Resources\LensAddons\Pages\CreateLensAddon;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\LensAddon;
use App\Models\LensType;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    $this->customer = Customer::factory()->create();
});

it('filters frames by audience and then by glasses type', function () {
    $men = Category::factory()->create(['slug' => 'men']);
    $sun = Category::factory()->create(['slug' => 'sun', 'kind' => 'type']);
    $menSun = Product::factory()->create();
    $menOnly = Product::factory()->create();
    foreach ([$menSun, $menOnly] as $product) {
        ProductVariant::factory()->create(['product_id' => $product->id]);
    }
    $menSun->categories()->sync([$men->id, $sun->id]);
    $menOnly->categories()->sync([$men->id]);

    $this->getJson('/api/v1/products?category=men')->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/products?category=men&type=sun')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $menSun->slug);
    $this->getJson('/api/v1/home')->assertJsonFragment(['slug' => 'sun', 'kind' => 'type']);
});

it('requires a lens origin once staff have added one', function () {
    $branch = Branch::factory()->create();
    $variant = ProductVariant::factory()->create();
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 5]);
    $type = LensType::factory()->create(['requires_prescription' => false]);

    Livewire::actingAs(User::factory()->create(), 'web')->test(CreateLensAddon::class)
        ->fillForm(['name' => 'ألماني', 'slug' => 'german', 'group' => 'origin', 'price' => 100])
        ->call('create')->assertHasNoFormErrors();
    $origin = LensAddon::where('slug', 'german')->firstOrFail();

    $order = fn (array $addons) => $this->actingAs($this->customer, 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'lens' => ['type_id' => $type->id, 'addon_ids' => $addons]]],
    ]);

    $order([])->assertUnprocessable();
    $order([$origin->id])->assertCreated();
    $this->getJson('/api/v1/lenses')->assertJsonPath('data.groups.0.key', 'origin')->assertJsonPath('data.groups.0.required', true);
});

it('lists the doctors and technicians who can answer, with their branch', function () {
    $branch = Branch::factory()->create(['name' => 'العليا']);
    $doctor = User::factory()->withRole('doctor')->create(['name' => 'د. سارة', 'branch_id' => $branch->id]);
    User::factory()->withRole('doctor')->create(['is_active' => false]);
    User::factory()->create();

    $this->actingAs($this->customer, 'customer')->getJson('/api/v1/me/chat/staff?with=doctor')
        ->assertOk()->assertExactJson(['data' => [['id' => $doctor->id, 'name' => 'د. سارة', 'branch' => 'العليا']]]);
});

it('keeps a separate private thread with each chosen doctor', function () {
    $first = User::factory()->withRole('doctor')->create();
    $second = User::factory()->withRole('doctor')->create();
    $this->actingAs($this->customer, 'customer');

    $this->postJson('/api/v1/me/chat/messages', ['body' => 'للأول', 'with' => 'doctor', 'staff' => $first->id])->assertCreated();
    $this->getJson("/api/v1/me/chat?with=doctor&staff={$second->id}")->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/me/chat?with=doctor&staff={$first->id}")->assertJsonCount(1, 'data')->assertJsonPath('meta.assignee', $first->name);
    $this->getJson('/api/v1/me/chat?with=doctor')->assertJsonCount(0, 'data');

    expect(Conversation::sole()->assigned_to)->toBe($first->id)
        ->and($first->notifications()->count())->toBe(1)
        ->and($second->notifications()->count())->toBe(0);
});

it('rejects a choice who is not a doctor, and continues an older assigned thread', function () {
    $technician = User::factory()->withRole('optics_technician')->create();
    $doctor = User::factory()->withRole('doctor')->create();
    $this->actingAs($this->customer, 'customer');

    $this->postJson('/api/v1/me/chat/messages', ['body' => 'x', 'with' => 'doctor', 'staff' => $technician->id])->assertUnprocessable();

    $old = $this->customer->conversations()->create(['topic' => 'doctor', 'assigned_to' => $doctor->id]);
    $this->postJson('/api/v1/me/chat/messages', ['body' => 'x', 'with' => 'doctor', 'staff' => $doctor->id])->assertCreated();
    expect($old->messages()->count())->toBe(1)->and(Conversation::count())->toBe(1);
});

it('lets the manager give a doctor a branch', function () {
    $branch = Branch::factory()->create();
    $doctor = User::factory()->withRole('doctor')->create();

    Livewire::actingAs(User::factory()->create(), 'web')->test(EditUser::class, ['record' => $doctor->id])
        ->fillForm(['branch_id' => $branch->id])->call('save')->assertHasNoFormErrors();

    expect($doctor->fresh()->branch_id)->toBe($branch->id);
});

it('replaces old dialect lens texts but keeps texts edited in the panel', function () {
    $old = 'تشتي الإطار بس؟ يجيك بعدساته العادية من غير مقاس، وتقدر تركّب عدساتك بعدين.';
    $seeded = LensType::factory()->create(['slug' => 'no-prescription', 'description' => $old]);
    $edited = LensType::factory()->create(['slug' => 'reading', 'description' => 'نص كتبه العميل']);

    (require database_path('migrations/2026_12_13_000001_rewrite_dialect_lens_texts.php'))->up();

    expect($seeded->fresh()->description)->not->toContain('تشتي')
        ->and($edited->fresh()->description)->toBe('نص كتبه العميل');
});

it('prices a lens origin by lens type, falling back to its own price', function () {
    $reading = LensType::factory()->create(['requires_prescription' => false]);
    $other = LensType::factory()->create(['requires_prescription' => false]);

    Livewire::actingAs(User::factory()->create(), 'web')->test(CreateLensAddon::class)
        ->fillForm([
            'name' => 'ألماني', 'slug' => 'german', 'group' => 'origin', 'price' => 100,
            'typePrices' => [['lens_type_id' => $reading->id, 'price' => 250]],
        ])
        ->call('create')->assertHasNoFormErrors();
    $origin = LensAddon::where('slug', 'german')->firstOrFail();

    $this->getJson('/api/v1/lenses')->assertJsonPath("data.addons.0.type_prices.{$reading->id}", 25000);
    $quote = fn (LensType $type) => $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'addon_ids' => [$origin->id]]);
    $quote($reading)->assertJsonPath('data.addons_price', 25000);
    $quote($other)->assertJsonPath('data.addons_price', 10000);

    $branch = Branch::factory()->create();
    $variant = ProductVariant::factory()->create();
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 5]);
    $this->actingAs($this->customer, 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'lens' => ['type_id' => $reading->id, 'addon_ids' => [$origin->id]]]],
    ])->assertCreated()->assertJsonPath('data.items.0.addons_price', 25000);
});
