# دليل العمل الجماعي

ينطبق على كل أعضاء الفريق (2–3 مطورين) وعلى وكلاء الذكاء الاصطناعي.

## هيكل المستودع

مستودع واحد (monorepo):

```
bana/
├── .github/        CI وقالب PR
├── backend/        Laravel + Filament (الخلفية ولوحة التحكم) — لم يُنشأ بعد
├── client/         Expo (تطبيق العميل: iPhone + Android + Web)
├── docs/           SRS، STATUS، هذا الملف
├── AGENTS.md       دليل الوكلاء
└── README.md
```

أي تغيير يمسّ الـ API والتطبيق معًا يُنفّذ في **فرع واحد و PR واحد**.

## الفروع

| الفرع | الغرض | البيئة | الكتابة المباشرة |
|---|---|---|---|
| `main` | الإنتاج | Production | ممنوعة — دمج من `develop` أو `hotfix/*` فقط |
| `develop` | التكامل | Staging | ممنوعة — دمج عبر PR فقط |
| `feature/*` | ميزة جديدة | — | نعم |
| `fix/*` | إصلاح غير عاجل | — | نعم |
| `hotfix/*` | إصلاح عاجل للإنتاج (يتفرع من `main`) | — | نعم |
| `chore/*`, `docs/*` | صيانة، توثيق | — | نعم |

**التسمية:** إنجليزي، أحرف صغيرة، كلمات بشرطة: `feature/otp-login`، `fix/cart-total`.

## دورة العمل

1. حدّث `develop`: `git switch develop && git pull`
2. أنشئ فرعك: `git switch -c feature/otp-login`
3. اعمل commits صغيرة وواضحة.
4. قبل الـ push: شغّل الفحوصات المحلية (انظر أدناه).
5. افتح PR إلى `develop` واملأ القالب.
6. **مراجعة واحدة على الأقل** من عضو آخر، و CI أخضر.
7. الدمج بـ **Squash and merge**، ثم احذف الفرع.

**الإصدار:** PR من `develop` إلى `main` ← دمج ← tag بصيغة `vX.Y.Z` (مثل `v1.0.0`).
**Hotfix:** فرع من `main` ← PR إلى `main` ← بعد الدمج يُدمج `main` في `develop`.

## رسائل الـ Commit

[Conventional Commits](https://www.conventionalcommits.org/) بالإنجليزي:

```
<type>(<scope>): <description>

feat(backend): add OTP login via WhatsApp
fix(client): correct RTL layout on cart screen
docs: update SRS pricing section
```

- **type:** `feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `ci`
- **scope:** `backend`, `client`, `docs`, `ci` (أو اتركه فارغًا إن شمل أكثر من جزء)

## الفحوصات قبل الـ PR

| الجزء | الأوامر (من داخل المجلد) |
|---|---|
| `client/` | `npm run typecheck` و `npm run lint` و `npm audit --audit-level=high` |
| `backend/` | تُضاف عند إنشائه (`php artisan test`، Pint، `composer audit`) |

**ثغرات المكتبات:** الـ CI يفشل إذا وُجدت ثغرة بمستوى high أو critical. الثغرات moderate تظهر في التقرير فقط (بعضها داخل Expo نفسه ولا حل لها من جهتنا).

## قواعد عامة

- **المرجع:** [SRS.md](SRS.md). أي ميزة خارج نطاقه تحتاج موافقة قبل التنفيذ.
- **لا أسرار في المستودع:** ملفات `.env` لا تُرفع أبدًا؛ نستخدم `.env.example`.
- **PR صغير:** يفضّل أقل من ~400 سطر تغيير؛ قسّم الميزات الكبيرة.
- **تحديث STATUS.md:** عند إنهاء ميزة أو اتخاذ قرار.
