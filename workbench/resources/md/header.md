

This package provides tools to simplify package and project development.

### Usage

- **Setup:** Configure tasks in `.packaging-tools.neon` and run `composer pack-to` to update Composer scripts. Only the arguments `config`, `update`, and `badges` are accepted; unknown arguments and more than one argument are rejected with an exception. `composer pack-to update` adds missing scripts and replaces differing ones, but an existing `migrations` script is preserved.
- **SQL cache:** The `sql-cache` configuration key is removed and ignored with a warning; the public SQL-cache APIs (`SqlCache`, `SqlCacheDefinition`, `LoadsSeededSql`) are no longer available. Remove the key, any obsolete Composer script, `@sql-cache` references, and `LoadsSeededSql` trait usage.
- **Badges:** Use `MakeBadge::auto()` to generate detected local badges, or `MakeBadge::define()` to create a custom badge. Badge SVG files are written with the configured asset directory; a badge that fails to generate is skipped with its type and reason, so badge-generation exceptions are still skipped rather than aborting the run.
- **Migrations:** The migration trait `GeneratesPackageMigrations` clears the migrations directory before generation, ignores a failed generator call, and sets generated files to read-only (`0444`) after removing environment-specific `connection(...)` calls. Null configuration values are handled as "no connection" and the default connection is used. The system tables (`migrations`, `jobs`, `batches`, `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `password_reset_tokens`, `sessions`) are always included. In a workbench project, migrations are written to `workbench/database/migrations`.
- **Markdown:** Use `MarkdownAssembler` to combine Markdown files, badges, tables, and class documentation into a README.

