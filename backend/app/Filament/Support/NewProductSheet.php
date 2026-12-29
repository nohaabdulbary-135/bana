<?php

namespace App\Filament\Support;

use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The «new products» sheets: frames (one row per color), contact lenses (one row per color and power) and
 * accessories, which covers everything else sold without a prescription (one row per size or color).
 * Rows with the same brand and name are one product. It only adds: a SKU already in the catalog is left as it is (prices and stock have their own sheets).
 */
class NewProductSheet
{
    use ReadsSheetCells;

    /**
     * Column title (shown in the template) and the other titles accepted for it.
     * To match the accounting system's own file, add its column titles here.
     */
    public const TITLES = [
        'sku' => ['كود الصنف', 'sku', 'كود', 'الكود', 'الباركود', 'باركود', 'barcode'],
        'name' => ['اسم المنتج', 'المنتج', 'الاسم', 'اسم الصنف', 'name'],
        'brand' => ['الماركة', 'ماركة', 'العلامة التجارية', 'brand'],
        'color_name' => ['اللون', 'لون', 'color'],
        'price' => ['السعر', 'سعر', 'سعر البيع', 'price'],
        'compare_at_price' => ['السعر قبل الخصم', 'سعر قبل الخصم', 'compare_at_price'],
        'categories' => ['الفئة', 'الفئات', 'category'],
        'shape' => ['الشكل', 'شكل', 'shape'],
        'material' => ['الخامة', 'خامة', 'material'],
        'lens_width' => ['عرض العدسة', 'lens_width'],
        'bridge_width' => ['الجسر', 'bridge_width'],
        'temple_length' => ['الذراع', 'temple_length'],
        'wear_period' => ['مدة الاستخدام', 'wear_period'],
        'lens_design' => ['نوع التصحيح', 'lens_design'],
        'pack_size' => ['عدد العدسات في العلبة', 'pack_size'],
        'sph' => ['SPH', 'الكروي', 'القوة'],
        'cyl' => ['CYL', 'الأسطواني'],
        'axis' => ['AXIS', 'المحور'],
        'add_power' => ['ADD', 'الإضافة'],
        'description' => ['الوصف', 'وصف', 'description'],
        'color_hex' => ['درجة اللون', 'color_hex'],
    ];

    /** Import type → the kind of product it adds, its columns in template order, and the ones that must be there. */
    private const SHEETS = [
        'frames' => [
            'kind' => 'frame', 'category_kinds' => ['audience', 'type'],
            'columns' => ['sku', 'name', 'brand', 'color_name', 'price', 'compare_at_price', 'categories', 'shape', 'material', 'lens_width', 'bridge_width', 'temple_length', 'description', 'color_hex'],
            'required' => ['sku', 'name', 'brand', 'color_name', 'price'],
        ],
        'contacts' => [
            'kind' => 'contact', 'category_kinds' => ['contact'],
            'columns' => ['sku', 'name', 'brand', 'wear_period', 'price', 'sph', 'cyl', 'axis', 'add_power', 'color_name', 'compare_at_price', 'categories', 'lens_design', 'pack_size', 'description', 'color_hex'],
            'required' => ['sku', 'name', 'brand', 'wear_period', 'price'],
        ],
        'accessories' => [
            'kind' => 'accessory', 'category_kinds' => ['accessory'],
            'columns' => ['sku', 'name', 'brand', 'price', 'color_name', 'compare_at_price', 'categories', 'description'],
            'required' => ['sku', 'name', 'brand', 'price'],
        ],
    ];

    /** Whole-number product fields with the same limits as the product form (frame sizes are in millimetres). */
    private const NUMBERS = ['lens_width' => [30, 70], 'bridge_width' => [10, 30], 'temple_length' => [100, 170], 'pack_size' => [1, 365]];

    /** Contact lens powers in quarter steps, limited like the product form. */
    private const POWERS = ['sph' => [-30, 30], 'cyl' => [-10, 10], 'add_power' => [0, 4]];

    /** A contact lens row with no color is a clear lens. */
    private const CLEAR = 'شفافة';

    /** Accessories come in sizes or colors; one with neither still needs an option name. */
    private const OPTION_TITLES = ['الحجم أو اللون', 'الحجم', 'اللون', 'الخيار', 'size', 'color'];

    private const ONE_SIZE = 'حجم واحد';

