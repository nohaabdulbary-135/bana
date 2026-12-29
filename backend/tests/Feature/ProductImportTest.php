<?php

use App\Filament\Resources\BranchStocks\Pages\ListBranchStocks;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Support\CatalogSheetImporter;
use App\Filament\Support\ProductPhotos;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Currency;
use App\Models\ImportRun;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

uses(RefreshDatabase::class);

const PRODUCT_HEADER = ['كود الصنف *', 'اسم المنتج *', 'الماركة *', 'اللون *', 'السعر *', 'السعر قبل الخصم', 'الفئة', 'الشكل', 'الخامة', 'عرض العدسة', 'الجسر', 'الذراع'];

beforeEach(function () {
    Currency::factory()->base()->create(['decimals' => 2]);
});

function productSheet(array ...$rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'products-').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row));
    }
    $writer->close();

    return $path;
}

function productPlan(array ...$rows): array
{
    return app(CatalogSheetImporter::class)->analyze('frames', productSheet(PRODUCT_HEADER, ...$rows), 'xlsx');
}

it('previews new products without writing anything', function () {
    Brand::factory()->create(['name' => 'Lucile']);

    $plan = productPlan(
        ['BN-1', 'كلاسيك', 'lucile', 'أسود', 250],
        ['BN-2', 'كلاسيك', 'Lucile', 'فوشي', 250],
        ['BN-3', 'دائري', 'ماركة جديدة', 'أسود', 300],
    );

    expect($plan['created'])->toBe(3)->and($plan['failures'])->toBe([])
        ->and(implode(' ', $plan['notes']))->toContain('المنتجات الجديدة: 2')->toContain('ماركة جديدة')->not->toContain('Lucile')->toContain('فوشي')
        ->and(Product::count())->toBe(0)->and(Brand::count())->toBe(1);
});

it('adds products hidden, with one variant per color and the details from any of their rows', function () {
    $men = Category::factory()->create(['name' => 'رجالي', 'kind' => 'audience']);
    $sun = Category::factory()->create(['name' => 'شمسي', 'kind' => 'type']);
    $importer = app(CatalogSheetImporter::class);

    $plan = productPlan(
        ['BN-1', 'كلاسيك', 'Lucile', 'أسود', 250, 300],
        ['BN-2', 'كلاسيك', 'Lucile', 'فوشي', '1,250.50', '', 'رجالي، شمسي', 'مستطيل', 'أسيتات', 52, 18, 145],
        ['BN-3', 'كلاسيك', 'Letchi', 'أسود', 90],
    );
    $run = $importer->apply($plan, 'products.xlsx', null);

    $product = Product::whereRelation('brand', 'name', 'Lucile')->sole();
    expect($product)->is_active->toBeFalse()->kind->toBe('frame')->shape->toBe('rectangle')->material->toBe('acetate')
        ->lens_width->toBe(52)->bridge_width->toBe(18)->temple_length->toBe(145)
        ->and($product->categories->modelKeys())->toEqualCanonicalizing([$men->id, $sun->id])
        ->and($product->variants->pluck('sku')->all())->toBe(['BN-1', 'BN-2'])
        ->and($product->variants[0])->price->toBe(25000)->compare_at_price->toBe(30000)->color_hex->toBe('#1A1A1A')
        ->and($product->variants[1])->price->toBe(125050)->compare_at_price->toBeNull()->color_hex->toBe('#9CA3AF')
        ->and(Product::pluck('slug')->unique())->toHaveCount(2)
        ->and($run)->type->toBe('frames')->created_count->toBe(3);

    $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(0, 'data');
});

