<?php

namespace App\Console\Commands;

use App\Models\Banner;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\LensAddon;
use App\Models\Message;
use App\Models\Order;
use App\Models\OtpCode;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\LightImages;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;

use function Laravel\Prompts\text;

/**
 * Clears the demo data before the company starts using the app (STATUS 2026-12-10 (5), (6)):
 * - test activity: every order, customer (with addresses, prescriptions, chats, favorites), sign-in code,
 *   and bell notification;
 * - the demo catalog: the frames added by CatalogSeeder and the branches added by StockSeeder, with their stock.
 * Keeps everything the company set up: staff accounts, roles, brands, categories, lenses, payment methods,
 * currencies, offers, policy pages, settings and the audit log. Frames or branches added from the panel stay.
 */
#[Signature('bana:wipe-demo {--force : Skip the confirmation (for scripts)} {--allow-production : Run on production}')]
#[Description('Delete demo frames, demo branches and all test orders and customers before launch')]
class WipeDemo extends Command
{
    public function handle(): int
    {
        if (app()->isProduction() && ! $this->option('allow-production')) {
            $this->error('هذه بيئة الإنتاج. إن كنت متأكدًا أنه لا يوجد فيها عملاء حقيقيون أضف --allow-production.');

            return self::FAILURE;
        }

        $products = Product::query()->whereIn('slug', [...CatalogSeeder::demoSlugs(), ...ShowcaseSeeder::PRODUCT_SLUGS]);
        $branches = Branch::query()->whereIn('name', [...StockSeeder::demoBranchNames(), ...array_keys(ShowcaseSeeder::BRANCHES)]);
        $addons = LensAddon::query()->whereIn('slug', ShowcaseSeeder::ADDON_SLUGS);
        $staff = User::query()->whereIn('email', array_keys(ShowcaseSeeder::STAFF));
        $banners = Banner::query()->where('title', ShowcaseSeeder::BANNER_TITLE);

        $this->table(['سيُحذف', 'العدد'], [
            ['الطلبات', Order::count()],
            ['العملاء (مع عناوينهم ووصفاتهم ومحادثاتهم ومفضلتهم)', Customer::count()],
            ['المنتجات التجريبية', (clone $products)->count()],
            ['الفروع التجريبية', (clone $branches)->count()],
            ['خيارات صناعة العدسة التجريبية', (clone $addons)->count()],
            ['الأطباء والفنيون التجريبيون', (clone $staff)->count()],
            ['العروض التجريبية', (clone $banners)->count()],
        ]);
        $this->line('يبقى: حسابات الموظفين والأدوار والماركات والفئات والعدسات وطرق الدفع والعملات والعروض والصفحات والإعدادات وسجل التدقيق، وأي منتج أو فرع أضيف من اللوحة.');

        if (! $this->option('force') && text('اكتب «حذف» للتأكيد (لا يمكن التراجع)') !== 'حذف') {
            $this->warn('أُلغيت العملية، لم يُحذف شيء.');

            return self::FAILURE;
        }

        $files = [
            ...Prescription::query()->whereNotNull('image_path')->pluck('image_path'),
            ...Message::query()->whereNotNull('image_path')->pluck('image_path'),
        ];
        $demoImages = ProductVariant::query()->whereIn('product_id', (clone $products)->select('id'))->whereNotNull('image_path')->pluck('image_path')->unique();

        DB::transaction(function () use ($products, $branches, $addons, $staff, $banners): void {
            // Order lines and stock holds cascade with their order.
            Order::query()->delete();

            $customer = (new Customer)->getMorphClass();
            DB::table('notifications')->where('notifiable_type', $customer)->delete();
            PersonalAccessToken::query()->where('tokenable_type', $customer)->delete();
            // Addresses, prescriptions, conversations, favorites and push tokens cascade with the customer.
            Customer::query()->delete();
            OtpCode::query()->delete();

            // Staff bell alerts point at the orders, chats and prescriptions just removed.
            DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->delete();

            $addons->delete();
            $banners->delete();
            // Before their branches.
            $staff->delete();

            // Variants, their stock and category links cascade with the product.
            $products->delete();
            $branches->each(function (Branch $branch): void {
                $branch->stocks()->delete();
                $branch->delete();
            });
        });

        // Files go after the rows are gone, and a demo photo stays if a remaining color still uses it.
        Storage::disk('local')->delete($files);
        $stillUsed = ProductVariant::query()->whereIn('image_path', $demoImages)->pluck('image_path')->all();
        LightImages::delete($demoImages->diff($stillUsed));

        $this->info('تم حذف البيانات التجريبية.');

        return self::SUCCESS;
    }
}
