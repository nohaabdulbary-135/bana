# AGENTS.md — دليل الوكلاء والجلسات

اقرأ هذا الملف أولًا في كل جلسة. ثم [docs/STATUS.md](docs/STATUS.md) لمعرفة أين توقف العمل.

## المشروع

**bana**: تطبيق جوال متكامل للبصريات (متجر إطارات وعدسات + وصفات طبية + محادثة مع الطبيب/الفني + مساعد ذكاء اصطناعي لاختيار الإطار).
- **المرجع التقني المعتمد:** [docs/SRS.md](docs/SRS.md) (الإصدار 1.0 — نفّذ ما هو مكتوب فيه فقط، وأي خروج عنه يحتاج موافقة المستخدم).
- الفكرة الأولية: [docs/PROJECT.md](docs/PROJECT.md) (نسخة نصية من [main.pdf](main.pdf) — مسودة **غير معتمدة**؛ لا تبنِ عليها قبل اعتماد وثيقة المتطلبات التقنية الجديدة). لا تحاول قراءة الـ PDF، نصه العربي يُستخرج معكوسًا.
- السياق: شركة بصريات قائمة بفروع في **اليمن**. المستخدم هو المطوّر المنفّذ (فريق تقني، ليس مالك المشروع).
- المنصات: تطبيق عميل على iPhone + Android + Web، ولوحة تحكم ويب. المزامنة مع النظام المحاسبي عبر Excel فقط.
- **التقنيات (معتمدة):** Expo لتطبيق العميل (`client/`) + Laravel للخلفية و API + Filament للوحة التحكم (مجلد `backend/` — لم يُنشأ بعد). لا تقترح تقنيات بديلة.
- **مبدأ حاكم:** كل متغير تجاري (عملات، فروع، طرق دفع، علامات، فئات...) يُبنى إعدادًا ديناميكيًا، لا قيمة ثابتة في الكود. لا تسأل المستخدم عن هذه القيم.
- المرحلة الحالية: **صفر → بداية MVP**. لا يوجد كود منتج بعد؛ فقط قالب Expo فارغ.

## البنية

```
bana/
├── AGENTS.md          ← هذا الملف (للجميع: Claude, Codex, Cursor...)
├── CLAUDE.md          ← يستورد AGENTS.md
├── docs/
│   ├── SRS.md         ← المتطلبات التقنية المعتمدة (المرجع)
│   ├── PROJECT.md     ← مسودة الفكرة الأولية (غير معتمدة)
│   ├── STATUS.md      ← الحالة، القرارات، سجل الجلسات (حدّثه في نهاية كل جلسة)
│   ├── design/DESIGN.md ← الهوية البصرية (ألوان، خطوط، مكوّنات، RTL) — مرجع أي واجهة، ويُستخدم في OpenDesign
│   ├── CONTRIBUTING.md ← الفروع، الـ PR، صيغة الـ commit
│   └── DEPLOYMENT.md  ← CI/CD، البيئات، الأسرار، تجهيز السيرفر
├── .github/workflows/ ← client.yml (فحوصات + نشر الويب)، backend.yml (نشر الخلفية)
├── scripts/           ← server-deploy.sh (bana-deploy)، setup-github-env.sh
├── backend/           ← Laravel 13 + Filament 5 (API بـ Sanctum، لوحة التحكم على /admin)
│   └── AGENTS.md      ← قواعد Laravel من Laravel Boost — اقرأه قبل لمس أي كود في backend/
├── main.pdf           ← وثيقة الإدارة الأصلية
└── client/            ← تطبيق Expo (iPhone + Android + Web)
    ├── AGENTS.md      ← قواعد Expo الخاصة — اقرأه قبل لمس أي كود في client/
    ├── app.json       ← الاسم bana، المعرّف com.bana.optics، RTL إجباري
    └── src/
        ├── app/       ← الشاشات (Expo Router): كل ملف = شاشة، _layout.tsx = التنقل
        └── i18n/      ← النصوص (i18next): ar.ts هو المصدر
```

مجلدات `src/components/` و `src/hooks/` و `src/lib/` تُنشأ عند أول استخدام، لا مسبقًا. الاستيراد بالاختصار `@/` (مثل `import '@/i18n'`).

## الأوامر (من داخل `client/`)

