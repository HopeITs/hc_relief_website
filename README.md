# F2F — Family To Family (web)

The web version of Hope Center's F2F desktop program (Aleppo). Laravel 13, Livewire 4, Tailwind 4, MySQL 8.4,
in the same spirit and with the same components as the Micro Projects site. Arabic (RTL) and English.

- Plan: `docs/planning/rebuild-plan-2026-12.md`
- Approved database design: `docs/planning/m1/unified-schema-v4.json` (SHA-256 in `database/schema/approved.php`)
- What each phase delivered and how to check it: `docs/delivery/changelog.md`

## Run it locally

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
# .env: DB_* for your local MySQL/MariaDB, and F2F_SEED_PASSWORD (10+ characters, local only)
php artisan migrate --seed
php artisan serve
```

Open `/ar/login` and sign in as `admin`, `data`, `viewer`, `finance` or `monitoring` with your `F2F_SEED_PASSWORD`.
Local data is synthetic. Real data is never committed and only enters through the transfer tool (phase M3).

Tests use the database `f2f_web_test` (see `phpunit.xml`): `php artisan test`.

## The database comes from the approved design

Never edit generated baseline migrations or the generated models by hand. After the owner approves a new
schema version, update `database/schema/approved.php`, then:

```bash
php tools/schema/generate-migrations.php
php tools/schema/generate-models.php
```

A model whose doc comment has a line starting with `@handwritten` is kept by the generator (e.g. `Account`).

## M3 transfer trial

See `docs/planning/m3/transfer-trial.md` for the read-only preflight, isolated target, sample selection,
private reports and reconciliation commands. The sample uses real local legacy data; the working site
keeps its synthetic data. Never seed the trial database or connect a public server to it.
