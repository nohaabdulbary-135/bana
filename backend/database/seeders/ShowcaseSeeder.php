<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Brand;
use App\Models\Category;
use App\Models\LensAddon;
use App\Models\LensAddonTypePrice;
use App\Models\LensType;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A couple of everything the dashboard can add for the newer features, so the client can try them on staging:
 * branches, frames (one sold out), contact lenses, accessories, lens origins, doctors and technicians, an offer.
 * Idempotent. Everything here is removed by `bana:wipe-demo`. Needs CatalogSeeder's brands and categories.
 */
class ShowcaseSeeder extends Seeder
{
    public const BRANCHES = ['فرع مكة' => 'مكة المكرمة', 'فرع المدينة' => 'المدينة المنورة'];

    public const PRODUCT_SLUGS = ['demo-frame-gold', 'demo-frame-sun', 'demo-lens-monthly', 'demo-lens-toric', 'demo-lens-cosmetic', 'demo-solution', 'demo-lens-case'];

    public const ADDON_SLUGS = ['demo-german', 'demo-korean'];

    public const BANNER_TITLE = 'خصومات على إطارات مختارة';

    /** Staff the customer can pick in chat; nobody can sign in with them (random password). */
    public const STAFF = [
        'demo-doctor-1@bana.test' => ['name' => 'د. سارة أحمد', 'role' => 'doctor', 'branch' => 'فرع مكة'],
        'demo-doctor-2@bana.test' => ['name' => 'د. محمد علي', 'role' => 'doctor', 'branch' => 'فرع المدينة'],
        'demo-tech-1@bana.test' => ['name' => 'الفني خالد', 'role' => 'optics_technician', 'branch' => 'فرع مكة'],
        'demo-tech-2@bana.test' => ['name' => 'الفنية ريم', 'role' => 'optics_technician', 'branch' => 'فرع المدينة'],
    ];

    public function run(): void
    {
        $branches = collect(self::BRANCHES)->map(fn (string $city, string $name): Branch => Branch::firstOrCreate(
            ['name' => $name],
            ['city' => $city, 'address' => 'عنوان تجريبي', 'working_hours' => '9 ص - 10 م', 'sort_order' => 10],
        ));

        $soldOut = $this->products();
        $this->stock($soldOut);
        $this->lensOrigins();

        foreach (self::STAFF as $email => $staff) {
            $role = Role::where('key', $staff['role'])->value('id');
            if ($role === null) {
                continue;
            }
            User::firstOrCreate(['email' => $email], [
                'name' => $staff['name'], 'password' => Str::random(48), 'role_id' => $role,
                'branch_id' => $branches[$staff['branch']]->id, 'is_active' => true,
            ]);
        }

        Banner::firstOrCreate(['title' => self::BANNER_TITLE], [
            'eyebrow' => 'عرض تجريبي', 'button_label' => 'تصفّح العروض', 'target_type' => 'sale', 'is_active' => true,
        ]);
    }

