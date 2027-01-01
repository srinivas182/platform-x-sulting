# Platform

Website, HQ workspace, client portal and Share and Earn for one consultancy.

## Run it on your computer

Needs PHP 8.3, Composer, Node 22, PostgreSQL 16 and Redis.

```sh
composer install && npm ci
cp .env.example .env && php artisan key:generate   # then set DB_PASSWORD
php artisan migrate
npm run build && composer run dev
php artisan hq:first-admin "Your Name" you@example.com   # prints your sign-in link
```

Business terms are not in this repository. Load them from a private file with
`php artisan settings:import path/to/terms.json`, then approve each one in HQ.

Checks: `composer check` and `npm run check`. Rules: `AGENTS.md`. Progress: `docs/sprints`.