it('leaves existing codes alone and adds a new color to the product it belongs to', function () {
    $product = Product::factory()->for(Brand::factory()->create(['name' => 'Lucile']))->create(['name' => 'كلاسيك', 'is_active' => true]);
    $old = ProductVariant::factory()->for($product)->create(['sku' => 'BN-1', 'color_name' => 'أسود', 'price' => 100, 'sort_order' => 4]);

    $plan = productPlan(
        ['bn-1', 'اسم آخر', 'Lucile', 'أحمر', 999],
        ['BN-2', 'كلاسيك', 'Lucile', 'بني', 250],
        ['BN-3', 'كلاسيك', 'Lucile', 'أسود', 250],
    );
    app(CatalogSheetImporter::class)->apply($plan, 'x.xlsx', null);

    expect($plan)->created->toBe(1)->unchanged->toBe(1)
        ->and($plan['failures'])->toHaveCount(1)->and($plan['failures'][0])->row->toBe(4)
        ->and($old->fresh())->price->toBe(100)->color_name->toBe('أسود')
        ->and($product->fresh())->name->toBe('كلاسيك')->is_active->toBeTrue()
        ->and($product->variants()->where('sku', 'BN-2')->value('sort_order'))->toBe(5)
        // Customers already see this frame: the new color waits until staff switch it on.
        ->and($product->variants()->where('sku', 'BN-2')->value('is_active'))->toBeFalse()
        ->and($old->fresh()->is_active)->toBeTrue()
        ->and(Product::count())->toBe(1);
});

it('rejects bad rows with a reason and still takes the good ones', function (array $row, string $reason) {
    Category::factory()->create(['name' => 'رجالي', 'kind' => 'audience']);
    Category::factory()->create(['name' => 'المحاليل', 'kind' => 'accessory']);

    $plan = productPlan(['BN-1', 'كلاسيك', 'Lucile', 'أسود', 250, '', 'رجالي', 'دائري', '', 52], $row);

    expect($plan['created'])->toBe(1)->and($plan['failures'])->toHaveCount(1)
        ->and($plan['failures'][0]['row'])->toBe(3)->and($plan['failures'][0]['reason'])->toContain($reason);
})->with([
    'no code' => [['', 'آخر', 'Lucile', 'أسود', 250], 'كود الصنف فارغ'],
    'no brand' => [['BN-2', 'آخر', '', 'أسود', 250], 'الماركة فارغ'],
    'repeated code' => [['bn-1', 'آخر', 'Lucile', 'أسود', 250], 'مكرر في الملف'],
    'repeated color' => [['BN-2', 'كلاسيك', 'Lucile', 'أسود', 250], 'مكرر لنفس المنتج'],
    'free' => [['BN-2', 'آخر', 'Lucile', 'أسود', 0], 'أكبر من صفر'],
    'price text' => [['BN-2', 'آخر', 'Lucile', 'أسود', '12,50'], 'أكبر من صفر'],
    'old price too low' => [['BN-2', 'آخر', 'Lucile', 'أسود', 250, 200], 'السعر قبل الخصم'],
    'unknown shape' => [['BN-2', 'آخر', 'Lucile', 'أسود', 250, '', '', 'مثلث'], 'مثلث'],
    'unknown category' => [['BN-2', 'آخر', 'Lucile', 'أسود', 250, '', 'شتوي'], 'شتوي'],
    'category of another kind' => [['BN-2', 'آخر', 'Lucile', 'أسود', 250, '', 'المحاليل'], 'المحاليل'],
    'size out of range' => [['BN-2', 'آخر', 'Lucile', 'أسود', 250, '', '', '', '', 520], 'بين 30 و70'],
    'rows disagree' => [['BN-2', 'كلاسيك', 'Lucile', 'بني', 250, '', '', '', '', 54], 'يختلف عن صف آخر'],
]);

it('builds a template whose first sheet is ready to fill and whose example is never imported', function () {
    Brand::factory()->create(['name' => 'Lucile']);
    $path = tempnam(sys_get_temp_dir(), 'tpl-').'.xlsx';
    $importer = app(CatalogSheetImporter::class);
    $importer->writeTemplate('frames', $path);

    $plan = $importer->analyze('frames', $path, 'xlsx');
    expect($plan)->created->toBe(0)->and($plan['failures'])->toBe([]);

    $reader = new Reader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $sheets[] = $sheet->getName();
    }
    $reader->close();
    expect($sheets)->toBe(['المنتجات', 'شرح ومثال']);
});

