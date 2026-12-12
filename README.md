# Hospital MIS

Hospital MIS imports hospital information management system (HIMS) CSV files and provides branch-scoped dashboards, Operations Center, Daily MIS, Business Review, and report delivery. The application uses Laravel, MySQL, and React.

## Local setup

Use PHP 8.3 or newer for the development dependencies, Composer 2, Node.js 22, and MySQL 8.4. Create a local reporting database and application account. Copy .env.example to .env, then configure the database, the local origin, and the administrator credentials.

For local HTTP at http://127.0.0.1:7000, set APP_ENV=local, APP_URL=http://127.0.0.1:7000, SANCTUM_STATEFUL_DOMAINS=127.0.0.1:7000, and SESSION_SECURE_COOKIE=false in your local .env. Use HTTPS and secure cookies in deployment.

    composer install
    npm ci
    php artisan key:generate
    php artisan migrate --seed
    npm run build
    php artisan serve --host=127.0.0.1 --port=7000

Set ADMIN_DEFAULT_EMAIL and ADMIN_DEFAULT_PASSWORD before seeding if you need a local administrator. Run npm run dev for frontend hot reload. Run php artisan queue:work --timeout=900 in a separate terminal to process queued exports and mail. The sample database queue reservation is 960 seconds.

## Project structure

| Directory | Responsibility |
| --- | --- |
| routes and app/Http | Routes, authentication and scope middleware, request validation, and response contracts |
| app/Services and app/Repositories | Reporting workflows, import rules, scoped queries, and caching |
| app/Imports and app/Exports | HIMS file mappings and downloadable report formats |
| app/Jobs | Queued report generation and delivery |
| resources/js/routes and resources/js/components | Permission-aware navigation, report pages, and shared controls |
| tests and resources/js/test | Laravel integration tests and React component tests |

## Verification

The Laravel suite uses the isolated mis_reports_testing MySQL database with the credentials from your local environment. The test harness checks that database name before migrations.

    php artisan test
    npm test
    npm run build
    composer audit --locked
    npm audit

[Application audit and open gaps](docs/full-project-gap-analysis.md) · [Deployment runbook](docs/business-review-deployment.md)
