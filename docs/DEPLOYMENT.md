# النشر (CI/CD)

> الحالة: **السيرفر والأسرار والـ workflows جاهزة، والنشر مطفأ.** يُفعّل بمتغير المستودع `DEPLOY_ENABLED` بعد إعادة هيكلة `client/` وإنشاء `backend/`، حتى يكون أول نشر حقيقيًا:
> `gh variable set DEPLOY_ENABLED -R nohaabdulbary-135/bana --body true` (وللإيقاف: `--body false`).

## 1. البيئات

| البيئة | الفرع المُطلِق | الخلفية | الويب | الجوال |
|---|---|---|---|---|
| **staging** | push إلى `develop` | VPS (اختبار) | VPS (اختبار) | EAS Update، قناة `staging` |
| **production** | push إلى `main` | VPS (إنتاج) | VPS (إنتاج) | EAS Update، قناة `production` |

- النشر **تلقائي** في البيئتين. الحماية الوحيدة للإنتاج هي أن `main` لا يتغير إلا بـ PR مُراجَع (CONTRIBUTING.md).
- **البيئتان على نفس الـ VPS** (سيرفر مشترك عليه مواقع أخرى)، ومعزولتان: مستخدم النظام `bana`، ومجلدان `/var/www/bana-staging` و `/var/www/bana-production`، وقاعدتا بيانات ونطاقان منفصلان، و PHP-FPM pool خاص. لا يُعدَّل أي إعداد عام يخص المواقع الأخرى.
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
 (ssh →      (rsync)    (eas update)      نشر production (نفس الخطوات)
 bana-deploy)
