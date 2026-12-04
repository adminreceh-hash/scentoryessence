# PHP 8.4 and deployment guide

IR PARFUM targets PHP 8.4.x only. Production must not use PHP 8.1, 8.2, 8.3, or 8.5.

## Required PHP extensions

- `pdo`
- `pdo_mysql`
- `openssl`
- `mbstring`
- `fileinfo`

Use `php -v` and `php -m` for CLI. For Apache or PHP-FPM, expose a temporary non-public health endpoint or inspect the FPM/Apache service configuration, then remove the endpoint. CLI and web SAPI must both report PHP 8.4.x.

Recommended production `php.ini` values are `display_errors=Off`, `log_errors=On`, `session.use_strict_mode=1`, and an application-owned error log. HTTPS must be terminated before PHP or forwarded correctly so the session cookie can receive its `Secure` flag and HSTS can be emitted.

## Configuration

Copy the variable names from `.env.example` into the server's protected environment configuration. Do not commit a real `.env` file. The application requires `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS`; it intentionally has no root or blank-password fallback. Create a dedicated MySQL account for the application (for example `ir_collections_app`) and grant it privileges on the application schema only.

For media uploads the web server must accept multipart bodies up to the application limit (`MEDIA_MAX_BYTES`, default 5 MB); on nginx set `client_max_body_size 6m` (or higher) accordingly.

## Fresh installation

1. Create an empty database target (or let the installer create it) and set all `DB_*` plus `BOOTSTRAP_ADMIN_*` variables.
2. Run `php install.php` with PHP 8.4 from the project root.
3. The installer refuses HTTP requests, refuses non-empty databases, creates no known default account, and creates the bootstrap administrator from environment variables. It applies, in order, the canonical migrations from `database/migrations/` and records each one in the `schema_migrations` table:
   - `0001_core_schema.sql` (22 tables, utf8mb4_unicode_ci, master-data seeds only)
   - `20261129_security_inventory.sql` (login throttling + inventory ledger)
   - `20261129_reseller_module.sql` (reseller role + consignment module)
   - `0002_media.sql` (landing page media metadata)
   - `0003_product_landing_fields.sql` (product landing fields: image_path, kategori_aroma, karakter_aroma, label_produk — additive; applied per column with an existence check, so it is safe against partial failures and rerunnable via `php database/apply_product_landing_fields.php` on existing databases)
4. Confirm the user can log in, then remove bootstrap secrets from the shell/service environment where no longer needed.

`database/migrations/*.sql` is the single source of truth for the schema. Root `migration.sql` and `database/migration.sql` are legacy artifacts of the old Scentory Essence build and must not be used for new deployment or for schema comparison. `database/scentory_essence.sql` is a legacy data dump and is not part of the installer.

## Media storage

Uploaded landing-page images are stored on the filesystem under `storage/media/YYYY/MM/` (never as MySQL BLOB) with randomized unguessable filenames; metadata lives in the `media` table. Direct HTTP access to `storage/` is denied by `.htaccess` (Apache). Public serving happens only through `media_public.php?id=<numeric id>` which streams exclusively `PUBLISHED` media. On nginx hosts add a deny rule for `/storage/`.

## Existing-database migration

1. Enable maintenance mode at the reverse proxy or stop writes.
2. Create and verify a backup: `mysqldump --single-transaction --routines --triggers --databases "$DB_NAME" > backup-before-20261129.sql`.
3. Restore that backup into a separate verification database and validate it before continuing.
4. Apply `database/migrations/20261129_security_inventory.sql` once with a database client.
5. Deploy the application files, restart PHP-FPM or Apache, and run smoke tests.

The migration only creates additive tables. Rollback is application-file rollback plus restoring the verified pre-deployment backup if a database rollback is necessary. Do not run `migration.sql` against an existing database.

## Required smoke tests

- PHP CLI and web runtime both report 8.4.x.
- All PHP files pass `php -l` under PHP 8.4.
- Login POST without CSRF token returns 403.
- Logout GET returns 405 and logout POST with a valid token succeeds.
- Installer HTTP request returns 404.
- Login, role access, sale, cancellation, purchase, bulk production, and repack work on a disposable test database.
- Confirm `stock_movements` receives entries for stock changes.
