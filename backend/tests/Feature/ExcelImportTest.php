<?php

use App\Filament\Resources\BranchStocks\Pages\ListBranchStocks;
use App\Filament\Resources\ImportRuns\Pages\ListImportRuns;
use App\Filament\Support\CatalogSheetImporter;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Currency;
use App\Models\ImportRun;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

uses(RefreshDatabase::class);

/** Writes a temp sheet and returns its path. */
function sheet(array $rows, string $extension = 'csv'): string
{
    $path = tempnam(sys_get_temp_dir(), 'sheet-').'.'.$extension;

    if ($extension === 'csv') {
        file_put_contents($path, collect($rows)->map(fn (array $row): string => implode(',', $row))->implode("\n"));

        return $path;
    }

    $writer = new Writer;
    $writer->openToFile($path);
    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row));
    }
    $writer->close();

    return $path;
}

it('previews stock changes without writing anything', function () {
    $variant = ProductVariant::factory()->create(['sku' => 'FR-001']);
    $kept = ProductVariant::factory()->create(['sku' => 'FR-002']);
    $branch = Branch::factory()->create(['name' => 'فرع صنعاء']);
    BranchStock::factory()->for($kept, 'variant')->for($branch)->create(['quantity' => 5]);

    $plan = app(CatalogSheetImporter::class)->analyze('stock', sheet([
        ['sku', 'الفرع', 'الكمية'],
        ['fr-001', 'فرع صنعاء', '10'],
        ['FR-002', 'فرع صنعاء', '5'],
        ['NOPE', 'فرع صنعاء', '1'],
        ['FR-001', 'فرع غير موجود', '1'],
        ['FR-001', 'فرع صنعاء', '-3'],
        ['FR-001', 'فرع صنعاء', '2'],
    ]), 'csv');

    expect($plan)->created->toBe(1)->unchanged->toBe(1)->updated->toBe(0)
        ->and(collect($plan['failures'])->pluck('row')->all())->toBe([4, 5, 6, 7])
        ->and(BranchStock::count())->toBe(1);
});

it('applies a stock sheet from a real xlsx and logs the run', function () {
    $user = User::factory()->create();
    $variant = ProductVariant::factory()->create(['sku' => 'FR-001']);
    $branch = Branch::factory()->create(['name' => 'فرع عدن']);
    BranchStock::factory()->for($variant, 'variant')->for($branch)->create(['quantity' => 1]);
    $importer = app(CatalogSheetImporter::class);

    $plan = $importer->analyze('stock', sheet([['sku', 'branch', 'quantity'], ['FR-001', 'فرع عدن', 8]], 'xlsx'), 'xlsx');
    $run = $importer->apply($plan, 'stock.xlsx', $user);

    expect(BranchStock::first()->quantity)->toBe(8)
        ->and($run)->updated_count->toBe(1)->failed_count->toBe(0)->user_id->toBe($user->id);
});

it('imports prices in whole units and checks the compare-at price', function () {
    Currency::factory()->base()->create(['decimals' => 2]);
    $a = ProductVariant::factory()->create(['sku' => 'FR-001', 'price' => 100]);
    $b = ProductVariant::factory()->create(['sku' => 'FR-002', 'price' => 100]);
    $importer = app(CatalogSheetImporter::class);

    $plan = $importer->analyze('prices', sheet([
        ['sku', 'السعر', 'السعر قبل الخصم'],
        ['FR-001', '185.50', '250'],
        ['FR-002', '300', '200'],
    ]), 'csv');
    $importer->apply($plan, 'prices.csv', null);

    expect($a->fresh())->price->toBe(18550)->compare_at_price->toBe(25000)
        ->and($b->fresh()->price)->toBe(100)
        ->and($plan['failures'])->toHaveCount(1);
});

it('reports missing columns instead of importing', function () {
    $plan = app(CatalogSheetImporter::class)->analyze('stock', sheet([['sku', 'الفرع'], ['FR-001', 'x']]), 'csv');

    expect($plan['failures'][0]['reason'])->toContain('الكمية')->and($plan['changes'])->toBe([]);
});

