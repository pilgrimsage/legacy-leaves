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

## Phase 5 operations

Run the application behind HTTPS with the document root set to public/. Use PHP 8.3 or 8.4 with GD, XML, mbstring and PDO MySQL, Composer 2, MySQL 8 and Node 22.12+ for builds. Keep private media and the application key across deployments. Configure a working mail transport before enabling this release. Existing unverified accounts will need to use Resend verification email. In local development the log mailer writes the links to storage/logs/laravel.log.

### Deploy an upgrade

1. Back up the database and private files using your hosting provider before the first Phase 5 migration. Confirm that the backup can be restored.
2. Set APP_ENV=production, APP_DEBUG=false, APP_URL to the public HTTPS origin, SESSION_DRIVER=database, SESSION_SECURE_COOKIE=true and SESSION_ENCRYPT=true in the server environment. Keep APP_KEY stable. Configure DB_CONNECTION=mysql, database credentials and authenticated SMTP or another supported transport. Set MAIL_FROM_ADDRESS to a verified sender. Keep secrets out of Git.
3. Put the old release in maintenance mode and pause writes. Install the new release with composer install --no-dev --optimize-autoloader and deploy assets built by npm ci and npm run build. Mount existing private media before migrating so existing file sizes can be counted.
4. Run php artisan config:clear, php artisan migrate --force and php artisan optimize. Allow PHP to write to storage and bootstrap/cache. Run php artisan up. Check /up and test registration, verification and password recovery with a real mailbox.
5. After the intended administrator has verified their email, run php artisan leaves:admin owner@example.com with their actual email from SSH. Revoke access with the same command plus --revoke. No default admin account is created.

### Account controls

The /admin page provides account search, usage, plan changes, suspension and a paginated audit log. Administrator access does not grant access to other users’ private trees. Suspension and password reset remove database sessions. The audit log records account activity, role and plan changes, and model changes using identifiers and action names.

Administrators can assign plans manually. For optional sandbox payments see Phase 6 below. Adjust config/plans.php and rebuild the configuration cache to change allowances. Starter defaults to 3 trees, 300 people and 100 MiB. Family defaults to 20 trees, 5,000 people and 2,048 MiB. Storage counts portraits and history attachments. Downgrades keep existing content and prevent new usage beyond the limits.

### Backup and disaster recovery

Use a maintenance window with web and background writes paused. Run php artisan leaves:backup archive_20261228 with a unique name. Copy the entire storage/backups/archive_20261228 directory to private off-host storage. Preserve APP_KEY separately. An archive is complete only after the command succeeds and writes its manifest. Retain and rotate these copies independently. No recurring job is installed.

For recovery, prepare a separate empty database and empty private media folders using the same application release, APP_KEY and plan configuration. Migrate the empty database. Copy the archive into storage/backups and run php artisan leaves:restore archive_20261228 before opening the site to traffic. Verify account counts, family trees, books, attachments and admin access before switching over. Restore refuses populated application tables and existing media. The encrypted archive covers accounts, family records, books, audit history and referenced media. Environment settings, session data, reset links, caches and jobs are excluded.

## Phase 6 membership sandbox

Guests see the public home page and plan comparison. Account shows usage, display name, reminder preferences, in-app notifications and PDF test invoices. The admin dashboard separates simulated payments from membership counts. Production checkout is disabled. No recurring charge or real invoice is generated.

### Testing payment links

1. Use a separate local, testing or staging environment with a dedicated database. Keep BILLING_MODE=off in production. Set BILLING_MODE=test, FAMILY_PRICE_PAISE to a test amount in paise (for example 29900 for INR 299), RAZORPAY_TEST_KEY_ID, RAZORPAY_TEST_KEY_SECRET and RAZORPAY_TEST_WEBHOOK_SECRET in the server environment. Never commit these values. Use a separate webhook secret.
2. In the Razorpay test dashboard, send payment_link.paid events to the HTTPS URL /billing/razorpay on this installation. Refresh cached configuration. Use the Account button and return to Account after completing the hosted test checkout. Refresh after the webhook arrives.
3. A valid captured test payment grants 30 days from the later of the current time or the existing expiry. Renewals require a new manual payment. Existing administrator-granted Family plans have no expiry. Test payment links are reused for up to 30 minutes and are restricted to the rzp.io host. Use a separate sandbox database and never promote test entitlements into production.
4. Run php artisan schedule:run every minute from the hosting scheduler for daily expiry processing and reminders. The same checks run on authenticated requests. The account inbox shows the most recent 30 notifications. Expiry returns the account to Starter without deleting its archive.

Deploy by installing locked dependencies, rebuilding frontend assets, applying migrations and refreshing caches. Back up first. Archive format 2 now includes purchases and notifications. Restore older archives with their matching release before upgrading. Refunds, automatic debits, payment reconciliation and live tax invoices remain outside this sandbox.

## Phase 7 transfers and sharing

Open a tree and select Import & share. Owners can preview one file or copy the member graph from another tree on their own account. Preview lasts 15 minutes. The source remains intact. A transfer copies names, birth years and parent or spouse links. Stories, descriptions, photos, files, biography text, billing data, permissions and book settings stay in their original tree.

### Formats

- CSV accepts UTF-8 comma-separated values. The public template is at /family-template.csv. Replace the examples before importing. Excel accepts one .xlsx worksheet with literal values and the same headers. Convert legacy .xls files to .xlsx first.
- Use name and optionally id, birth_year, parent_ids and spouse_ids. Use unique text IDs and separate multiple references with semicolons. Without an id column, IDs start at 1 on the first data row. Every reference must resolve inside the batch.
- GEDCOM support is a subset. UTF-8 .ged and .gedcom input reads INDI names, simple birth years or exact day-month-year dates, and FAM partner and child references. Paired partners map to a spouse link. Export writes a GEDCOM 7 graph with reciprocal pointers. Partner slots are structural and do not record gender. Dates are reduced to years. Unsupported tags, including notes, citations, media, death events and approximate dates, are omitted. Retain original files.
- Files are limited to 2 MiB. Excel expanded size is capped at 12 MB. Each transfer accepts up to 300 people and 900 source relationships, subject to plan allowances. Large exports may exceed these import limits.

Possible duplicate names are compared without case and extra whitespace. Choose a separate person, a matching existing profile or an earlier matching source row. Reusing a person retains that person's details. Confirm after reviewing the proposed links. Invalid relationships roll back the whole batch. The History tab lists the most recent 30 transfers. Undo removes only the latest batch's additions and is blocked when later tree changes would make that unsafe. This is transfer recovery, not general version history.

### Reader invitations

Select up to 500 people and enter the recipient's account email. Invites are delivered inside My family trees when the matching user verifies their email. No email is sent. The recipient must accept the invitation. The owner sets a 1–90 day expiry and can revoke access earlier. Readers see the tree name, selected names, links between them and optionally birth years. Later changes to the selected profiles are reflected on reload. New people are excluded. Revocation stops further requests but cannot retract data already viewed.

### Upgrade

Back up the existing installation. Enable the PHP ZIP extension for both CLI and web requests. Install locked dependencies with Composer, run npm ci and npm run build, apply php artisan migrate --force and refresh caches. Use server-side sessions for previews. Archive version 3 includes invitations and transfer history. Restore version 2 backups with the previous release before upgrading.