it('needs the right to manage the catalog', function () {
    Role::where('key', 'branch_staff')->update(['permissions' => ['stock.manage', 'imports.manage']]);
    $staff = User::factory()->withRole('branch_staff')->create();

    $plan = app(CatalogSheetImporter::class)->analyze('frames', productSheet(PRODUCT_HEADER, ['BN-1', 'كلاسيك', 'Lucile', 'أسود', 250]), 'xlsx', $staff);

    expect($plan['changes'])->toBe([])->and($plan['failures'][0]['reason'])->toContain('صلاحية');
});

it('imports from the products screen, then shows the products together', function () {
    $this->actingAs(User::factory()->create());
    $file = UploadedFile::fake()->createWithContent('products.xlsx', file_get_contents(productSheet(
        PRODUCT_HEADER, ['BN-1', 'كلاسيك', 'Lucile', 'أسود', 250], ['BN-2', 'دائري', 'Lucile', 'بني', 300],
    )));

    Livewire::test(ListProducts::class)->callAction('importExcel', ['type' => 'frames', 'file' => $file])->assertHasNoActionErrors();
    expect(Product::where('is_active', false)->count())->toBe(2)->and(ImportRun::sole()->type)->toBe('frames');

    Livewire::test(ListProducts::class)->callTableBulkAction('show', Product::all());
    expect(Product::where('is_active', true)->count())->toBe(2);
    $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(2, 'data');
});

it('puts each photo on the code it is named after', function () {
    Storage::fake('public');
    Storage::disk('public')->put('products/old.png', 'x');
    Storage::disk('public')->put('products/shared.png', 'x');
    $a = ProductVariant::factory()->create(['sku' => 'BN-1', 'image_path' => null]);
    $slash = ProductVariant::factory()->create(['sku' => 'BN/2', 'image_path' => 'products/old.png']);
    $shared = ProductVariant::factory()->create(['sku' => 'BN-3', 'image_path' => 'products/shared.png']);
    ProductVariant::factory()->create(['sku' => 'BN-4', 'image_path' => 'products/shared.png']);

    $result = app(ProductPhotos::class)->attach([
        UploadedFile::fake()->image('bn-1.png'), UploadedFile::fake()->image('BN-2.png'), UploadedFile::fake()->image('BN-3.webp'),
        UploadedFile::fake()->image('BN-1.jpg'), UploadedFile::fake()->image('IMG_001.png'),
    ]);

    expect($result)->toBe(['added' => 1, 'replaced' => 2, 'unmatched' => ['BN-1.jpg', 'IMG_001.png']]);
    Storage::disk('public')->assertExists($a->fresh()->image_path);
    Storage::disk('public')->assertExists($slash->fresh()->image_path);
    Storage::disk('public')->assertMissing('products/old.png');
    Storage::disk('public')->assertExists('products/shared.png');
    expect($shared->fresh()->image_path)->not->toBe('products/shared.png');
});

it('uploads photos from the products screen', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());
    $variant = ProductVariant::factory()->create(['sku' => 'BN-1', 'image_path' => null]);

    Livewire::test(ListProducts::class)
        ->callAction('uploadPhotos', ['photos' => [UploadedFile::fake()->image('BN-1.png')]])
        ->assertHasNoActionErrors()->assertNotified();

    Storage::disk('public')->assertExists($variant->fresh()->image_path);
});

it('says clearly which import adds products and which one edits them', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(ListProducts::class)->assertActionHasLabel('importExcel', 'إضافة منتجات جديدة من Excel')
        ->mountAction('importExcel')->assertMountedActionModalSee(['ولا يعدّل الموجود', 'إضافة المنتجات']);
    Livewire::test(ListProducts::class)->mountAction('downloadTemplate')->assertMountedActionModalSee(['تنزيل الملف', 'محاليل وملحقات'])->assertMountedActionModalDontSee('إرسال')
        ->setActionData(['type' => 'contacts'])->callMountedAction()->assertFileDownloaded('bana-contacts.xlsx');
    Livewire::test(ListBranchStocks::class)->assertActionHasLabel('importExcel', 'تعديل الكميات أو الأسعار من Excel')
        ->mountAction('importExcel')->assertMountedActionModalSee(['ولا يضيف منتجات', 'حفظ التعديلات']);
});

