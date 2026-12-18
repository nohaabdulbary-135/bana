<?php

use App\Filament\Pages\Reports;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Services\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function sale(Branch $branch, ProductVariant $variant, int $quantity, string $status = 'completed', ?string $at = null): Order
{
    $at = $at ? Carbon\Carbon::parse($at, 'UTC') : now();
    $order = Order::create([
        'number' => 'T-'.fake()->unique()->numberBetween(1, 999999), 'customer_id' => Customer::factory()->create()->id, 'status' => $status,
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'cash_on_pickup', 'deposit_percent' => 0,
        'currency_code' => 'SAR', 'currency_decimals' => 2, 'subtotal' => 1000 * $quantity, 'deposit_amount' => 0, 'is_estimated' => false,
        'completed_at' => $status === 'completed' ? $at : null,
    ]);
    $order->items()->create([
        'product_variant_id' => $variant->id, 'product_name' => $variant->product->name, 'brand_name' => $variant->product->brand->name,
        'sku' => $variant->sku, 'color_name' => $variant->color_name, 'quantity' => $quantity, 'frame_price' => 1000, 'lens_price' => 0,
        'addons_price' => 0, 'is_estimated' => false, 'rx_mode' => 'none',
    ]);

    return $order;
}

function rows(SalesReport $report, string $title): array
{
    return collect($report->sections())->firstWhere('title', $title)['rows'];
}

beforeEach(function () {
    $this->travelTo('2026-12-19 12:00:00');
    $this->variant = ProductVariant::factory()->create();
    [$this->a, $this->b] = Branch::factory()->count(2)->create()->all();
});

it('counts completed orders only and ranks the branches', function () {
    sale($this->a, $this->variant, 1);
    sale($this->b, $this->variant, 3);
    sale($this->b, $this->variant, 5, 'cancelled');
    sale($this->a, $this->variant, 7, 'pending');

    $report = new SalesReport('2026-12-01', '2026-12-19');

    expect(rows($report, 'الملخص')[0][1])->toBe('40.00 SAR')
        ->and(rows($report, 'الفروع')[0])->toBe([$this->b->name, 3000, 1, 3000, '50%'])
        ->and(rows($report, 'الأكثر مبيعًا بالعدد')[0][3])->toBe(4);
});

it('dates a sale by the day in the business timezone', function () {
    // 22:30 UTC on the 18th is already the 19th in Riyadh.
    sale($this->a, $this->variant, 1, at: '2026-12-18 22:30:00');

    expect(rows(new SalesReport('2026-12-19', '2026-12-19'), 'الملخص')[1][1])->toBe(1)
        ->and(rows(new SalesReport('2026-12-18', '2026-12-18'), 'الملخص')[1][1])->toBe(0);
});

it('keeps a branch-scoped employee to their branch, whatever the page is told', function () {
    sale($this->a, $this->variant, 1);
    sale($this->b, $this->variant, 3);
    $role = Role::create(['key' => 'r', 'name' => 'r', 'permissions' => ['reports.view'], 'is_super' => false, 'is_branch_scoped' => true]);
    $this->actingAs(User::factory()->create(['role_id' => $role->id, 'branch_id' => $this->a->id]));

    $page = Livewire::test(Reports::class)->set('branch', (string) $this->b->id)->assertOk()->instance();

    expect(rows($page->report(), 'الملخص')[0][1])->toBe('10.00 SAR')
        ->and(collect($page->report()->sections())->pluck('title'))->not->toContain('أعلى 10 عملاء');
});

it('is closed without the permission, and to a branch role with no branch', function () {
    $none = Role::create(['key' => 'n', 'name' => 'n', 'permissions' => [], 'is_super' => false, 'is_branch_scoped' => false]);
    $this->actingAs(User::factory()->create(['role_id' => $none->id]));
    expect(Reports::canAccess())->toBeFalse();

    $lost = Role::create(['key' => 'l', 'name' => 'l', 'permissions' => ['reports.view'], 'is_super' => false, 'is_branch_scoped' => true]);
    $this->actingAs(User::factory()->create(['role_id' => $lost->id, 'branch_id' => null]));
    expect(Reports::canAccess())->toBeFalse();
});

it('shows every section to the general manager and exports them to Excel', function () {
    sale($this->a, $this->variant, 2);
    $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'general_manager')->value('id')]));

    Livewire::test(Reports::class)->assertOk()->assertSee('أعلى 10 عملاء')->set('period', 'year')->assertOk()->callAction('export')->assertFileDownloaded('report-2026-01-01_2026-12-19.xlsx');
});
