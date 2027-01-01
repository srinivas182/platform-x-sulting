# Working rules for this repository

- Laravel 13, React 19, Inertia 3, TypeScript, Tailwind 4, PostgreSQL, Redis.
- Code is grouped by business area in `app/Modules/*`. Controllers stay thin; rules live in services.
- The company name, slogan and contact details come from `Settings` (defaults in `config/brand.php`). Never hard-code them.
- Every HQ route has `allow:<permission>`. Hiding a button is not protection.
- Every important action calls `Audit::record` with one plain sentence. History can never be edited; PostgreSQL enforces it.
- Money is whole cents. Business settings carry a start date, and old values are never changed.
- Words on screen are plain English, sentence case, no jargon. One yellow main button per screen.
- Works at 360 px wide, with a keyboard, and with a screen reader.
- **This repository is public.** No client documents, prices under discussion, personal data, keys or passwords.

Checks before every merge: `composer check` and `npm run check`.
Sprint records are in `docs/sprints`.