    /**
     * @return list<string> SKUs that stay without stock, to show the «sold out» note.
     */
    private function products(): array
    {
        $brands = Brand::pluck('id', 'slug');
        $brand = fn (string $slug): int => $brands[$slug] ?? $brands->first() ?? Brand::create(['slug' => 'bana', 'name' => 'bana'])->id;
        $frame = fn (string $sku, string $color, string $hex, int $price, string $image, ?int $compareAt = null): array => [
            'sku' => $sku, 'color_name' => $color, 'color_hex' => $hex, 'price' => $price, 'compare_at_price' => $compareAt,
            'image_path' => $this->image($image),
        ];

        $this->product('demo-frame-gold', ['brand_id' => $brand('bana'), 'name' => 'دائري ذهبي جديد', 'shape' => 'round', 'material' => 'metal',
            'lens_width' => 49, 'bridge_width' => 21, 'temple_length' => 140, 'is_new' => true], ['men', 'optical'], [
                $frame('DEMO-F1-GLD', 'ذهبي', '#C9A227', 24000, '06.png', 30000),
                $frame('DEMO-F1-BLK', 'أسود', '#1A1A1A', 24000, '03.png'),
            ]);
        $this->product('demo-frame-sun', ['brand_id' => $brand('lucile'), 'name' => 'عين القطة الصيفي', 'shape' => 'cat-eye', 'material' => 'acetate',
            'lens_width' => 54, 'bridge_width' => 17, 'temple_length' => 140, 'is_new' => true], ['women', 'sun'], [
                $frame('DEMO-F2-HAV', 'هافانا', '#6B4226', 29000, '07.png'),
            ]);

        $monthly = [];
        foreach ([-1.0, -1.5, -2.0, -2.5, -3.0] as $sph) {
            $monthly[] = ['sku' => 'DEMO-CL-CLR'.abs($sph * 100), 'color_name' => 'شفافة', 'color_hex' => '#FFFFFF', 'sph' => $sph, 'price' => 12000];
        }
        foreach ([0.0, -1.0, -2.0] as $sph) {
            $monthly[] = ['sku' => 'DEMO-CL-HNY'.abs($sph * 100), 'color_name' => 'عسلية', 'color_hex' => '#B5793B', 'sph' => $sph, 'price' => 14000];
        }
        $monthly[] = ['sku' => 'DEMO-CL-GRY0', 'color_name' => 'رمادية', 'color_hex' => '#8A8F98', 'sph' => 0, 'price' => 14000];
        $this->product('demo-lens-monthly', ['kind' => 'contact', 'brand_id' => $brand('bana'), 'name' => 'عدسات شهرية',
            'wear_period' => 'monthly', 'lens_design' => 'sphere', 'pack_size' => 6], ['lens-medical-clear', 'lens-medical-color'], $monthly);

        $cosmetic = [];
        foreach ([['HZL', 'بندقية', '#8E6B3A'], ['GRN', 'خضراء', '#4F7A5A'], ['BLU', 'زرقاء', '#4A78B5']] as [$code, $color, $hex]) {
            $cosmetic[] = ['sku' => 'DEMO-COS-'.$code, 'color_name' => $color, 'color_hex' => $hex, 'price' => 9000, 'compare_at_price' => 12000];
        }
        $this->product('demo-lens-cosmetic', ['kind' => 'contact', 'brand_id' => $brand('bana'), 'name' => 'عدسات ملونة تجميلية',
            'wear_period' => 'monthly', 'lens_design' => 'sphere', 'pack_size' => 2], ['lens-cosmetic'], $cosmetic);

        $toric = [];
        foreach ([-1.0, -2.0] as $sph) {
            foreach ([-0.75, -1.25] as $cyl) {
                foreach ([90, 180] as $axis) {
                    $toric[] = ['sku' => 'DEMO-TR-'.abs($sph * 100).'-'.abs($cyl * 100).'-'.$axis, 'color_name' => 'شفافة', 'color_hex' => '#FFFFFF',
                        'sph' => $sph, 'cyl' => $cyl, 'axis' => $axis, 'price' => 18000];
                }
            }
        }
        $this->product('demo-lens-toric', ['kind' => 'contact', 'brand_id' => $brand('bana'), 'name' => 'عدسات يومية للانحراف',
            'wear_period' => 'daily', 'lens_design' => 'toric', 'pack_size' => 30], ['lens-medical-clear'], $toric);

        $this->product('demo-solution', ['kind' => 'accessory', 'brand_id' => $brand('bana'), 'name' => 'محلول العدسات'], ['solutions'], [
            ['sku' => 'DEMO-SOL-120', 'color_name' => '120 مل', 'price' => 2500],
            ['sku' => 'DEMO-SOL-360', 'color_name' => '360 مل', 'price' => 5500],
        ]);
        $this->product('demo-lens-case', ['kind' => 'accessory', 'brand_id' => $brand('bana'), 'name' => 'علبة حفظ العدسات'], ['lens-cases'], [
            ['sku' => 'DEMO-CASE-BLU', 'color_name' => 'أزرق', 'price' => 1000],
            ['sku' => 'DEMO-CASE-PNK', 'color_name' => 'وردي', 'price' => 1000],
        ]);

        // Something on sale in every section, so the discount filter has results to show.
        ProductVariant::whereIn('sku', ['DEMO-CL-HNY0', 'DEMO-CL-HNY100', 'DEMO-CL-HNY200', 'DEMO-SOL-360'])
            ->whereNull('compare_at_price')
            ->get()
            ->each(fn (ProductVariant $variant) => $variant->update(['compare_at_price' => intdiv($variant->price * 5, 4)]));

        // One frame entirely, one color of another and one lens power.
        return ['DEMO-F2-HAV', 'DEMO-F1-BLK', 'DEMO-CL-CLR300'];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $categories
     * @param  list<array<string, mixed>>  $variants
     */
    private function product(string $slug, array $attributes, array $categories, array $variants): void
    {
        $product = Product::firstOrCreate(['slug' => $slug], $attributes);
        $product->categories()->syncWithoutDetaching(Category::whereIn('slug', $categories)->pluck('id'));

        foreach ($variants as $sort => $variant) {
            $product->variants()->firstOrCreate(['sku' => $variant['sku']], [...$variant, 'sort_order' => $sort]);
        }
    }

    /**
     * Every color gets stock in every branch (the new branches can then serve pickup of the older frames too).
     * Existing quantities are never changed.
     *
     * @param  list<string>  $soldOut
     */
    private function stock(array $soldOut): void
    {
        $branches = Branch::active()->pluck('id');

        foreach (ProductVariant::all() as $variant) {
            foreach ($branches as $branch) {
                BranchStock::firstOrCreate(
                    ['product_variant_id' => $variant->id, 'branch_id' => $branch],
                    ['quantity' => in_array($variant->sku, $soldOut, true) ? 0 : 10],
                );
            }
        }
    }

    private function lensOrigins(): void
    {
        $types = LensType::where('requires_prescription', true)->orderBy('sort_order')->pluck('id');

        foreach ([['demo-german', 'ألماني', 25000], ['demo-korean', 'كوري', 12000]] as $sort => [$slug, $name, $price]) {
            $addon = LensAddon::firstOrCreate(['slug' => $slug], ['name' => $name, 'group' => 'origin', 'price' => $price, 'sort_order' => $sort]);
            // A dearer price on the second prescription type, to show that the origin price follows the lens type.
            if (isset($types[1])) {
                LensAddonTypePrice::firstOrCreate(['lens_addon_id' => $addon->id, 'lens_type_id' => $types[1]], ['price' => $price * 2]);
            }
        }
    }

    private function image(string $file): ?string
    {
        $path = "products/{$file}";
        $source = database_path("seeders/catalog/{$path}");

        if (! is_file($source)) {
            return null;
        }
        Storage::disk('public')->put($path, file_get_contents($source));

        return $path;
    }
}
