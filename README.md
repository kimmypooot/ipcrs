# IPCRS (v2)

The Individual Performance Commitment and Review System of CSC Regional Office VIII,
rebuilt on Laravel 13, Inertia 3, Vue 3 and Tailwind 4. OPCR, DPCR, FOPCR and IPCR forms,
cascaded down the office, submitted, reviewed and approved. Signed in only through IMIS.

## Setup

```
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
npm run build        # or: npm run dev
php artisan serve --port=8060
```

In `.env` set `IMIS_SSO_URL` (IMIS `POST /api/v1/sso/validate`) and `IMIS_PORTAL_URL`;
the app's `host:port` must be in IMIS `SSO_HUB_HOSTS`. `IMIS_EMPLOYEES_URL` / `_TOKEN`
let the editor name IMIS employees who have not opened IPCRS yet.

## In IMIS (Admin -> Applications)

Point the application (id 20) at `<this app>/sso` and give its roles these codes:
`admin`, `management`, `unit_head`, `staff`. The Performance Management Team is the IMIS committee with short name `PMT` (admin/committees); its active members can see every form and rating here (`IPCRS_PMT_COMMITTEE` in IMIS changes the short name).

## Moving over from the old system

Load the legacy `netu_*` tables into a database, set `LEGACY_DB_*` to it and `IMIS_DB_*` to
IMIS's database, then `php artisan ipcrs:import-legacy --dry-run` and again without the flag.
Then `php artisan ipcrs:sync-people` to give the people it created their IMIS photos, names and offices (also scheduled daily). It can be run repeatedly; forms whose owner has no IMIS account carrying their legacy id are
listed and skipped.

## Tests

`php artisan test --compact`
