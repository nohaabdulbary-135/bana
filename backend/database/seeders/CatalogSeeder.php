<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo catalog: the company brands, shopping categories and the first 10 frames.
 * Idempotent (upserts by slug/SKU), so it is safe to re-run on staging.
 */
class CatalogSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, tagline: string, sort: int}>
     */
    private const BRANDS = [
        'bana' => ['name' => 'bana', 'tagline' => 'الأساسية', 'sort' => 1],
        'lucile' => ['name' => 'Lucile', 'tagline' => 'نسائية', 'sort' => 2],
        'letchi' => ['name' => 'Letchi', 'tagline' => 'عصرية', 'sort' => 3],
        'blur' => ['name' => 'Blur', 'tagline' => 'جريئة', 'sort' => 4],
    ];

    /**
     * @var array<string, array{name: string, sort: int, kind?: string}>
     */
    private const CATEGORIES = [
        'men' => ['name' => 'رجالي', 'sort' => 1],
        'women' => ['name' => 'نسائي', 'sort' => 2],
        'kids' => ['name' => 'أطفال', 'sort' => 3],
        'optical' => ['name' => 'طبي', 'sort' => 4, 'kind' => 'type'],
        'sun' => ['name' => 'شمسي', 'sort' => 5, 'kind' => 'type'],
    ];

    /**
     * Prices are in the smallest currency unit (e.g. SAR × 100 = halalas). Image NN.png matches the product number.
     *
     * @var list<array{brand: string, slug: string, name: string, shape: string, material: string, size: array{int, int, int}, categories: list<string>, variants: list<array{sku: string, color: string, hex: string, price: int, compare_at?: int, image?: string}>}>
     */
    private const PRODUCTS = [
        ['brand' => 'bana', 'slug' => 'bana-classic-rectangle', 'name' => 'مستطيل كلاسيك', 'shape' => 'rectangle', 'material' => 'acetate', 'size' => [50, 20, 145], 'categories' => ['men', 'optical'],
            'variants' => [['sku' => 'BN-001-BLK', 'color' => 'أسود', 'hex' => '#1A1A1A', 'price' => 1850000, 'compare_at' => 2300000, 'image' => '01.png'], ['sku' => 'BN-001-HAV', 'color' => 'هافانا', 'hex' => '#6B4226', 'price' => 1850000]]],
        ['brand' => 'blur', 'slug' => 'blur-havana-round', 'name' => 'دائري هافانا', 'shape' => 'round', 'material' => 'acetate', 'size' => [47, 22, 145], 'categories' => ['men', 'women', 'optical'],
            'variants' => [['sku' => 'BL-002-HAV', 'color' => 'هافانا', 'hex' => '#7A4A24', 'price' => 2600000, 'compare_at' => 3200000, 'image' => '02.png']]],
        ['brand' => 'bana', 'slug' => 'bana-oval-metal', 'name' => 'بيضاوي معدني', 'shape' => 'oval', 'material' => 'metal', 'size' => [51, 19, 140], 'categories' => ['men', 'optical'],
            'variants' => [['sku' => 'BN-003-SLV', 'color' => 'فضي', 'hex' => '#B8BCC2', 'price' => 2100000, 'image' => '03.png'], ['sku' => 'BN-003-GLD', 'color' => 'ذهبي', 'hex' => '#C9A227', 'price' => 2100000]]],
        ['brand' => 'lucile', 'slug' => 'lucile-crystal-square', 'name' => 'مربع كريستال', 'shape' => 'square', 'material' => 'acetate', 'size' => [52, 18, 145], 'categories' => ['women', 'optical'],
            'variants' => [['sku' => 'LC-004-CHP', 'color' => 'شامبين', 'hex' => '#E6D3B3', 'price' => 2350000, 'image' => '04.png']]],
        ['brand' => 'bana', 'slug' => 'bana-browline', 'name' => 'براولاين', 'shape' => 'browline', 'material' => 'acetate & metal', 'size' => [51, 21, 145], 'categories' => ['men', 'optical'],
            'variants' => [['sku' => 'BN-005-BKS', 'color' => 'أسود وفضي', 'hex' => '#1A1A1A', 'price' => 2700000, 'image' => '05.png']]],
        ['brand' => 'lucile', 'slug' => 'lucile-golden-round', 'name' => 'دائري ذهبي', 'shape' => 'round', 'material' => 'metal', 'size' => [49, 21, 140], 'categories' => ['women', 'optical'],
            'variants' => [['sku' => 'LC-006-GLD', 'color' => 'ذهبي', 'hex' => '#C9A227', 'price' => 2400000, 'image' => '06.png'], ['sku' => 'LC-006-RSG', 'color' => 'وردي ذهبي', 'hex' => '#B76E79', 'price' => 2400000]]],
        ['brand' => 'lucile', 'slug' => 'lucile-cat-eye', 'name' => 'عين القطة', 'shape' => 'cat-eye', 'material' => 'acetate', 'size' => [52, 18, 140], 'categories' => ['women', 'optical'],
            'variants' => [['sku' => 'LC-007-HAV', 'color' => 'هافانا', 'hex' => '#6B4226', 'price' => 2950000, 'compare_at' => 3700000, 'image' => '07.png']]],
        ['brand' => 'letchi', 'slug' => 'letchi-clear-rectangle', 'name' => 'مستطيل شفاف', 'shape' => 'rectangle', 'material' => 'acetate', 'size' => [53, 19, 145], 'categories' => ['men', 'women', 'optical'],
            'variants' => [['sku' => 'LT-008-CLR', 'color' => 'شفاف', 'hex' => '#E9EEF2', 'price' => 1950000, 'image' => '08.png']]],
        ['brand' => 'letchi', 'slug' => 'letchi-navy-square', 'name' => 'مربع كحلي', 'shape' => 'square', 'material' => 'acetate', 'size' => [50, 21, 145], 'categories' => ['men', 'optical'],
            'variants' => [['sku' => 'LT-009-NVY', 'color' => 'كحلي', 'hex' => '#1F3A6B', 'price' => 2200000, 'image' => '09.png']]],
        ['brand' => 'blur', 'slug' => 'blur-metal-aviator', 'name' => 'أفياتور معدني', 'shape' => 'aviator', 'material' => 'metal', 'size' => [57, 15, 140], 'categories' => ['men', 'optical'],
            'variants' => [['sku' => 'BL-010-SLV', 'color' => 'فضي', 'hex' => '#B8BCC2', 'price' => 3100000, 'compare_at' => 3900000, 'image' => '10.png']]],
        // Kids and sunglasses so every shopping category has frames. They reuse the bundled photos.
        ['brand' => 'letchi', 'slug' => 'letchi-kids-round', 'name' => 'دائري للأطفال', 'shape' => 'round', 'material' => 'tr90', 'size' => [44, 16, 125], 'categories' => ['kids', 'optical'],
            'variants' => [['sku' => 'LT-011-BLU', 'color' => 'أزرق', 'hex' => '#3B7DD8', 'price' => 1200000, 'image' => '02.png'], ['sku' => 'LT-011-RED', 'color' => 'أحمر', 'hex' => '#D84A4A', 'price' => 1200000]]],
        ['brand' => 'bana', 'slug' => 'bana-kids-square', 'name' => 'مربع للأطفال', 'shape' => 'square', 'material' => 'tr90', 'size' => [45, 16, 125], 'categories' => ['kids', 'optical'],
            'variants' => [['sku' => 'BN-012-GRN', 'color' => 'أخضر', 'hex' => '#3E9B6B', 'price' => 1100000, 'image' => '09.png']]],
        ['brand' => 'blur', 'slug' => 'blur-kids-rectangle', 'name' => 'مستطيل للأطفال', 'shape' => 'rectangle', 'material' => 'tr90', 'size' => [46, 17, 130], 'categories' => ['kids', 'optical'],
            'variants' => [['sku' => 'BL-013-PNK', 'color' => 'وردي', 'hex' => '#E58FB0', 'price' => 1150000, 'image' => '08.png']]],
        ['brand' => 'blur', 'slug' => 'blur-sun-aviator', 'name' => 'أفياتور شمسي', 'shape' => 'aviator', 'material' => 'metal', 'size' => [58, 15, 140], 'categories' => ['men', 'sun'],
            'variants' => [['sku' => 'BL-014-GLD', 'color' => 'ذهبي', 'hex' => '#C9A227', 'price' => 2800000, 'compare_at' => 3400000, 'image' => '10.png'], ['sku' => 'BL-014-BLK', 'color' => 'أسود', 'hex' => '#1A1A1A', 'price' => 2800000]]],
        ['brand' => 'lucile', 'slug' => 'lucile-sun-cat-eye', 'name' => 'عين القطة شمسي', 'shape' => 'cat-eye', 'material' => 'acetate', 'size' => [54, 17, 140], 'categories' => ['women', 'sun'],
            'variants' => [['sku' => 'LC-015-HAV', 'color' => 'هافانا', 'hex' => '#6B4226', 'price' => 3000000, 'image' => '07.png']]],
        ['brand' => 'bana', 'slug' => 'bana-sun-round', 'name' => 'دائري شمسي', 'shape' => 'round', 'material' => 'metal', 'size' => [49, 21, 145], 'categories' => ['men', 'women', 'sun'],
            'variants' => [['sku' => 'BN-016-SLV', 'color' => 'فضي', 'hex' => '#B8BCC2', 'price' => 2500000, 'image' => '06.png']]],
        ['brand' => 'letchi', 'slug' => 'letchi-sun-square', 'name' => 'مربع شمسي', 'shape' => 'square', 'material' => 'acetate', 'size' => [55, 18, 145], 'categories' => ['men', 'sun'],
            'variants' => [['sku' => 'LT-017-NVY', 'color' => 'كحلي', 'hex' => '#1F3A6B', 'price' => 2600000, 'image' => '04.png']]],
    ];

    /** Products shown with the "new" badge. */
    private const NEW = ['lucile-crystal-square', 'lucile-golden-round', 'letchi-clear-rectangle', 'letchi-navy-square', 'blur-sun-aviator', 'letchi-kids-round'];

    /** Products shown with the "bestseller" badge. */
    private const BESTSELLERS = ['bana-classic-rectangle', 'bana-browline'];

    /**
     * Slugs of the demo frames, so `bana:wipe-demo` removes exactly what this seeder added.
     *
     * @return list<string>
     */
    public static function demoSlugs(): array
    {
        return array_column(self::PRODUCTS, 'slug');
    }

    /**
     * Seed the catalog.
     */
    public function run(): void
    {
        $brands = collect(self::BRANDS)->map(fn (array $brand, string $slug): Brand => Brand::updateOrCreate(
            ['slug' => $slug],
            ['name' => $brand['name'], 'tagline' => $brand['tagline'], 'sort_order' => $brand['sort']],
        ));

        $categories = collect(self::CATEGORIES)->map(fn (array $category, string $slug): Category => Category::updateOrCreate(
            ['slug' => $slug],
            ['name' => $category['name'], 'kind' => $category['kind'] ?? 'audience', 'icon' => $slug, 'sort_order' => $category['sort']],
        ));

        foreach (self::PRODUCTS as $data) {
            [$lens, $bridge, $temple] = $data['size'];

            $product = Product::updateOrCreate(['slug' => $data['slug']], [
                'brand_id' => $brands[$data['brand']]->id,
                'name' => $data['name'],
                'shape' => $data['shape'],
                'material' => $data['material'],
                'lens_width' => $lens,
                'bridge_width' => $bridge,
                'temple_length' => $temple,
                'is_new' => in_array($data['slug'], self::NEW, true),
                'is_bestseller' => in_array($data['slug'], self::BESTSELLERS, true),
            ]);

            $product->categories()->sync($categories->only($data['categories'])->pluck('id'));

            foreach ($data['variants'] as $sort => $variant) {
                $product->variants()->updateOrCreate(['sku' => $variant['sku']], [
                    'color_name' => $variant['color'],
                    'color_hex' => $variant['hex'],
                    'price' => $variant['price'],
                    'compare_at_price' => $variant['compare_at'] ?? null,
                    'image_path' => isset($variant['image']) ? $this->publishImage($variant['image']) : null,
                    'sort_order' => $sort,
                ]);
            }
        }
    }

    /**
     * Copy a bundled product image to the public disk and return its stored path.
     */
    private function publishImage(string $file): ?string
    {
        $source = database_path("seeders/catalog/products/{$file}");

        if (! is_file($source)) {
            return null;
        }

        $path = "products/{$file}";
        Storage::disk('public')->put($path, file_get_contents($source));

        return $path;
    }
}