it('imports from the stock screen and keeps a history entry', function () {
    $this->actingAs(User::factory()->create());
    ProductVariant::factory()->create(['sku' => 'FR-001']);
    Branch::factory()->create(['name' => 'فرع عدن']);
    $file = UploadedFile::fake()->createWithContent('stock.csv', "sku,الفرع,الكمية\nFR-001,فرع عدن,12\n");

    Livewire::test(ListBranchStocks::class)
        ->callAction('importExcel', ['type' => 'stock', 'file' => $file])
        ->assertHasNoActionErrors();

    expect(BranchStock::first()->quantity)->toBe(12);
    $run = ImportRun::first();
    Livewire::test(ListImportRuns::class)->assertOk()->assertCanSeeTableRecords([$run]);
});

it('builds a downloadable template with current values', function () {
    ProductVariant::factory()->create(['sku' => 'FR-001']);
    Branch::factory()->create(['name' => 'فرع عدن']);
    $path = tempnam(sys_get_temp_dir(), 'tpl-').'.xlsx';

    app(CatalogSheetImporter::class)->writeTemplate('stock', $path);
    $plan = app(CatalogSheetImporter::class)->analyze('stock', $path, 'xlsx');

    expect($plan)->unchanged->toBe(0)->created->toBe(1)->and($plan['failures'])->toBe([]);
});

it('renders the preview step with changes and rejected rows', function () {
    $this->actingAs(User::factory()->create());
    ProductVariant::factory()->create(['sku' => 'FR-001']);
    Branch::factory()->create(['name' => 'فرع عدن']);
    $file = UploadedFile::fake()->createWithContent('stock.csv', "sku,الفرع,الكمية\nFR-001,فرع عدن,12\nNOPE,فرع عدن,1\n");

    $page = Livewire::test(ListBranchStocks::class)->instance();
    $preview = (new ReflectionMethod($page, 'previewHtml'))->invoke($page, 'stock', [$file])->toHtml();

    expect($preview)->toContain('FR-001 — فرع عدن')->toContain('الصنف «NOPE» غير موجود');
});

it('limits a branch-restricted importer to their own branch and prices to catalog managers', function () {
    Currency::factory()->base()->create(['decimals' => 2]);
    ProductVariant::factory()->create(['sku' => 'FR-001', 'price' => 100]);
    $own = Branch::factory()->create(['name' => 'فرع الرياض']);
    Branch::factory()->create(['name' => 'فرع جدة']);
    Role::where('key', 'branch_staff')->update(['permissions' => ['stock.manage', 'imports.manage']]);
    $staff = User::factory()->withRole('branch_staff')->create(['branch_id' => $own->id]);
    $importer = app(CatalogSheetImporter::class);

    $plan = $importer->analyze('stock', sheet([['sku', 'الفرع', 'الكمية'], ['FR-001', 'فرع الرياض', 4], ['FR-001', 'فرع جدة', 9]]), 'csv', $staff);
    expect($plan['created'])->toBe(1)
        ->and($plan['failures'])->toHaveCount(1)
        ->and($plan['failures'][0]['reason'])->toContain('فرع جدة');

    $importer->apply($plan, 'stock.csv', $staff);
    expect(BranchStock::pluck('branch_id')->all())->toBe([$own->id]);

    $prices = $importer->analyze('prices', sheet([['sku', 'السعر'], ['FR-001', '500']]), 'csv', $staff);
    expect($prices['changes'])->toBe([])->and($prices['failures'][0]['reason'])->toContain('صلاحية');

    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tpl-'.uniqid().'.xlsx';
    $importer->writeTemplate('stock', $path, $staff);
    $template = $importer->analyze('stock', $path, 'xlsx', $staff);
    unlink($path);
    expect($template['changes'])->toHaveCount(1)->and($template['changes'][0]['branch_id'])->toBe($own->id);
});
