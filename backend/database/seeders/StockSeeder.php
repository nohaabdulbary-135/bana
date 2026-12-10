<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

/**
 * Demo stock: three branches and a non-zero quantity for every color in every branch, so the app and the
 * admin panel show realistic numbers. Idempotent (upserts), safe to re-run. Replace with the company's own data.
 */
class StockSeeder extends Seeder
{
    /**
     * @var list<array{name: string, city: string, phone: string}>
     */
    private const BRANCHES = [
        ['name' => 'الفرع الرئيسي', 'city' => 'الرياض', 'phone' => '0110000001'],
        ['name' => 'فرع جدة', 'city' => 'جدة', 'phone' => '0120000002'],
        ['name' => 'فرع الدمام', 'city' => 'الدمام', 'phone' => '0130000003'],
    ];

    /**
     * Names of the demo branches, so `bana:wipe-demo` removes exactly what this seeder added.
     *
     * @return list<string>
     */
    public static function demoBranchNames(): array
    {
        return array_column(self::BRANCHES, 'name');
    }

    public function run(): void
    {
        $branches = collect(self::BRANCHES)->map(fn (array $branch, int $index): Branch => Branch::updateOrCreate(
            ['name' => $branch['name']],
            ['city' => $branch['city'], 'phone' => $branch['phone'], 'working_hours' => '9 ص - 10 م', 'sort_order' => $index + 1],
        ));

        foreach (ProductVariant::all() as $variant) {
            foreach ($branches as $branch) {
                BranchStock::updateOrCreate(
                    ['product_variant_id' => $variant->id, 'branch_id' => $branch->id],
                    // Stable pseudo-random quantity from 4 to 20, never zero.
                    ['quantity' => 4 + crc32($variant->sku.$branch->id) % 17],
                );
            }
        }
    }
}