// --- contact lenses

const CONTACT_HEADER = ['كود الصنف *', 'اسم المنتج *', 'الماركة *', 'مدة الاستخدام *', 'السعر *', 'SPH', 'CYL', 'AXIS', 'ADD', 'اللون', 'الفئة', 'نوع التصحيح', 'عدد العدسات في العلبة'];

function contactPlan(array ...$rows): array
{
    return app(CatalogSheetImporter::class)->analyze('contacts', productSheet(CONTACT_HEADER, ...$rows), 'xlsx');
}

it('adds contact lenses with one variant per color and power', function () {
    $clear = Category::factory()->create(['name' => 'طبية شفافة', 'kind' => 'contact']);

    $plan = contactPlan(
        ['CL-200', 'شهرية', 'Lucile', 'شهرية', 120, -2, '', '', '', '', 'طبية شفافة', '', 6],
        ['CL-225', 'شهرية', 'Lucile', '', 120, '−2.25'],
        ['CT-1', 'انحراف', 'Lucile', 'يومية', 180, -1, -0.75, 90],
        ['CM-1', 'متعددة', 'Lucile', 'monthly', 200, '+1.00', '', '', 2],
        ['CC-1', 'ملونة', 'Lucile', 'شهرية', 90, '', '', '', '', 'عسلي'],
    );
    expect($plan['failures'])->toBe([])->and($plan['changes'][1]['label'])->toContain('SPH -2.25');
    app(CatalogSheetImporter::class)->apply($plan, 'contacts.xlsx', null);

    $monthly = Product::where('name', 'شهرية')->sole();
    expect($monthly)->kind->toBe('contact')->wear_period->toBe('monthly')->lens_design->toBe('sphere')->pack_size->toBe(6)->is_active->toBeFalse()
        ->and($monthly->categories->modelKeys())->toBe([$clear->id])
        ->and($monthly->variants->pluck('sph')->all())->toBe([-2.0, -2.25])
        ->and($monthly->variants[0]->color_name)->toBe('شفافة')
        ->and(Product::where('name', 'انحراف')->sole())->lens_design->toBe('toric')
        ->and(ProductVariant::where('sku', 'CT-1')->sole())->cyl->toBe(-0.75)->axis->toBe(90)
        ->and(Product::where('name', 'متعددة')->sole())->lens_design->toBe('multifocal')
        ->and(ProductVariant::where('sku', 'CC-1')->sole()->isCorrective())->toBeFalse()
        ->and(ImportRun::sole()->type)->toBe('contacts');
});

it('adds a new power to a contact lens already in the catalog', function () {
    $product = Product::factory()->for(Brand::factory()->create(['name' => 'Lucile']))->create(['kind' => 'contact', 'name' => 'شهرية']);
    ProductVariant::factory()->for($product)->create(['sku' => 'CL-200', 'color_name' => 'شفافة', 'sph' => -2]);

    $plan = contactPlan(['CL-225', 'شهرية', 'Lucile', '', 120, -2.25], ['CL-X', 'شهرية', 'Lucile', '', 120, -2]);
    app(CatalogSheetImporter::class)->apply($plan, 'contacts.xlsx', null);

    expect($plan['failures'])->toHaveCount(1)->and($plan['failures'][0]['reason'])->toContain('مكرر')
        ->and($product->variants()->count())->toBe(2)->and(Product::count())->toBe(1);
});