```bash
npm ci                     # تثبيت الاعتماديات (أول مرة)
npx expo start             # تشغيل خادم التطوير
npm run typecheck          # فحص الأنواع — إلزامي قبل إعلان انتهاء أي مهمة
npm run lint               # ESLint (eslint-config-expo) — إلزامي أيضًا
npx expo export -p web     # بناء نسخة الويب في dist/
npx expo install <pkg>     # إضافة حزمة — لا تستخدم npm install مباشرة
npx expo-doctor            # تشخيص توافق الاعتماديات
```

## الأوامر (من داخل `backend/`)

```bash
composer install                 # تثبيت الاعتماديات (أول مرة، ثم cp .env.example .env && php artisan key:generate)
php artisan serve                # خادم التطوير (اللوحة: /admin)
vendor/bin/pest                  # الاختبارات — إلزامي
vendor/bin/pint                  # تنسيق الكود — إلزامي (CI يشغّل pint --test)
composer audit                   # ثغرات المكتبات
php artisan make:filament-user   # إنشاء حساب للوحة التحكم
```

محليًا SQLite افتراضيًا (أو MySQL حق WAMP)، والاختبارات في CI على MariaDB 10.6 مثل السيرفر.

الإصدارات: Expo SDK 58، React Native 0.88، React 19.3، TypeScript 6 (strict)، Node 22، PHP 8.3، Laravel 13، Filament 5، Pest 4.

## قواعد العمل

1. **Expo يتغير كل إصدار:** اتبع [client/AGENTS.md](client/AGENTS.md) — اقرأ وثائق SDK 58 قبل استخدام أي API، لا تعتمد على الذاكرة.
2. **العربية أولًا:** RTL مفروض (`forcesRTL` في app.json، و `dir=rtl` للويب). لا نصوص مكتوبة مباشرة في المكوّنات: كل نص في `src/i18n/ar.ts` ويُستخدم بـ `t('...')`. استخدم `start`/`end` لا `left`/`right` في التنسيق. تغيير إعدادات RTL في app.json يحتاج بناء تطبيق جديد (dev build)، لا يكفي إعادة التحميل.
3. **الذكاء الاصطناعي ليس طبيبًا:** أي ميزة توصية يجب أن تعرض تنبيهًا واضحًا وخيار التحويل للمختص (انظر PROJECT.md §6 و§13).
4. **البيانات الطبية حساسة:** الوصفات لا تُسجَّل في logs، ولا تُخزن بلا تشفير، ولا تُكشف إلا لأصحاب الصلاحية.
5. **لا تحسم القرارات المفتوحة وحدك:** القائمة في [docs/STATUS.md](docs/STATUS.md#قرارات-مفتوحة). اسأل المستخدم أو اقترح وانتظر الموافقة.
6. **نطاق MVP فقط** (SRS §7). ما هو مذكور «خارج MVP» لا يُبنى الآن.
7. **Git:** اتبع [docs/CONTRIBUTING.md](docs/CONTRIBUTING.md). اشتغل دائمًا في فرع `feature/*` أو `fix/*` من `develop` — لا commit مباشر على `main` أو `develop`. الرسائل Conventional Commits بالإنجليزي (`feat(backend): ...`). لا تعمل commit أو push إلا بطلب صريح.
8. **الأيقونات: ممنوع منعًا باتًا استخدام أي مكتبة أيقونات** (Ionicons، @expo/vector-icons، Material، FontAwesome، Lucide...) أو إيموجي كأيقونة. كل أيقونة نصممها نحن SVG في `client/assets/icons/`، **بلونين فقط: لونا الشركة** (كحلي `#1F3A6B` للإطار + تفصيلة واحدة تركوازي `#4BC3C6`). التفاصيل في [docs/design/DESIGN.md](docs/design/DESIGN.md) §Iconography.
9. **النشر:** فقط حسب [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) (VPS + `bana-deploy`). تجاهل أي اقتراح لـ Laravel Cloud في ملفات Boost داخل `backend/`.

## تسليم الجلسة

قبل إنهاء أي جلسة عمل: حدّث [docs/STATUS.md](docs/STATUS.md) — ماذا أُنجز، ماذا تبقى، أي قرار اتُّخذ. هذا ما تعتمد عليه الجلسة التالية.
