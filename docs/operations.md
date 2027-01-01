# Running the platform

For the technical person who looks after the server.

## What you need

- One server with 4 processors, 8 GB of memory and 160 GB of disk, in a South African region. Ubuntu 24.04 with Docker. The disk must be encrypted.
- A domain name that points to it.
- A second place for backups, at another company or in another region.

This size is our estimate. On a 2-processor test machine, the website served about 49 pages a second. Repeat the load test on the real server before launch.

## First time

1. Copy this repository to `/srv/platform` and build the image: `docker build -f docker/Dockerfile -t platform:2027-02-01 .`
2. In `deploy`, copy `.env.example` to `.env` and fill it in. Keep a copy of `APP_KEY` in a password manager.
3. Run `./release.sh platform:2027-02-01`.
4. Make the first administrator: `docker compose exec web php artisan hq:first-admin "Name" name@example.com`. It prints a link.
5. Set up the second place for backups: `docker compose run --rm --entrypoint rclone offsite config --config /config/rclone.conf`. Add your storage, then a `crypt` remote called `safe` on top of it, so the copies are encrypted.
6. Add the nightly backup to cron. The line is at the top of `deploy/backup.sh`.
7. If a service such as Cloudflare stands in front of the server, close the server to everyone else, tell Caddy to trust that service, and check in the history that real visitor addresses arrive. Without this, all visitors share one limit.
8. Check the virus scanner: `docker compose exec web php artisan files:test-scanner`.
9. Do a restore test.

Run a second copy the same way, with its own domain and database, for testing. Put `APP_ENV=staging` in its `.env`. Then search engines stay out of it.

## A new version

Test it on the second copy first. Then run `./release.sh NEW-VERSION` on the live server. It makes a backup, changes the database, starts the new version and waits until it is healthy. If it is not, it goes back by itself.

Rule for developers: a database change must also work with the version before it. Remove a column only in the release after the one that stopped using it.

## Backups

- Every night: a full copy of the database and all files.
- In between: the database saves its changes at least every 10 minutes. So at most 10 minutes of work can be lost, plus the 5 minutes between copies to the other place if the whole server is gone.
- We keep 35 days.

## Bring a backup back

1. Look at the names in the backup folder, under `full`.
2. Choose the moment just before the problem.
3. Run `deploy/restore.sh /backup 20270201-011500 /new/database /new/files "2027-02-01 10:15:00+00"`. It only writes to new, empty folders.
4. Start PostgreSQL 16 on the new folder and look at the data.
5. If it is right, stop the platform, point `compose.yml` at the new folders and start again.
6. Run `php artisan backup:note tested`. Health then shows the date.

Do this every three months. The test on 1 January 2027 brought back 20,000 people and stopped just before a planned mistake. It ran on a development machine, not on your server.

## Watching

- `/hq/health` shows everything in plain words. Administrators get an email when something stops.
- `/up` answers 200 when the website, the database and the cache work. Let an outside service open it every minute, because a stopped server cannot send an email.

## Secrets

Keys for email, WhatsApp, Paystack and Claude are typed into HQ and stored encrypted. Only `APP_KEY` and `DB_PASSWORD` are on the server. If `APP_KEY` may have leaked, make a new one, put the old one in `APP_PREVIOUS_KEYS`, and connect each service again.
