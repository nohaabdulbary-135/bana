# bana

تطبيق متكامل للبصريات: متجر إطارات وعدسات، وصفات طبية، تواصل مع الطبيب وفني البصريات، ومساعد ذكي لاختيار الإطار.

- المتطلبات التقنية: [docs/SRS.md](docs/SRS.md)
- حالة العمل والقرارات: [docs/STATUS.md](docs/STATUS.md)
- دليل الوكلاء والمطورين: [AGENTS.md](AGENTS.md) — العمل الجماعي: [docs/CONTRIBUTING.md](docs/CONTRIBUTING.md) — النشر: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)

## التشغيل

**تطبيق العميل** (آيفون + أندرويد + ويب):

```bash
cd client
npm ci
npx expo start
```

**الخلفية ولوحة التحكم** (PHP 8.3+، Composer):

```bash
cd backend
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan bana:create-admin    # حساب مدير للوحة (بدور)
php artisan serve                # http://localhost:8000/admin
```