    /** Swatches for common color names; a color already used in the catalog wins over these. */
    private const SWATCHES = [
        'أسود' => '#1A1A1A', 'أبيض' => '#FFFFFF', 'رمادي' => '#8A8F98', 'بني' => '#6B4226', 'بيج' => '#D9C2A0', 'هافانا' => '#6B4226',
        'ذهبي' => '#C9A227', 'فضي' => '#B8BCC2', 'أزرق' => '#3B7DD8', 'كحلي' => '#1F3A6B', 'أحمر' => '#D84A4A', 'عنابي' => '#7A1F33',
        'أخضر' => '#3E9B6B', 'زيتي' => '#6B6B3A', 'وردي' => '#E58FB0', 'بنفسجي' => '#7D5BA6', 'برتقالي' => '#E8833A', 'أصفر' => '#E8C547', 'شفاف' => '#E9EEF2', self::CLEAR => '#FFFFFF',
    ];

    private const UNKNOWN_SWATCH = '#9CA3AF';

    public static function handles(string $type): bool
    {
        return isset(self::SHEETS[$type]);
    }

    /**
     * The accepted titles of each column of this sheet.
     *
     * @return array<string, list<string>>
     */
    public static function titles(string $type): array
    {
        return collect(self::SHEETS[$type]['columns'])->mapWithKeys(fn (string $column): array => [
            $column => $type === 'accessories' && $column === 'color_name' ? self::OPTION_TITLES : self::TITLES[$column],
        ])->all();
    }

