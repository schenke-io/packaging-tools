---
name: packaging-tools-imported-migrations
type: Agent Skill
title: packaging-tools-imported-migrations
description: Understand the safe generated migration-script behavior and the separate trait-based workflow
timestamp: 2026-06-29
---

# Database Migrations

## Purpose
Understand the package's migration-script behavior and the separate trait-based migration workflow.

## When to Use
Use when reviewing migration configuration or when choosing whether to invoke the separate trait-based generation path. The generated Composer migration script is intentionally fail-closed.

The trait-based generation path requires `kitloong/laravel-migrations-generator` to be installed (not included by default). The generated Composer script does not invoke that package.

## Quick start

```bash
composer migrations
```

When migrations are enabled, the generated `composer migrations` script exits with an error explaining that Composer-script migration generation is unsupported. It does not run Artisan, generate migrations, or delete existing migration files. Resolve migration changes manually after reviewing the project's migration state.

## Configuration (`.packaging-tools.neon`)

```neon
migrations: mysql:*
```

Format: `connection:tables` — `*` selects automatic table detection for the separate trait-based path. Any non-null value enables the generated Composer script's explicit failure.

Examples:
- `mysql:*` — enable the fail-closed Composer script; the trait path uses the `mysql` connection and detects tables
- `sqlite:users,posts` — enable the fail-closed Composer script; the trait path uses only those tables
- `null` — disable the generated Composer script; the trait still runs, using the default connection, detected model tables and the system tables

## Process

1. If `migrations` is `null`, the generated Composer script is disabled.
2. If migrations are enabled, the generated Composer script writes an error to standard error and exits nonzero before invoking Artisan or the migration cleaner.
3. Existing consumer-defined `migrations` scripts are not replaced automatically. Resolve any reported script discrepancy manually.

## Workbench support

For trait-based generation, if `workbench/database/migrations` exists, it is used as the output path instead of `database/migrations`. The separate `GeneratesPackageMigrations` trait can still be used inside an Artisan command; unlike the generated Composer script, it clears the configured migration directory before calling the generator and cleaning generated files. Review and back up those migrations before using the trait. The trait behaves as follows:

- It clears the configured migration directory before generating, removing the previous generated files.
- It ignores the result of the generator call: a failed `migrate:generate` does not raise an error or stop the run, so check the command output and the generated files yourself.
- After cleaning, the generated migration files are set to read-only (`0444`).
- The table list always includes Laravel system tables (for example `migrations`, `jobs`, `batches`), merged with the configured or detected model tables.

## Using the trait in an Artisan command

```php
use SchenkeIo\PackagingTools\Traits\GeneratesPackageMigrations;
use Illuminate\Console\Command;

class MyMigrationCommand extends Command
{
    use GeneratesPackageMigrations;

    public function handle(): void
    {
        $this->generatePackageMigrations();
    }
}
```

The trait must be used inside a class that extends `Illuminate\Console\Command` (it calls `$this->call()`). It reads `.packaging-tools.neon` automatically and performs its own generation process, which clears the configured migration directory before generation; it is not the generated `composer migrations` script.
