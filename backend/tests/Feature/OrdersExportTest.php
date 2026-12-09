<?php

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Support\OrdersExporter;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

uses(RefreshDatabase::class);

function makeOrder(Branch $branch, array $order = [], array $item = []): Order
{
    $order = Order::create([
        'number' => 'BN-'.fake()->unique()->numerify('######'), 'customer_id' => Customer::factory()->create(['name' => '=HYPERLINK("x")'])->id,
        'status' => 'completed', 'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'deposit', 'deposit_percent' => 20,
        'currency_code' => 'SAR', 'currency_decimals' => 2, 'subtotal' => 1650000, 'deposit_amount' => 330000, ...$order,
    ]);
    $variant = ProductVariant::factory()->create();
    $order->items()->create([
        'product_variant_id' => $variant->id, 'product_name' => 'مستطيل', 'sku' => 'BN-001', 'color_name' => 'أسود', 'quantity' => 2, 'frame_price' => 1000000,
        'lens_name' => 'عدسة', 'lens_price' => 500000, 'addons' => [['name' => 'طبقة', 'price' => 50000]], 'addons_price' => 50000, 'prescription' => ['right' => ['sph' => -1.5]], 'rx_mode' => 'manual', ...$item,
    ]);

    return $order;
}

/** @return list<list<mixed>> */
function readSheet(string $path): array
{
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();

    return $rows;
}

it('exports one row per order line in whole currency units, with no medical data', function () {
    makeOrder(Branch::factory()->create());

    $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    $rows = app(OrdersExporter::class)->write(Order::query(), $path);
    $sheet = readSheet($path);
    unlink($path);

    expect($rows)->toBe(1)->and($sheet[0])->toBe(OrdersExporter::HEADERS)
        ->and($sheet[1][8])->toBe('BN-001')
        ->and($sheet[1][12])->toEqual(10000)
        ->and($sheet[1][17])->toEqual(31000)
        ->and($sheet[1][19])->toEqual(3300)
        ->and($sheet[1][3])->toStartWith("'=")
        ->and(json_encode($sheet))->not->toContain('-1.5');
});

it('downloads from the orders screen for the chosen dates and statuses', function () {
    $branch = Branch::factory()->create();
    makeOrder($branch);
    makeOrder($branch, ['status' => 'cancelled']);

    Livewire::actingAs(User::factory()->create(), 'web')->test(ListOrders::class)
        ->callAction('exportExcel', ['from' => now()->subDay()->toDateString(), 'to' => now()->toDateString(), 'statuses' => ['completed']])
        ->assertFileDownloaded();
});

it('warns instead of downloading an empty file', function () {
    makeOrder(Branch::factory()->create());

    Livewire::actingAs(User::factory()->create(), 'web')->test(ListOrders::class)
        ->callAction('exportExcel', ['from' => now()->subYear()->toDateString(), 'to' => now()->subMonths(6)->toDateString(), 'statuses' => []])
        ->assertNotified('لا توجد طلبات في هذه الفترة.');
});

it('exports only the branch of branch staff', function () {
    $mine = Branch::factory()->create();
    makeOrder($mine);
    makeOrder(Branch::factory()->create());
    $staff = User::factory()->withRole('branch_staff')->create(['branch_id' => $mine->id]);
    $this->actingAs($staff, 'web');

    $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    $rows = app(OrdersExporter::class)->write(OrderResource::getEloquentQuery(), $path);
    unlink($path);

    expect($rows)->toBe(1);
});

it('keeps international phone numbers intact while neutralizing formulas', function () {
    $order = makeOrder(Branch::factory()->create());
    $order->customer->update(['phone' => '+966501234567']);

    $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    app(OrdersExporter::class)->write(Order::query(), $path);
    $sheet = readSheet($path);
    unlink($path);

    expect($sheet[1][4])->toBe('+966501234567')
        ->and($sheet[1][3])->toBe("'=HYPERLINK(\"x\")");
});
