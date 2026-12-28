# Legacy Leaves

A private family archive built with Laravel 13, Inertia, Vue 3 and TypeScript. Each account owns independent trees. The first release supports registration, sign-in, sign-out, creating trees and recording names and optional birth years. The interactive tree supports parent, child and spouse links. Choose a profile to edit its biography and private portrait. Drag nodes to explore, use the controls to zoom or fit the tree, and select Connect to link existing members. The automatic layout resets after data changes. Open Family history to build a timeline or select Profile beside a member for their individual history.

## Family history

Use Add entry for births, marriages, deaths, historical events and stories. Dates accept YYYY or YYYY-MM-DD. Stories can be undated. A marriage record appears on both profiles and leaves relationship links unchanged. A birth record sets the profile birth year. Correct that year by editing the record. If you delete a birth record, the profile retains the year and you can edit it independently.

Attach up to five JPEG, PNG, WebP or PDF files per save, each up to 5 MB. The gallery displays images and offers PDF downloads. Access requires the tree owner's session. Deleting an entry removes its attachments from private storage.

Choose Include in the legacy book on each desired entry, then open Book from Family history for the entire tree or from an individual profile for that person. The chronological print preview includes selected text and photos. Use Print or save PDF in a supported browser. Attached PDF documents remain separate. No public sharing links are created.

## Upgrading from Phase 2

Back up the database and storage/app/private. Install locked dependencies, build frontend assets with npm ci and npm run build, run php artisan migrate --force and refresh any Laravel caches. To support five simultaneous uploads, allow upload_max_filesize of at least 5M, post_max_size of at least 30M and max_file_uploads of at least 5. Check the web server request size limit too.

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

## Book Studio

Open Book Studio from the tree or family history. Each tree has one saved edition. Before the first save, the studio starts with all included entries in timeline order. Afterwards, add newly eligible entries from the available list. Move chapters and items using drag and drop or the arrow buttons. Save the edition before leaving the page. Preview and download use the same server-generated A4 PDF.

Choose Woodland, Heritage or Midnight, set a title and subtitle, and optionally use a gallery photo from an eligible entry as the cover. The cover is independent of the contents list. Withdrawing an entry in Family history removes it and its cover photo from subsequent exports. PDF attachments stay in the archive. A family diagram shows the selected person and immediate relatives from the current tree, even when their own stories are excluded.

Draft biography uses the selected profile’s name, birth year and biography. If the optional AI provider is enabled these fields are sent to it when you request a draft. Otherwise the studio uses a local text template. Review the draft, confirm and save to include the text in the book. Saved biographies are independent copies. Editing or removing a profile biography does not update the book text.

### Upgrading from Phase 3

Enable PHP GD with JPEG, PNG and WebP support alongside the existing XML and mbstring extensions. Back up the database and private storage. Run composer install --no-dev --optimize-autoloader, npm ci, npm run build, php artisan migrate --force and refresh Laravel caches. Ensure PHP can write to its temporary directory. PDF exports run synchronously and are returned privately without saving a public copy. Large books can require additional PHP memory and time. The editor accepts up to 300 items. Export images are limited to 25 megapixels each and resized to a maximum edge of 1100 pixels. Check the preview for font coverage before distributing a book.