    /**
     * @return list<string>
     */
    public static function required(string $type): array
    {
        return self::SHEETS[$type]['required'];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  list<array{number: int, cells: array<int, mixed>}>  $rows
     * @param  array<string, int>  $columns
     * @return array<string, mixed>
     */
    public function analyze(array $plan, array $rows, array $columns): array
    {
        $kind = self::SHEETS[$plan['type']]['kind'];
        $isContact = $kind === 'contact';
        $factor = 10 ** Currency::base()['decimals'];
        $brands = Brand::query()->get()->keyBy(fn (Brand $brand): string => $this->key($brand->name));
        $categories = $this->categories($plan['type'])->keyBy(fn (Category $category): string => $this->key($category->name));
        $existingSkus = ProductVariant::query()->pluck('sku')->mapWithKeys(fn (string $sku): array => [$this->key($sku) => true]);
        $existing = Product::query()->where('kind', $kind)->with(['brand:id,name', 'variants'])->get()
            ->keyBy(fn (Product $product): string => $this->productKey($product->brand->name, $product->name));
        $swatches = $this->swatches($kind);

        $products = [];
        $seen = [];
        $newBrands = [];
        $unknownColors = [];

        foreach ($rows as ['number' => $number, 'cells' => $cells]) {
            $cell = fn (string $column): mixed => isset($columns[$column]) ? ($cells[$columns[$column]] ?? null) : null;
            $sku = $this->text($cell('sku'));

            if ($sku !== '' && isset($existingSkus[$this->key($sku)])) {
                $plan['unchanged']++;
                $plan['changes'][] = ['row' => $number, 'label' => $sku, 'action' => 'unchanged', 'from' => null, 'to' => null];

                continue;
            }

            $errors = [];
            $name = $this->text($cell('name'));
            $brand = $this->text($cell('brand'));
            $color = $this->text($cell('color_name'));
            if ($color === '') {
                $color = ['contact' => self::CLEAR, 'accessory' => self::ONE_SIZE][$kind] ?? '';
            }

            foreach (['sku' => $sku, 'name' => $name, 'brand' => $brand, 'color_name' => $color] as $column => $value) {
                if ($value === '') {
                    $errors[] = self::TITLES[$column][0].' فارغ';
                } elseif (mb_strlen($value) > 255) {
                    $errors[] = self::TITLES[$column][0].' أطول من 255 حرفًا';
                }
            }

            if ($sku !== '' && isset($seen[$this->key($sku)])) {
                $errors[] = "الكود «{$sku}» مكرر في الملف";
            }

            $price = $this->amount($cell('price'));
            if ($price === null || $price <= 0) {
                $errors[] = 'السعر يجب أن يكون رقمًا أكبر من صفر';
            }

            $compare = null;
            if ($this->text($cell('compare_at_price')) !== '') {
                $compare = $this->amount($cell('compare_at_price'));
                if ($compare === null || $compare <= $price) {
                    $errors[] = 'السعر قبل الخصم يجب أن يكون رقمًا أكبر من السعر';
                }
            }

            $details = $this->details($cell, $categories, $errors);
            $powers = $isContact ? $this->powers($cell, $errors) : [];

            $hex = Str::upper($this->text($cell('color_hex')));
            if ($hex !== '' && ! preg_match('/^#[0-9A-F]{6}$/', $hex)) {
                $errors[] = 'درجة اللون تُكتب مثل #1A1A1A، أو تُترك فارغة';
            }

            $key = $this->productKey($brand, $name);
            $product = $products[$key] ?? [
                'id' => $existing[$key]->id ?? null, 'name' => $name, 'brand' => $brand, 'brand_id' => $brands[$this->key($brand)]->id ?? null,
                'details' => [], 'options' => isset($existing[$key]) ? $existing[$key]->variants->map(fn (ProductVariant $variant): string => $this->option($variant))->all() : [],
            ];

            $variant = new ProductVariant(['color_name' => $color, ...$powers]);
            if ($color !== '' && in_array($this->option($variant), $product['options'], true)) {
                $errors[] = ['frame' => 'اللون', 'contact' => 'اللون والمقاس', 'accessory' => 'الحجم أو اللون'][$kind]." «{$variant->displayName()}» مكرر لنفس المنتج";
            }

            if ($isContact && $product['id'] === null && ! isset($details['wear_period']) && ! isset($product['details']['wear_period']) && $this->text($cell('wear_period')) === '') {
                $errors[] = self::TITLES['wear_period'][0].' فارغ';
            }

            // Rows of one product must agree; an empty cell takes the value from the product's other rows.
            foreach ($details as $column => $value) {
                if (isset($product['details'][$column]) && $product['details'][$column] !== $value) {
                    $errors[] = self::TITLES[$column][0].' يختلف عن صف آخر لنفس المنتج';
                }
            }

            if ($errors !== []) {
                $plan['failures'][] = ['row' => $number, 'reason' => implode('، ', $errors)];

                continue;
            }

            $seen[$this->key($sku)] = true;
            $product['details'] += $details;
            $product['options'][] = $this->option($variant);
            $product['has_cyl'] = ($product['has_cyl'] ?? false) || (float) $variant->cyl !== 0.0;
            $product['has_add'] = ($product['has_add'] ?? false) || (float) $variant->add_power !== 0.0;
            $products[$key] = $product;

            if ($product['brand_id'] === null) {
                $newBrands[$this->key($brand)] = $brand;
            }

            if ($kind === 'accessory') {
                // The app shows no swatch for accessories.
                $hex = '#FFFFFF';
            } elseif ($hex === '') {
                $hex = $swatches[$this->key($color)] ?? self::UNKNOWN_SWATCH;
                if (! isset($swatches[$this->key($color)])) {
                    $unknownColors[$this->key($color)] = $color;
                }
            }

            $plan['created']++;
            $plan['changes'][] = [
                'row' => $number, 'label' => "{$sku} — {$name} ({$brand}) — {$variant->displayName()}", 'action' => 'create', 'from' => null, 'to' => $price, 'product' => $key,
                'variant' => [
                    ...$powers, 'sku' => $sku, 'color_name' => $color, 'color_hex' => $hex, 'price' => (int) round($price * $factor),
                    'compare_at_price' => $compare === null ? null : (int) round($compare * $factor),
                ],
            ];
        }

        if ($isContact) {
            // Left empty, the correction type follows from the powers.
            foreach ($products as $key => $product) {
                $products[$key]['details'] += ['lens_design' => match (true) {
                    $product['has_add'] => 'multifocal', $product['has_cyl'] => 'toric', default => 'sphere',
                }];
            }
        }

        $plan['products'] = $products;
        $plan['notes'] = $this->notes($products, $newBrands, $unknownColors);
        if ($plan['unchanged'] > 0) {
            $plan['notes'][] = "أكواد موجودة من قبل ولن تتغير: {$plan['unchanged']}. لتعديل كمياتها أو أسعارها استخدم صفحة «المخزون».";
        }

        return $plan;
    }

    /**
     * New products stay hidden from customers until staff add the photos and switch them on.
     *
     * @param  array<string, mixed>  $plan
     */
    public function apply(array $plan): void
    {
        $products = [];
        $order = [];
        $brandIds = [];

        foreach (collect($plan['changes'])->where('action', 'create') as $change) {
            $key = $change['product'];
            $data = $plan['products'][$key];

            if (! isset($products[$key])) {
                if ($data['id'] !== null) {
                    $products[$key] = Product::findOrFail($data['id']);
                } else {
                    $brandKey = $this->key($data['brand']);
                    $brandIds[$brandKey] ??= $data['brand_id'] ?? Brand::create(['name' => $data['brand'], 'slug' => $this->uniqueSlug(Brand::class, $data['brand'])])->id;

                    $products[$key] = Product::create([
                        ...collect($data['details'])->except('categories')->all(),
                        'kind' => self::SHEETS[$plan['type']]['kind'], 'brand_id' => $brandIds[$brandKey], 'name' => $data['name'],
                        'slug' => $this->uniqueSlug(Product::class, "{$data['brand']} {$data['name']}"), 'is_active' => false,
                    ]);
                    $products[$key]->categories()->sync($data['details']['categories'] ?? []);
                }
                $order[$key] = (int) $products[$key]->variants()->max('sort_order');
            }

            // A new color of a product customers already see waits, like a new product, until staff switch it on.
            $products[$key]->variants()->create([...$change['variant'], 'sort_order' => ++$order[$key], 'is_active' => $data['id'] === null]);
        }
    }

    /**
     * An empty sheet to fill, and a second one with an example and the accepted values.
     */
    public function writeTemplate(string $type, Writer $writer): void
    {
        $columns = self::SHEETS[$type]['columns'];
        $titles = array_map(fn (string $column): string => self::titles($type)[$column][0].(in_array($column, self::required($type), true) ? ' *' : ''), $columns);
        $brand = Brand::query()->orderBy('sort_order')->value('name') ?? 'bana';
        $categories = $this->categories($type)->pluck('name');

        $this->layout($writer->getCurrentSheet()->setName('المنتجات'), 1);
        $writer->addRow(Row::fromValues($titles));

        [$about, $examples, $values] = match ($type) {
            'contacts' => [
                'كل لون ومقاس في صف. صفوف المنتج الواحد لها نفس الاسم والماركة، وكل صف بكود مختلف.',
                [
                    ['sku' => 'CL-200', 'name' => 'عدسات شهرية', 'brand' => $brand, 'wear_period' => 'شهرية', 'price' => 120, 'sph' => -2, 'pack_size' => 6, 'categories' => $categories->first()],
                    ['sku' => 'CL-225', 'name' => 'عدسات شهرية', 'brand' => $brand, 'price' => 120, 'sph' => -2.25],
                    ['sku' => 'CT-100', 'name' => 'عدسات انحراف يومية', 'brand' => $brand, 'wear_period' => 'يومية', 'price' => 180, 'sph' => -1, 'cyl' => -0.75, 'axis' => 90, 'lens_design' => 'انحراف'],
                ],
                [
                    ['مدة الاستخدام', implode('، ', $this->labels(Product::WEAR_PERIODS))],
                    ['نوع التصحيح', implode('، ', $this->labels(Product::LENS_DESIGNS)).'. لو تركته فارغًا يُحدَّد من المقاسات.'],
                    ['المقاسات', 'SPH من -30 إلى 30، وCYL من -10 إلى 10، وADD من 0 إلى 4، بخطوات 0.25. وAXIS من 0 إلى 180، ولازم مع CYL.'],
                    ['اللون', 'اتركه فارغًا للعدسة الشفافة.'],
                ],
            ],
            'accessories' => [
                'كل حجم أو لون في صف. صفوف المنتج الواحد لها نفس الاسم والماركة، وكل صف بكود مختلف.',
                [
                    ['sku' => 'SOL-120', 'name' => 'محلول العدسات', 'brand' => $brand, 'price' => 25, 'color_name' => '120 مل', 'categories' => $categories->first()],
                    ['sku' => 'SOL-360', 'name' => 'محلول العدسات', 'brand' => $brand, 'price' => 55, 'color_name' => '360 مل'],
                    ['sku' => 'CASE-1', 'name' => 'علبة نظارة', 'brand' => $brand, 'price' => 15],
                ],
                [
                    ['الحجم أو اللون', 'اتركه فارغًا لو المنتج له شكل واحد فقط.'],
                    ['منتج من نوع آخر', 'أضف له فئة جديدة من صفحة «الفئات» بتصنيف «نوع المحاليل والملحقات»، ثم اكتبها في عمود الفئة.'],
                ],
            ],
            default => [
                'كل لون في صف. صفوف المنتج الواحد لها نفس الاسم والماركة، وكل لون بكود مختلف.',
                [
                    ['sku' => 'BN-101', 'name' => 'كلاسيك', 'brand' => $brand, 'color_name' => 'أسود', 'price' => 250, 'compare_at_price' => 300, 'categories' => $categories->take(2)->implode('، '),
                        'shape' => 'مستطيل', 'material' => 'أسيتات', 'lens_width' => 52, 'bridge_width' => 18, 'temple_length' => 145, 'description' => 'إطار خفيف للاستخدام اليومي'],
                    ['sku' => 'BN-102', 'name' => 'كلاسيك', 'brand' => $brand, 'color_name' => 'بني', 'price' => 250],
                ],
                [
                    ['الشكل', implode('، ', ProductForm::SHAPES)],
                    ['الخامة', implode('، ', ProductForm::MATERIALS)],
                    ['المقاسات', 'بالملم: عرض العدسة 30–70، الجسر 10–30، الذراع 100–170'],
                ],
            ],
        };

        $this->layout($writer->addNewSheetAndMakeItCurrent()->setName('شرح ومثال'), 5);
        foreach ([
            ['اكتب منتجاتك في الورقة الأولى «المنتجات». هذه الورقة للشرح فقط ولا تُستورد.'],
            [$about],
            ['الأعمدة التي عليها * إلزامية، والباقي اختياري. ما تكتبه عن المنتج في أول صف له يكفي لباقي صفوفه.'],
            [],
            $titles,
            ...array_map(fn (array $example): array => array_map(fn (string $column): mixed => $example[$column] ?? '', $columns), $examples),
            [],
            ['القيم المقبولة'],
            ['الفئة', $categories->implode('، ')],
            ...$values,
            ['الصور', "سمِّ كل صورة بكود الصنف، مثل {$examples[0]['sku']}.png، ثم ارفعها من زر «رفع صور المنتجات»."],
        ] as $row) {
            $writer->addRow(Row::fromValues($row));
        }
    }

    /** Right to left, wide columns, and the title row always in view. */
    private function layout(Sheet $sheet, int $titleRow): void
    {
        $sheet->setSheetView((new SheetView)->setRightToLeft(true)->setFreezeRow($titleRow + 1));
        $sheet->setColumnWidthForRange(20, 1, 16);
    }

    /**
     * The optional product fields that were filled in; problems are added to $errors.
     *
     * @param  Collection<string, Category>  $categories
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private function details(\Closure $cell, Collection $categories, array &$errors): array
    {
        $details = [];

        // A column the sheet does not have reads as empty, so frame and lens fields can share this.
        foreach (['shape' => ProductForm::SHAPES, 'material' => ProductForm::MATERIALS, 'wear_period' => Product::WEAR_PERIODS, 'lens_design' => Product::LENS_DESIGNS] as $column => $options) {
            $value = $this->text($cell($column));
            if ($value === '') {
                continue;
            }
            $match = collect($options)->search(fn (string $label, string $option): bool => in_array($this->key($value), [$this->key($label), $this->key(Str::before($label, ' (')), $this->key($option)], true));
            if ($match === false) {
                $errors[] = self::TITLES[$column][0]." «{$value}» غير معروف (المقبول: ".implode('، ', $this->labels($options)).')';
            } else {
                $details[$column] = $match;
            }
        }

        foreach (self::NUMBERS as $column => [$min, $max]) {
            if ($this->text($cell($column)) === '') {
                continue;
            }
            $value = $this->wholeNumber($cell($column));
            if ($value === null || $value < $min || $value > $max) {
                $errors[] = self::TITLES[$column][0]." يجب أن يكون عددًا صحيحًا بين {$min} و{$max}";
            } else {
                $details[$column] = $value;
            }
        }

        if ($this->text($cell('description')) !== '') {
            $details['description'] = $this->text($cell('description'));
        }

        $names = collect(preg_split('/[،,;؛]/u', $this->text($cell('categories'))) ?: [])->map(fn (string $name): string => trim($name))->filter();
        if ($names->isNotEmpty()) {
            $unknown = $names->reject(fn (string $name): bool => isset($categories[$this->key($name)]));
            if ($unknown->isNotEmpty()) {
                $errors[] = 'الفئة «'.$unknown->implode('، ').'» غير موجودة';
            } else {
                $details['categories'] = $names->map(fn (string $name): int => $categories[$this->key($name)]->id)->unique()->sort()->values()->all();
            }
        }

        return $details;
    }

    /**
     * The contact lens powers of one row; problems are added to $errors.
     *
     * @param  list<string>  $errors
     * @return array<string, float|int|null>
     */
    private function powers(\Closure $cell, array &$errors): array
    {
        $powers = ['sph' => null, 'cyl' => null, 'axis' => null, 'add_power' => null];

        foreach (self::POWERS as $column => [$min, $max]) {
            // Some programs write a typographic minus sign.
            $text = str_replace(['−', '–'], '-', $this->text($cell($column)));
            if ($text === '') {
                continue;
            }
            $value = $this->amount($text);
            if ($value === null || $value < $min || $value > $max || fmod($value * 4, 1.0) !== 0.0) {
                $errors[] = self::TITLES[$column][0]." يجب أن يكون بين {$min} و{$max} بخطوات 0.25";
            } else {
                $powers[$column] = $value;
            }
        }

        if ($this->text($cell('axis')) !== '') {
            $axis = $this->wholeNumber($cell('axis'));
            if ($axis === null || $axis < 0 || $axis > 180) {
                $errors[] = 'AXIS يجب أن يكون عددًا صحيحًا بين 0 و180';
            } else {
                $powers['axis'] = $axis;
            }
        } elseif ((float) $powers['cyl'] !== 0.0) {
            $errors[] = 'CYL يحتاج إلى AXIS';
        }

        return $powers;
    }

    /** What makes a color (and power) of a product unique; no power and a zero power are the same lens. */
    private function option(ProductVariant $variant): string
    {
        return implode('|', [$this->key($variant->color_name), (float) $variant->sph, (float) $variant->cyl, (int) $variant->axis, (float) $variant->add_power]);
    }

    /**
     * @param  array<string, string>  $options
     * @return list<string>
     */
    private function labels(array $options): array
    {
        return array_values(array_map(fn (string $label): string => Str::before($label, ' ('), $options));
    }

    /**
     * @param  array<string, array<string, mixed>>  $products
     * @param  array<string, string>  $newBrands
     * @param  array<string, string>  $unknownColors
     * @return list<string>
     */
    private function notes(array $products, array $newBrands, array $unknownColors): array
    {
        $new = collect($products)->whereNull('id')->count();
        $grown = collect($products)->whereNotNull('id')->count();

        return array_values(array_filter([
            $new > 0 ? "المنتجات الجديدة: {$new}. تُضاف مخفية عن العملاء حتى تفعّلها." : null,
            $grown > 0 ? "منتجات موجودة تُضاف لها ألوان: {$grown}. الألوان الجديدة مخفية حتى تفعّلها من صفحة المنتج." : null,
            $newBrands !== [] ? 'ماركات جديدة ستُضاف (تأكد من كتابتها): '.implode('، ', $newBrands) : null,
            $unknownColors !== [] ? 'ألوان بلا درجة معروفة، ستظهر رمادية حتى تحددها من صفحة المنتج: '.implode('، ', $unknownColors) : null,
        ]));
    }

    /**
     * @return array<string, string>
     */
    private function swatches(string $kind): array
    {
        $swatches = [];
        foreach (self::SWATCHES as $name => $hex) {
            $swatches[$this->key($name)] = $hex;
        }
        ProductVariant::query()->whereHas('product', fn ($product) => $product->where('kind', $kind))->where('color_hex', '!=', self::UNKNOWN_SWATCH)
            ->distinct()->get(['color_name', 'color_hex'])
            ->each(function (ProductVariant $variant) use (&$swatches): void {
                $swatches[$this->key($variant->color_name)] = $variant->color_hex;
            });

        return $swatches;
    }

    /**
     * @return Collection<int, Category>
     */
    private function categories(string $type): Collection
    {
        return Category::query()->whereIn('kind', self::SHEETS[$type]['category_kinds'])->orderBy('sort_order')->get();
    }

    private function productKey(string $brand, string $name): string
    {
        return $this->key($brand).'|'.$this->key($name);
    }

    /**
     * @param  class-string<Brand|Product>  $model
     */
    private function uniqueSlug(string $model, string $text): string
    {
        // Arabic letters are spelled out in Latin ones, which can triple the length.
        $base = rtrim(Str::limit(Str::slug($text), 200, ''), '-') ?: 'item';
        $slug = $base;
        for ($i = 2; $model::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
