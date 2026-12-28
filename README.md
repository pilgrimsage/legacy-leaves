# Legacy Leaves

A private family archive built with Laravel 13, Inertia, Vue 3 and TypeScript. Each account owns independent trees. The first release supports registration, sign-in, sign-out, creating trees and recording names and optional birth years. The interactive tree supports parent, child and spouse links. Choose a profile to edit its biography and private portrait. Drag nodes to explore, use the controls to zoom or fit the tree, and select Connect to link existing members. The automatic layout resets after data changes. Books are future work.

## Relationship assistant

Local mode understands single sentences such as “Mira is the mother of Arun”. No external service is needed. Preview shows existing records and new people separately. Confirm within ten minutes to apply the proposal. Cancel discards it. For duplicate names, use Connect and choose the member IDs.

To enable external AI, set FAMILY_AI_ENDPOINT to a trusted HTTPS chat completions URL, FAMILY_AI_MODEL to its model identifier and FAMILY_AI_KEY to a server-side secret. The provider must accept JSON object response mode. Preview sends the entered sentence to that provider. Keep these settings empty for local parsing. No credentials belong in Git.

## Upgrading from Phase 1

Back up the database and private storage, install locked dependencies, run the production frontend build and apply migrations. Preserve storage/app/private across releases. For portrait uploads set upload_max_filesize to at least 3 MB and post_max_size above 3 MB.

## Local development

Use PHP 8.3 or 8.4 with Composer 2, PDO MySQL, PDO SQLite for testing, mbstring and XML, Node 22.12+ and MySQL 8. Create an empty database named legacy_leaves and grant a dedicated local user access.

1. Run `cp .env.example .env` and fill in the MySQL connection details.
2. Run `composer install` and `php artisan key:generate`.
3. Run `php artisan migrate`.
4. Run `npm ci` and `npm run build`.
5. Run `php artisan serve` and open http://127.0.0.1:8000/register. Use `npm run dev` in a second terminal for live frontend updates.

## Verification

Run `php artisan test` with the default test configuration, which uses SQLite in memory. For MySQL verification, use a separate disposable database and set DB_CONNECTION=mysql and DB_DATABASE=legacy_leaves_test in the process environment before testing. RefreshDatabase resets the test database. Never use production credentials for tests.

## Hosting

Serve only public/ over HTTPS. Set APP_ENV=production, APP_DEBUG=false, APP_URL to the HTTPS origin and SESSION_SECURE_COOKIE=true. Keep a stable secret APP_KEY. Install production dependencies with `composer install --no-dev --optimize-autoloader`, deploy the compiled public/build directory and allow PHP to write to storage and bootstrap/cache. Back up existing databases before running `php artisan migrate --force`. Run `php artisan optimize` after configuration.

The public repository must never contain personal family data, database backups or .env credentials.
