<?php

use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Widgets\LatestOrders;
use App\Filament\Widgets\NeedsAttention;
use App\Filament\Widgets\QuickLinks;
use App\Filament\Widgets\SalesWeek;
use App\Filament\Widgets\TopSellers;
use App\Filament\Widgets\Welcome;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->riyadh = Branch::factory()->create(['name' => 'فرع الرياض']);
    $this->jeddah = Branch::factory()->create(['name' => 'فرع جدة']);
});

function dashboardOrder(Branch $branch, string $status = 'pending', array $with = [], ?ProductVariant $variant = null, int $quantity = 1): Order
{
    $order = Order::create([
        'number' => 'BN-'.fake()->unique()->numerify('######'), 'customer_id' => Customer::factory()->create()->id, 'status' => $status, 'fulfillment' => 'pickup',
        'branch_id' => $branch->id, 'payment_method' => 'cash', 'deposit_percent' => 0, 'currency_code' => 'SAR', 'currency_decimals' => 2,
        'subtotal' => 10000, 'deposit_amount' => 0, 'completed_at' => $status === 'completed' ? now() : null, ...$with,
    ]);
    $variant ??= ProductVariant::factory()->create();
    $order->items()->create([
        'product_variant_id' => $variant->id, 'product_name' => $variant->product->name, 'sku' => $variant->sku, 'color_name' => $variant->color_name,
        'quantity' => $quantity, 'frame_price' => 10000, 'lens_price' => 0, 'addons_price' => 0, 'rx_mode' => 'none',
    ]);

    return $order;
}

it('opens for every role and shows each only what it may see', function () {
    $this->actingAs(User::factory()->create(['name' => 'نوره']))->get('/admin')->assertOk()->assertSee('نوره')
        ->assertSee('مبيعات آخر 7 أيام')->assertSee('آخر الطلبات')->assertSee('إضافة منتج')->assertSee('bana-admin.css');

    Role::where('key', 'branch_staff')->update(['permissions' => ['orders.manage']]);
    $this->actingAs(User::factory()->withRole('branch_staff')->create(['branch_id' => $this->riyadh->id]))->get('/admin')->assertOk()
        ->assertSee('طلبات بانتظار التأكيد')->assertDontSee('مبيعات آخر 7 أيام')->assertDontSee('وصفات للمراجعة')->assertDontSee('إضافة منتج');
    expect(SalesWeek::canView())->toBeFalse()->and(TopSellers::canView())->toBeFalse()->and(QuickLinks::canView())->toBeFalse();

    Role::where('key', 'doctor')->update(['permissions' => []]);
    $this->actingAs(User::factory()->withRole('doctor')->create())->get('/admin')->assertOk()->assertSee('أهلًا بك في لوحة بانا');
    expect(NeedsAttention::canView())->toBeFalse()->and(LatestOrders::canView())->toBeFalse();
});

it('counts and lists only the orders of a branch for its staff', function () {
    $mine = dashboardOrder($this->riyadh);
    $other = dashboardOrder($this->jeddah);
    dashboardOrder($this->jeddah);
    Role::where('key', 'branch_staff')->update(['permissions' => ['orders.manage', 'reports.view']]);
    dashboardOrder($this->jeddah, 'completed', ['subtotal' => 77700]);

    $this->actingAs(User::factory()->withRole('branch_staff')->create(['branch_id' => $this->riyadh->id]));
    Livewire::test(Welcome::class)->assertSee('طلب واحد ينتظر');
    Livewire::test(LatestOrders::class)->assertSee($mine->number)->assertDontSee($other->number);
    Livewire::test(SalesWeek::class)->assertDontSee('777.00');

    $this->actingAs(User::factory()->create());
    Livewire::test(Welcome::class)->assertSee('3 طلبات تنتظر');
    Livewire::test(SalesWeek::class)->assertSee('777.00');
});

it('links each card to a page showing just those rows', function () {
    $this->actingAs(User::factory()->create());
    $pending = dashboardOrder($this->riyadh);
    $done = dashboardOrder($this->riyadh, 'completed');
    $waiting = Customer::factory()->create()->conversations()->create(['topic' => 'technician', 'last_message_at' => now()]);
    $waiting->messages()->create(['sender' => 'customer', 'body' => 'سؤال']);
    $read = Customer::factory()->create()->conversations()->create(['topic' => 'technician', 'last_message_at' => now()]);
    $read->messages()->create(['sender' => 'customer', 'body' => 'سؤال', 'read_at' => now()]);
    $soldOut = ProductVariant::factory()->create()->product;
    $held = ProductVariant::factory()->create();
    BranchStock::factory()->for($held, 'variant')->for($this->riyadh)->create(['quantity' => 2]);

    $links = collect((fn (): array => $this->getViewData()['cards'])->call(new NeedsAttention))->pluck('url');
    $rows = function (string $page, string $url) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return Livewire::withQueryParams($query)->test($page);
    };

    $rows(ListOrders::class, $links[0])->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$done]);
    $rows(ListConversations::class, $links[2])->assertCanSeeTableRecords([$waiting])->assertCanNotSeeTableRecords([$read]);
    $rows(ListProducts::class, $links[3])->assertCanSeeTableRecords([$soldOut])->assertCanNotSeeTableRecords([$held->product]);
});

it('ranks products by pieces sold, counting their colors together and only completed orders', function () {
    $this->actingAs(User::factory()->create());
    $classic = Product::factory()->create(['name' => 'كلاسيك']);
    [$black, $brown] = ProductVariant::factory()->count(2)->for($classic)->create();
    $round = ProductVariant::factory()->for(Product::factory()->create(['name' => 'دائري']))->create();
    dashboardOrder($this->riyadh, 'completed', [], $black, 2);
    dashboardOrder($this->riyadh, 'completed', [], $brown, 2);
    dashboardOrder($this->riyadh, 'completed', [], $round, 3);
    dashboardOrder($this->riyadh, 'cancelled', [], $round, 50);

    Livewire::test(TopSellers::class)->assertSeeInOrder(['كلاسيك', 'العدد: 4', 'دائري', 'العدد: 3']);
});

it('links to the store only when its address is set', function () {
    $this->actingAs(User::factory()->create());

    config(['bana.web_url' => 'http://localhost:8081']);
    Livewire::test(Welcome::class)->assertDontSee('فتح المتجر');
    config(['bana.web_url' => 'https://shop.example.com']);
    Livewire::test(Welcome::class)->assertSee('https://shop.example.com');
});

it('has something to say before the first order', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(SalesWeek::class)->assertSee('لا توجد طلبات مكتملة');
    Livewire::test(TopSellers::class)->assertSee('بعد أول طلب مكتمل');
    Livewire::test(LatestOrders::class)->assertSee('لا توجد طلبات بعد');
});
