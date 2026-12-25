<?php

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\LensType;
use App\Models\Order;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LensSeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    Storage::fake('public');
    Storage::fake('local');
    $this->seed([CatalogSeeder::class, LensSeeder::class, StockSeeder::class]);
});

/** A customer with a placed order, a prescription photo and a message, all made through the API. */
function testActivity(): Customer
{
    $customer = Customer::factory()->create();
    $variant = ProductVariant::first();
    $branch = Branch::first();
    test()->actingAs($customer, 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
    ])->assertCreated();
    test()->postJson('/api/v1/me/prescriptions', ['consent' => true, 'image' => UploadedFile::fake()->image('rx.jpg')])->assertCreated();
    test()->postJson('/api/v1/me/chat/messages', ['body' => 'مرحبا'])->assertCreated();

    return $customer;
}

it('removes test activity and the demo catalog but keeps what the company set up', function () {
    $manager = User::factory()->create();
    testActivity();
    $own = Product::factory()->create(['slug' => 'company-frame']);
    $ownBranch = Branch::factory()->create(['name' => 'فرع العليا']);
    $rxFile = Prescription::first()->image_path;
    expect($manager->notifications()->count())->toBeGreaterThan(0);

    $this->artisan('bana:wipe-demo')->expectsQuestion('اكتب «حذف» للتأكيد (لا يمكن التراجع)', 'حذف')->assertSuccessful();

    expect(Order::count())->toBe(0)
        ->and(Customer::count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(Product::pluck('slug')->all())->toBe(['company-frame'])
        ->and(Branch::pluck('name')->all())->toBe(['فرع العليا'])
        ->and(BranchStock::whereNotIn('branch_id', [$ownBranch->id])->count())->toBe(0)
        ->and(Brand::whereIn('slug', ['bana', 'lucile', 'letchi', 'blur'])->count())->toBe(4)
        ->and(LensType::count())->toBeGreaterThan(0)
        ->and(User::whereKey($manager->id)->exists())->toBeTrue()
        ->and($own->fresh())->not->toBeNull();
    Storage::disk('local')->assertMissing($rxFile);
    Storage::disk('public')->assertMissing('products/01.png');
});

it('deletes nothing without the typed confirmation', function () {
    testActivity();

    $this->artisan('bana:wipe-demo')->expectsQuestion('اكتب «حذف» للتأكيد (لا يمكن التراجع)', 'نعم')->assertFailed();

    expect(Order::count())->toBe(1)->and(Product::count())->toBe(count(CatalogSeeder::demoSlugs()));
});

it('refuses to run on production unless told to', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('bana:wipe-demo', ['--force' => true])->assertFailed();
    expect(Product::count())->toBe(count(CatalogSeeder::demoSlugs()));

    $this->artisan('bana:wipe-demo', ['--force' => true, '--allow-production' => true])->assertSuccessful();
    expect(Product::count())->toBe(0);
});