it('rejects contact lens rows that could be a wrong lens', function (array $row, string $reason) {
    $plan = contactPlan(['CL-1', 'شهرية', 'Lucile', 'شهرية', 120, -2], $row);

    expect($plan['created'])->toBe(1)->and($plan['failures'])->toHaveCount(1)->and($plan['failures'][0]['reason'])->toContain($reason);
})->with([
    'no wear period' => [['CL-2', 'أخرى', 'Lucile', '', 120, -2], 'مدة الاستخدام فارغ'],
    'unknown wear period' => [['CL-2', 'أخرى', 'Lucile', 'قرن', 120, -2], 'قرن'],
    'same power twice' => [['CL-2', 'شهرية', 'Lucile', '', 120, -2, 0], 'مكرر لنفس المنتج'],
    'not a quarter step' => [['CL-2', 'شهرية', 'Lucile', '', 120, -2.1], 'SPH'],
    'out of range' => [['CL-2', 'شهرية', 'Lucile', '', 120, -200], 'SPH'],
    'cylinder without axis' => [['CL-2', 'شهرية', 'Lucile', '', 120, -2, -0.75], 'CYL يحتاج إلى AXIS'],
    'bad axis' => [['CL-2', 'شهرية', 'Lucile', '', 120, -2, -0.75, 200], 'AXIS'],
]);

it('shows examples in each template that the import itself accepts', function (string $type) {
    foreach (['رجالي' => 'audience', 'طبي' => 'type', 'طبية شفافة' => 'contact', 'المحاليل' => 'accessory'] as $name => $kind) {
        Category::factory()->create(['name' => $name, 'kind' => $kind]);
    }
    $path = tempnam(sys_get_temp_dir(), 'tpl-').'.xlsx';
    $importer = app(CatalogSheetImporter::class);
    $importer->writeTemplate($type, $path);
    expect($importer->analyze($type, $path, 'xlsx'))->created->toBe(0)->failures->toBe([]);

    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getName() === 'شرح ومثال' ? $sheet->getRowIterator() : [] as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    $from = collect($rows)->search(fn (array $row): bool => ($row[0] ?? '') === 'كود الصنف *');
    $to = collect($rows)->search(fn (array $row): bool => ($row[0] ?? '') === 'القيم المقبولة');
    $examples = array_values(array_filter(array_slice($rows, $from, $to - $from), fn (array $row): bool => filled($row[0] ?? null)));

    $plan = $importer->analyze($type, productSheet(...$examples), 'xlsx');
    expect($plan['failures'])->toBe([])->and($plan['created'])->toBe(count($examples) - 1);
})->with(['frames', 'contacts', 'accessories']);

it('adds accessories by size, and any other kind of product through its own category', function () {
    $solutions = Category::factory()->create(['name' => 'المحاليل', 'kind' => 'accessory']);
    $chains = Category::factory()->create(['name' => 'سلاسل النظارات', 'kind' => 'accessory']);

    $plan = app(CatalogSheetImporter::class)->analyze('accessories', productSheet(
        ['كود الصنف *', 'اسم المنتج *', 'الماركة *', 'السعر *', 'الحجم أو اللون', 'الفئة'],
        ['SOL-1', 'محلول', 'Lucile', 25, '120 مل', 'المحاليل'],
        ['SOL-2', 'محلول', 'Lucile', 55, '360 مل'],
        ['CH-1', 'سلسلة', 'Lucile', 30, '', 'سلاسل النظارات'],
        ['CH-2', 'سلسلة', 'Lucile', 30],
    ), 'xlsx');
    app(CatalogSheetImporter::class)->apply($plan, 'accessories.xlsx', null);

    $solution = Product::where('name', 'محلول')->sole();
    expect($plan['failures'])->toHaveCount(1)->and($plan['failures'][0]['reason'])->toContain('مكرر')
        ->and(implode(' ', $plan['notes']))->not->toContain('رمادية')
        ->and($solution)->kind->toBe('accessory')->is_active->toBeFalse()->lens_design->toBeNull()
        ->and($solution->categories->modelKeys())->toBe([$solutions->id])
        ->and($solution->variants->pluck('color_name')->all())->toBe(['120 مل', '360 مل'])
        ->and(Product::where('name', 'سلسلة')->sole()->categories->modelKeys())->toBe([$chains->id])
        ->and(ProductVariant::where('sku', 'CH-1')->value('color_name'))->toBe('حجم واحد')
        ->and(ImportRun::sole()->type)->toBe('accessories');
});
