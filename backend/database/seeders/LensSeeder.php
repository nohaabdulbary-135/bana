<?php

namespace Database\Seeders;

use App\Models\LensAddon;
use App\Models\LensType;
use Illuminate\Database\Seeder;

/**
 * Demo lens settings: lens types with power-based price bands, and addons.
 * Idempotent (upserts by slug, price bands are replaced), so it is safe to re-run on staging.
 * Prices are in the smallest currency unit (e.g. SAR × 100 = halalas).
 */
class LensSeeder extends Seeder
{
    /**
     * Price bands: [sph_min, sph_max, cyl_min, cyl_max, price]; null bounds are open.
     *
     * @var array<string, array{name: string, description: string, rx: bool, icon: string, prices: list<array{?float, ?float, ?float, ?float, int}>}>
     */
    private const TYPES = [
        'no-prescription' => [
            'name' => 'بدون مقاس',
            'description' => 'تريد الإطار فقط؟ يصلك بعدساته العادية دون مقاس، ويمكنك تركيب عدسات طبية لاحقًا.',
            'rx' => false,
            'icon' => 'none',
            'prices' => [[null, null, null, null, 0]],
        ],
        'single-vision' => [
            'name' => 'نظر أحادي البؤرة',
            'description' => 'للرؤية البعيدة أو القريبة، على مقاسك تمامًا. يختلف السعر حسب قوة النظر.',
            'rx' => true,
            'icon' => 'single',
            'prices' => [
                [0, 2, 0, 2, 800000],
                [2.25, 4, 0, 2, 1200000],
                [4.25, 6, 0, 2, 1800000],
                [0, 6, 2.25, 4, 1800000],
            ],
        ],
        'progressive' => [
            'name' => 'متعدد البؤر (بروجرسف)',
            'description' => 'عدسة واحدة ترى بها البعيد والقريب والكمبيوتر، دون أن تغيّر نظارتك.',
            'rx' => true,
            'icon' => 'progressive',
            'prices' => [
                [0, 3, 0, 2, 3500000],
                [3.25, 6, 0, 4, 4500000],
                [0, 3, 2.25, 4, 4500000],
            ],
        ],
        'reading' => [
            'name' => 'نظارة قراءة',
            'description' => 'للقراءة واستخدام الجوال عن قرب، مريحة للعين وبسعر مناسب.',
            'rx' => true,
            'icon' => 'reading',
            'prices' => [
                [0, 3, 0, 1, 500000],
                [3.25, 4, 0, 2, 700000],
            ],
        ],
        'blue-light' => [
            'name' => 'حماية من الشاشات بدون مقاس',
            'description' => 'تقضي يومك أمام الجوال والكمبيوتر؟ هذه العدسة تريح عينيك من الضوء الأزرق.',
            'rx' => false,
            'icon' => 'blue',
            'prices' => [[null, null, null, null, 600000]],
        ],
    ];

    /**
     * @var array<string, array{name: string, description: string, group: string, price: int}>
     */
    private const ADDONS = [
        'anti-reflective' => ['name' => 'طبقة مضادة للانعكاس', 'group' => 'coating', 'price' => 400000,
            'description' => 'تخفف انعكاس الأضواء على العدسة لرؤية أوضح، خاصة في الليل.'],
        'blue-filter' => ['name' => 'فلتر الضوء الأزرق', 'group' => 'coating', 'price' => 500000,
            'description' => 'مناسب لعينيك إذا كنت تستخدم الشاشات كثيرًا.'],
        'scratch-resistant' => ['name' => 'مقاومة للخدش', 'group' => 'coating', 'price' => 200000,
            'description' => 'تحمي العدسة من الخدوش اليومية وتدوم معك أطول.'],
        'thickness-156' => ['name' => 'عادية 1.56', 'group' => 'thickness', 'price' => 0,
            'description' => 'السماكة العادية، مناسبة للمقاسات الخفيفة.'],
        'thickness-161' => ['name' => 'رفيعة 1.61', 'group' => 'thickness', 'price' => 600000,
            'description' => 'أخف وأرفع، الأفضل للمقاسات المتوسطة.'],
        'thickness-167' => ['name' => 'رفيعة جدًا 1.67', 'group' => 'thickness', 'price' => 1200000,
            'description' => 'إذا كان مقاسك عاليًا، تجعل العدسة رفيعة وبمظهر أجمل.'],
        'tint-none' => ['name' => 'بدون', 'group' => 'tint', 'price' => 0,
            'description' => 'عدسة شفافة عادية.'],
        'photochromic' => ['name' => 'فوتوكروميك تتلوّن في الشمس', 'group' => 'tint', 'price' => 1500000,
            'description' => 'تصبح داكنة تلقائيًا في الشمس وتعود شفافة داخل المنزل.'],
        'sun-tint' => ['name' => 'تظليل شمسي', 'group' => 'tint', 'price' => 800000,
            'description' => 'تظليل ثابت يحمي عينيك من أشعة الشمس القوية.'],
    ];

    /**
     * Seed the lens settings.
     */
    public function run(): void
    {
        $sort = 0;

        foreach (self::TYPES as $slug => $data) {
            $type = LensType::updateOrCreate(['slug' => $slug], [
                'name' => $data['name'],
                'description' => $data['description'],
                'requires_prescription' => $data['rx'],
                'icon' => $data['icon'],
                'sort_order' => ++$sort,
            ]);

            $type->prices()->delete();
            $type->prices()->createMany(array_map(fn (array $band): array => [
                'sph_min' => $band[0],
                'sph_max' => $band[1],
                'cyl_min' => $band[2],
                'cyl_max' => $band[3],
                'price' => $band[4],
            ], $data['prices']));
        }

        $sort = 0;

        foreach (self::ADDONS as $slug => $data) {
            LensAddon::updateOrCreate(['slug' => $slug], [...$data, 'sort_order' => ++$sort]);
        }
    }
}
