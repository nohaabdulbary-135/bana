<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Databases seeded before the move to simplified Modern Standard Arabic (#16, #27) still hold the old dialect
 * lens texts. Replaces a text only while it is exactly the old seeded one, so edits made in the panel stay.
 */
return new class extends Migration
{
    /** @var array<string, list<array{string, string, string, string}>> [slug, column, old, new] per table */
    private const TEXTS = [
        'lens_types' => [
            ['no-prescription', 'description', 'تشتي الإطار بس؟ يجيك بعدساته العادية من غير مقاس، وتقدر تركّب عدساتك بعدين.', 'تريد الإطار فقط؟ يصلك بعدساته العادية دون مقاس، ويمكنك تركيب عدسات طبية لاحقًا.'],
            ['single-vision', 'description', 'للبعيد أو للقريب، على مقاسك بالضبط. السعر على حسب قوة النظر.', 'للرؤية البعيدة أو القريبة، على مقاسك تمامًا. يختلف السعر حسب قوة النظر.'],
            ['progressive', 'description', 'عدسة وحدة تشوف بها البعيد والقريب والكمبيوتر، من غير ما تغيّر نظارتك.', 'عدسة واحدة ترى بها البعيد والقريب والكمبيوتر، دون أن تغيّر نظارتك.'],
            ['reading', 'description', 'للقراءة والجوال من قريب، مريحة للعين وخفيفة على الجيب.', 'للقراءة واستخدام الجوال عن قرب، مريحة للعين وبسعر مناسب.'],
            ['blue-light', 'description', 'قاعد طول اليوم قدّام الجوال والكمبيوتر؟ هذي تريّح عيونك من الضوء الأزرق.', 'تقضي يومك أمام الجوال والكمبيوتر؟ هذه العدسة تريح عينيك من الضوء الأزرق.'],
        ],
        'lens_addons' => [
            ['anti-reflective', 'description', 'تخفف لمعة الأضواء على العدسة، وتشوف أوضح خاصة بالليل.', 'تخفف انعكاس الأضواء على العدسة لرؤية أوضح، خاصة في الليل.'],
            ['blue-filter', 'description', 'لعيونك لو انت على الشاشات كثير.', 'مناسب لعينيك إذا كنت تستخدم الشاشات كثيرًا.'],
            ['scratch-resistant', 'description', 'تحمي العدسة من الخدوش اليومية وتعيش معك أطول.', 'تحمي العدسة من الخدوش اليومية وتدوم معك أطول.'],
            ['thickness-156', 'description', 'السماكة العادية، تمام للمقاسات الخفيفة.', 'السماكة العادية، مناسبة للمقاسات الخفيفة.'],
            ['thickness-161', 'description', 'أخف وأرفع، أحسن لو مقاسك متوسط.', 'أخف وأرفع، الأفضل للمقاسات المتوسطة.'],
            ['thickness-167', 'description', 'لو مقاسك عالي، هذي تخلي العدسة رفيعة وشكلها حالي.', 'إذا كان مقاسك عاليًا، تجعل العدسة رفيعة وبمظهر أجمل.'],
            ['photochromic', 'name', 'فوتوكروميك تتغمّق بالشمس', 'فوتوكروميك تتلوّن في الشمس'],
            ['photochromic', 'description', 'تتغمّق لحالها برّع في الشمس وترجع شفافة جوّا البيت.', 'تصبح داكنة تلقائيًا في الشمس وتعود شفافة داخل المنزل.'],
            ['sun-tint', 'description', 'تظليل ثابت يحمي عيونك من شمس الظهر.', 'تظليل ثابت يحمي عينيك من أشعة الشمس القوية.'],
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::TEXTS as $table => $rows) {
            foreach ($rows as [$slug, $column, $old, $new]) {
                DB::table($table)->where('slug', $slug)->where($column, $old)->update([$column => $new]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Not reversed: the old texts are not wanted back.
    }
};
