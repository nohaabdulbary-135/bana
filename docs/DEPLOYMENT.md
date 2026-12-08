# النشر (CI/CD)

> الحالة: **التصميم معتمد، والتنفيذ لم يبدأ.** ملفات الـ workflows و `deploy.php` تُضاف عند إنشاء `backend/`، والقيم الحقيقية تُضاف في GitHub Secrets (القسم 4).

## 1. البيئات

| البيئة | الفرع المُطلِق | الخلفية | الويب | الجوال |
|---|---|---|---|---|
| **staging** | push إلى `develop` | VPS (اختبار) | VPS (اختبار) | EAS Update، قناة `staging` |
| **production** | push إلى `main` | VPS (إنتاج) | VPS (إنتاج) | EAS Update، قناة `production` |

- النشر **تلقائي** في البيئتين. الحماية الوحيدة للإنتاج هي أن `main` لا يتغير إلا بـ PR مُراجَع (CONTRIBUTING.md).
- السيرفران يمكن أن يكونا نفس الـ VPS أو اثنين منفصلين. كل بيئة لها أسرارها الخاصة، فلا يتغير شيء في الـ workflows.
- الـ tags (`vX.Y.Z`) للتوثيق فقط، ولا تُطلق نشرًا.

## 2. خط سير العمل

```
PR ──► CI (اختبارات + فحوصات) ──► مراجعة ──► دمج
                                              │
              develop ◄───────────────────────┤
                 │                            │
                 ▼                            ▼
          نشر staging                     main (بعد PR من develop)
    ┌────────────┼────────────┐                │
 backend      web         mobile               ▼
 (Deployer)  (rsync)    (eas update)      نشر production (نفس الخطوات)
```

**قواعد الـ pipeline:**
- النشر لا يبدأ إلا بعد نجاح الاختبارات في نفس التشغيل.
- `concurrency` لكل بيئة: لا يعمل نشران على نفس البيئة في نفس الوقت.
- كل جزء ينشر فقط إذا تغيّرت ملفاته (`backend/**` أو `mobile/**`).

## 3. التفاصيل حسب الجزء

### الخلفية (Laravel) — Deployer، بدون توقف

```
/var/www/bana/
├── releases/<N>/      كل نشر في مجلد جديد
├── shared/.env        إعدادات البيئة (تبقى على السيرفر)
├── shared/storage/
└── current → releases/<N>
```

1. رفع الكود إلى مجلد إصدار جديد.
2. `composer install --no-dev`، ثم كاش الإعدادات والمسارات.
3. `php artisan migrate --force`.
4. تبديل `current` للإصدار الجديد (لحظي).
5. إعادة تشغيل الـ queue workers و Reverb (`php artisan queue:restart` و `reverb:restart`).
6. يُحتفظ بآخر 5 إصدارات.

**الرجوع:** `dep rollback <env>` يعيد `current` للإصدار السابق.

**قاعدة إلزامية للـ migrations:** لأن النشر بدون توقف، الكود القديم يعمل لحظات مع القاعدة الجديدة. كل migration يجب أن تكون **متوافقة للخلف**: إضافة عمود أو جدول مسموحة. أما حذف عمود أو إعادة تسميته فيكون على نشرين: الأول يتوقف عن استخدامه، والثاني يحذفه.

### الويب (Expo)

- `npx expo export --platform web` يبني ملفات ثابتة، ثم `rsync` لمجلد الويب على السيرفر، ويخدمها Nginx.
- عنوان الـ API يُمرَّر وقت البناء عبر `EXPO_PUBLIC_API_URL` حسب البيئة.

### الجوال (EAS)

- **تحديثات JavaScript:** `eas update --channel <env>` تلقائيًا مع كل نشر، وتصل للمستخدمين بدون مرور على المتاجر.
- **إصدار متجر** (عند تغيير native أو مكتبة جديدة لها كود native): يدويًا عبر `eas build --profile production`، ثم `eas submit`.
- `runtimeVersion` يمنع وصول تحديث لنسخة تطبيق غير متوافقة معه. تُراجع سياسته في وثائق SDK 58 عند التنفيذ.
- ملفات البناء: `development` و `staging` (للفريق، ويتصل بـ API الاختبار) و `production`.

## 4. الأسرار والقيم (تُضاف لاحقًا)

**GitHub → Settings → Environments.** أنشئ بيئتين `staging` و `production`، وأضف في كل واحدة:

| الاسم | الوصف | مثال |
|---|---|---|
| `SSH_HOST` | عنوان السيرفر | `203.0.113.10` |
| `SSH_PORT` | منفذ SSH | `22` |
| `SSH_USER` | مستخدم النشر (ليس root) | `deploy` |
| `SSH_PRIVATE_KEY` | مفتاح SSH خاص بالنشر فقط | — |
| `SSH_KNOWN_HOSTS` | بصمة السيرفر (`ssh-keyscan`) | — |
| `DEPLOY_PATH` | مجلد الخلفية | `/var/www/bana` |
| `WEB_DEPLOY_PATH` | مجلد ملفات الويب | `/var/www/bana-web` |
| `API_URL` | عنوان الـ API العام | `https://api.example.com` |

**على مستوى المستودع (Repository secrets):**

| الاسم | الوصف |
|---|---|
| `EXPO_TOKEN` | توكن حساب Expo لتشغيل EAS من CI |

**أسرار التطبيق لا توضع في GitHub:** قاعدة البيانات، توكن واتساب، مفاتيح S3، `APP_KEY`. كلها في `shared/.env` على كل سيرفر، ويديرها شخص مخوّل مباشرة على السيرفر.

## 5. تجهيز كل سيرفر (مرة واحدة)

- [ ] PHP 8.3+ مع الإضافات التي يطلبها Laravel، و Composer
- [ ] MySQL، وقاعدة بيانات ومستخدم خاص بكل بيئة
- [ ] Nginx: موقع للـ API، وموقع لملفات الويب
- [ ] شهادة SSL (Let's Encrypt)
- [ ] Supervisor: الـ queue workers و Reverb
- [ ] Cron: `php artisan schedule:run` كل دقيقة
- [ ] مستخدم `deploy` بمفتاح SSH، وصلاحيات على مجلدات النشر فقط
- [ ] إنشاء `shared/.env` يدويًا
- [ ] النسخ الاحتياطي اليومي (SRS §10)

## 6. خطة التنفيذ

| الخطوة | متى |
|---|---|
| `deploy.php` (Deployer) + workflow نشر الخلفية | مع إنشاء `backend/` |
| CI للخلفية (اختبارات + Pint) | مع إنشاء `backend/` |
| `eas.json` + workflow الويب و EAS Update | مع إعداد أساس تطبيق العميل |
| تجهيز السيرفرات + إضافة الأسرار | قبل أول نشر — مسؤولية الفريق |