```

**قواعد الـ pipeline:**
- النشر لا يبدأ إلا بعد نجاح الاختبارات في نفس التشغيل.
- `concurrency` لكل بيئة: لا يعمل نشران على نفس البيئة في نفس الوقت.
- كل جزء ينشر فقط إذا تغيّرت ملفاته (`backend/**` أو `client/**`).

## 3. التفاصيل حسب الجزء

### الخلفية (Laravel) — `bana-deploy`، بدون توقف

سكربت واحد للنشر [`scripts/server-deploy.sh`](../scripts/server-deploy.sh) يعمل على السيرفر باسم `bana-deploy`. الـ workflow [`backend.yml`](../.github/workflows/backend.yml) يرفعه للسيرفر ويشغّله عبر SSH، والسكربت يسحب الكود من GitHub وينشره. (استُبدلت أداة Deployer به حتى تكون طريقة النشر واحدة: تلقائية أو يدوية.)

```
/var/www/bana-<env>/api/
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

**النشر اليدوي والرجوع** (من السيرفر مباشرة، إذا تعطّل الـ CI):

```bash
# تثبيت (مرة واحدة، على السيرفر)
sudo -iu bana bash -c 'curl -fsSL https://raw.githubusercontent.com/nohaabdulbary-135/bana/develop/scripts/server-deploy.sh -o ~/bin/bana-deploy && chmod +x ~/bin/bana-deploy'
# استخدام
sudo -iu bana bana-deploy staging              # ينشر آخر develop
sudo -iu bana bana-deploy production           # ينشر آخر main
sudo -iu bana bana-deploy staging --rollback   # يرجع للإصدار السابق
```

**قاعدة إلزامية للـ migrations:** لأن النشر بدون توقف، الكود القديم يعمل لحظات مع القاعدة الجديدة. كل migration يجب أن تكون **متوافقة للخلف**: إضافة عمود أو جدول مسموحة. أما حذف عمود أو إعادة تسميته فيكون على نشرين: الأول يتوقف عن استخدامه، والثاني يحذفه.

### الويب (Expo)

- `npx expo export --platform web` يبني ملفات ثابتة، ثم `rsync` لمجلد الويب على السيرفر، ويخدمها Nginx.
- عنوان الـ API يُمرَّر وقت البناء عبر `EXPO_PUBLIC_API_URL` حسب البيئة.

### الجوال (EAS)

- **تحديثات JavaScript:** `eas update --channel <env>` تلقائيًا مع كل نشر، وتصل للمستخدمين بدون مرور على المتاجر.
- **إصدار متجر** (عند تغيير native أو مكتبة جديدة لها كود native): يدويًا عبر `eas build --profile production`، ثم `eas submit`.
- `runtimeVersion` يمنع وصول تحديث لنسخة تطبيق غير متوافقة معه. تُراجع سياسته في وثائق SDK 58 عند التنفيذ.
- ملفات البناء: `development` و `staging` (للفريق، ويتصل بـ API الاختبار) و `production`.

## 4. الأسرار والقيم

**GitHub → Settings → Secrets and variables → Actions → Repository secrets.** لا نستخدم GitHub Environments: البيئتان على نفس السيرفر، فبيانات SSH واحدة، والقيم غير السرية (المسارات وعنوان الـ API) تُكتب في ملفات النشر حسب الفرع (الجدول أدناه).

| الاسم | الوصف | الحالة |
|---|---|---|
| `SSH_HOST` | عنوان السيرفر | يُضاف |
| `SSH_PORT` | منفذ SSH (`22`) | يُضاف |
| `SSH_USER` | مستخدم النشر (`bana`) | يُضاف |
| `SSH_PRIVATE_KEY` | مفتاح SSH خاص بالنشر فقط (`bana_deploy`) | يُضاف |
| `SSH_KNOWN_HOSTS` | بصمة السيرفر (`ssh-keyscan -t ed25519,rsa,ecdsa <host>`) | يُضاف |
| `EXPO_TOKEN` | توكن حساب Expo لتشغيل EAS من CI | لاحقًا مع إعداد التطبيق |

السكربت [`scripts/setup-github-env.sh`](../scripts/setup-github-env.sh) يضيف أسرار SSH دفعة واحدة (يكفي حساب متعاون له صلاحية إدارة الأسرار، ويُشغّل من Git Bash): `bash scripts/setup-github-env.sh <server-ip>`. يُستخدم أيضًا عند تغيير مفتاح النشر.

**القيم حسب البيئة (ليست أسرارًا، تُكتب في ملفات النشر):**

| | staging (`develop`) | production (`main`) |
|---|---|---|
| مجلد الخلفية | `/var/www/bana-staging/api` | `/var/www/bana-production/api` |
| مجلد الويب | `/var/www/bana-staging/web` | `/var/www/bana-production/web` |
| عنوان الـ API | `https://api-staging.banaoptical.com` | `https://api.banaoptical.com` |

**أسرار التطبيق لا توضع في GitHub:** قاعدة البيانات، توكن واتساب، مفاتيح شركة الرسائل (تقنيات أو Infobip)، مفتاح Tap، مفاتيح S3، `APP_KEY`. كلها في `shared/.env` على كل سيرفر، ويديرها شخص مخوّل مباشرة على السيرفر.

## 5. تجهيز كل سيرفر (مرة واحدة)

**ملاحظات السيرفر الحالي (استكشاف 2026-12-09):** Ubuntu 22.04، 2 CPU، 7.8GB RAM (المتاح ~2.6GB، عليه مواقع Next.js و Frappe وغيرها)، بدون لوحة تحكم.
- **PHP:** نسخ 8.1 إلى 8.4 مثبتة ← نستخدم **PHP 8.3** مع FPM pool خاص بـ `bana` (`pm = ondemand`، عدد عمليات قليل).
- **قاعدة البيانات:** **MariaDB 10.6** (متوافقة مع MySQL) ← في Laravel نستخدم driver `mariadb`.
- **Composer:** النسخة العامة قديمة (2.2) ← نثبّت Composer حديث لمستخدم `bana` فقط، ولا نلمس العام.
- **Queue/Cache:** driver `database`، فلا نستخدم الـ Redis المشترك مع المواقع الأخرى.
- **Reverb:** على `127.0.0.1` بمنفذ `8090` (staging) و `8091` (production)، و Nginx يمرّر له.
- **Nginx:** الإعدادات العامة لا تُعدّل؛ نضيف ملفات مواقع خاصة بـ bana فقط. نستخدم `$realpath_root` حتى لا تحتاج الإصدارات الجديدة إعادة تشغيل PHP-FPM.
- **Supervisor:** موجود، ونضيف برامج باسم `bana-*` فقط.

**النطاقات** (سجلات A في `quansoft.org`، أُضيفت 2026-12-09):

| البيئة | API | الويب | Reverb (داخلي) | ملف Nginx |
|---|---|---|---|---|
| staging | `bana-api-staging.quansoft.org` | `bana-staging.quansoft.org` | `127.0.0.1:8090` | `/etc/nginx/conf.d/bana-staging.conf` |
| production | `bana-api.quansoft.org` | `bana.quansoft.org` | `127.0.0.1:8091` | `/etc/nginx/conf.d/bana-production.conf` |

**النطاق الرسمي `banaoptical.com`** (2026-12-14): سجلات A تشير إلى نفس السيرفر، وتُضاف الأسماء في `server_name` بجانب نطاقات `quansoft.org` التي تبقى تعمل، مع شهادة certbot لها، وتغيير `APP_URL` في `shared/.env`.

| البيئة | API | الويب |
|---|---|---|
| staging | `api-staging.banaoptical.com` | `staging.banaoptical.com` |
| production | `api.banaoptical.com` | `banaoptical.com` و `www.banaoptical.com` |

- [ ] سجلات DNS للأسماء الخمسة
- [ ] Nginx + SSL + `APP_URL` على staging
- [ ] Nginx + SSL + `APP_URL` على production

**التقدم على السيرفر الحالي:**

- [x] مستخدم `bana` بمفتاح SSH للنشر (المنفذ 22)، والمجلدات `/var/www/bana-{staging,production}/{api,web}` (750)
- [x] PHP 8.3-FPM: pool لكل بيئة (`/run/php/php8.3-fpm-bana-<env>.sock`)، و Composer 2.11 في `/home/bana/bin`
- [x] MariaDB: قاعدة ومستخدم لكل بيئة (`bana_staging`، `bana_production`)
- [x] `shared/.env` (600) و `shared/storage` لكل بيئة
- [x] Nginx: `/etc/nginx/conf.d/bana-<env>.conf`، و `www-data` عضو في مجموعة `bana`
- [x] SSL: شهادة واحدة للنطاقات الأربعة (تجديد تلقائي بـ certbot)، وتحويل HTTP إلى HTTPS
- [ ] Supervisor: الـ queue workers و Reverb (مع أول نشر للخلفية)
- [ ] Cron: `php artisan schedule:run` كل دقيقة (مع أول نشر للخلفية)
- [ ] مفاتيح واتساب و S3 في `shared/.env` (تُضاف مباشرة على السيرفر)
- [ ] خادم البريد في `shared/.env` (`MAIL_MAILER=smtp` و`MAIL_HOST/PORT/USERNAME/PASSWORD/FROM_ADDRESS`) و`APP_URL` برابط اللوحة، وإلا لا تصل تنبيهات البريد
- [ ] واتساب: `WHATSAPP_TOKEN` و`WHATSAPP_PHONE_NUMBER_ID`، واعتماد قالبين (فئة Utility، لغة العربية) في WhatsApp Manager:
  - `bana_new_order`: «طلب جديد رقم {{1}} بانتظار تأكيد التوفر في {{2}}. افتح لوحة التحكم للمتابعة.»
  - `bana_pending_orders`: «لديك طلبات معلقة بانتظار التأكيد، عددها {{1}}: {{2}}. افتح لوحة التحكم للمتابعة.»
- [ ] رمز الدخول برسالة نصية، في `shared/.env`: `BANA_OTP_CHANNEL=sms`، وترك `BANA_OTP_FIXED_CODE` فارغًا، وإلا لا تُرسل رسائل. ثم `BANA_OTP_SMS_PROVIDER`:
  - `taqnyat` (الافتراضي): `TAQNYAT_TOKEN` (من portal.taqnyat.sa ← المطورون ← التطبيقات) و`TAQNYAT_SENDER` (الاسم المعتمد، حساس لحالة الأحرف). بعد اعتماد القالب ضع اسمه في `TAQNYAT_TEMPLATE` واسم متغيره في `TAQNYAT_TEMPLATE_VARIABLE`. واسمح بعنوان IP السيرفر فقط من إعدادات الأمان في بوابتهم.
  - `infobip`: `INFOBIP_BASE_URL` و`INFOBIP_API_KEY` (بصلاحية `sms:message:send` فقط) و`INFOBIP_SENDER`.
  - القالب المقترح: «رمز الدخول إلى شركة بانا للنظارات: {{Var1}} صالح 5 دقائق. لا تشاركه.» إذا اعتُمد نص مختلف فضعه في `BANA_OTP_SMS_TEXT` مع `:code` مكان الرمز، مطابقًا حرفيًا.
- [ ] حساب مراجعي المتجرين، قبل الرفع إلى App Store وGoogle Play، في `shared/.env`: `BANA_REVIEW_PHONE` (رقم لا يملكه أي عميل) و`BANA_REVIEW_CODE` (6 أرقام عشوائية).
  - يعمل في الإنتاج لهذا الرقم فقط، دون رسالة ودون انتهاء. لا تضع قيمه في Git أو المحادثات، بل في خانة بيانات الدخول في المتجرين فقط.
  - أبقه مفعّلًا بعد النشر: كل تحديث يُراجع من جديد. وطلبات المراجعين تصل الموظفين كطلبات عادية، فألغها.
- [ ] الطلبات المؤجلة لحذف الحساب يكملها `bana:finish-account-deletions` كل ساعة عبر الـ Cron نفسه (`schedule:run`).
- [ ] رمز الدخول على واتساب (اختياري)، في `shared/.env`: `WHATSAPP_TOKEN` (توكن دائم من System User بصلاحية `whatsapp_business_messaging`) و`WHATSAPP_PHONE_NUMBER_ID` و`WHATSAPP_TEMPLATE_LOGIN_CODE`.
  - القالب في WhatsApp Manager: الفئة **Authentication**، اللغة العربية، زر «نسخ الرمز» (copy code)، وصلاحية 5 دقائق. نصه ثابت من ميتا.
  - ثم فعّل الخيار من اللوحة: إعدادات عامة ← تسجيل دخول العملاء.
  - نفس التوكن يُشغّل تنبيهات الموظفين على واتساب إن كانت مفعّلة، فأوقفها من الصفحة نفسها إن لم تُطلب.
- [ ] تصغير الصور: يحتاج إضافتي PHP `gd` (بدعم WebP) و`exif`. تحقق: `php8.3 -r 'var_dump(function_exists("imagewebp"), function_exists("exif_read_data"));'`. بدونهما تُحفظ الصور كما رُفعت.
  - مرة واحدة بعد النشر، للصور المرفوعة من قبل: `php8.3 artisan bana:shrink-images`.
  - في nginx: `Cache-Control: public, max-age=31536000, immutable` لمسار `/storage/`، فأسماء الملفات لا تتكرر. وللويب: مسار `/fonts/` بـ `max-age=2592000`.
- [ ] الدفع الإلكتروني (Tap)، في `shared/.env`:
  - `TAP_SECRET_KEY` (على staging مفتاح `sk_test_` فقط، و`sk_live_` للإنتاج فقط) و`TAP_MERCHANT_ID` (اختياري) و`BANA_WEB_URL` (رابط تطبيق الويب لنفس البيئة، يعود إليه العميل بعد الدفع).
  - `APP_URL` برابط الـ API العام بـ HTTPS: منه يُبنى رابط العودة ورابط الـ webhook (`/api/v1/payments/tap/webhook`)، ويُرسلان مع كل عملية.
  - يحتاج Cron (`schedule:run`) لمتابعة الدفعات المعلّقة.
  - ثم تفعيل الطرق من اللوحة: «طرق الدفع».
- [ ] النسخ الاحتياطي اليومي (SRS §10)
- [ ] الأسرار في GitHub Environments (§4)

## 6. خطة التنفيذ

| الخطوة | متى |
|---|---|
| تجهيز السيرفر + إضافة أسرار SSH | ✅ تم |
| workflow نشر الويب (`client.yml`) والخلفية (`backend.yml`) | ✅ تم، ومطفأ بـ `DEPLOY_ENABLED` |
| فحص ثغرات المكتبات: `npm audit --audit-level=high` (يفشل على high/critical) | ✅ تم لـ client |
| CI للخلفية (Pest على MariaDB 10.6 + Pint + `composer audit`) | ✅ تم |
| `eas.json` + EAS Update | مع إعادة هيكلة `client/` |
| Supervisor (queue + Reverb) و Cron على السيرفر | مع أول نشر للخلفية |
| تفعيل `DEPLOY_ENABLED` | بعد الهيكلة — أول نشر حقيقي |
| حذف بيانات العرض: `php artisan bana:wipe-demo` (يعرض ما سيُحذف ويطلب كتابة «حذف»؛ يرفض الإنتاج إلا مع `--allow-production`) | قبل أن يُدخل العميل بياناته الحقيقية |

## إشعارات الجوال (لم تُجهَّز بعد)

الكود جاهز في التطبيق والخلفية، وتبقى خاملة حتى:

1. حساب Expo باسم الشركة، ثم `npx eas-cli@latest init` داخل `client/` (يكتب `extra.eas.projectId` في app.json).
2. أندرويد: مشروع Firebase للتطبيق `com.bana.optics`، ووضع `google-services.json` في `client/` وربطه بـ `android.googleServicesFile`، ورفع مفتاح FCM V1 إلى EAS (https://docs.expo.dev/push-notifications/push-notifications-setup.md).
3. آيفون: حساب Apple Developer (99 دولارًا سنويًا)؛ EAS ينشئ مفتاح APNs.
4. بناء التطبيق بـ EAS وتجربته على جوال حقيقي.

## نشر تطبيق الجوال (EAS)

الإعدادات في `client/eas.json`: ملف `preview` يبني APK للتجربة على الستاجينج، و`production` للمتجرين على `api.banaoptical.com`.

1. حساب Expo باسم الشركة، ثم من `client/`: `npx eas-cli@latest login` و`npx eas-cli@latest init` (يضيف `projectId` إلى `app.json`، وبدونه لا تعمل الإشعارات).
2. تجربة أندرويد: `npx eas-cli@latest build -p android --profile preview`.
3. المتجران: `build --profile production` ثم `submit`، بعد حسابي Apple وGoogle باسم شركة الطرق الخمسة.

**عند الرفع:**
- رابط حذف الحساب في Google Play: `https://banaoptical.com/delete-account`.
- بيانات دخول المراجع بالإنجليزية (`BANA_REVIEW_PHONE` و`BANA_REVIEW_CODE`).
- نماذج الخصوصية (App Privacy وData safety) مطابقة لصفحة سياسة الخصوصية، ونموذج Google للتطبيقات الصحية.
- في الوصف: التطبيق ليس جهازًا طبيًا، ولا يغني عن فحص المختص.
- خادم الإنتاج يعمل وفيه منتجات حقيقية، لا بيانات تجريبية.
