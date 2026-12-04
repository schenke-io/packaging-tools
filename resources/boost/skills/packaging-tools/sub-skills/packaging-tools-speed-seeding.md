---
name: packaging-tools-speed-seeding
type: Agent Skill
title: packaging-tools-speed-seeding
description: (deprecated) Speed up tests by loading a pre-generated SQL dump instead of running migrations
timestamp: 2026-12-05
---

# Speed Seeding

> **Deprecated:** the sql-cache key, SqlCache and LoadsSeededSql will be removed in v0.6.0. Use [spatie/laravel-db-snapshots](https://github.com/spatie/laravel-db-snapshots) instead.

## Purpose
Optimize test suite execution time by loading a pre-generated SQL dump instead of re-running migrations and seeders for every test run.

## When to Use
Use in test suites where running full migrations and seeders on every test is too slow. Load a pre-generated SQL dump once per test run instead.

This is a companion to the `sql-cache` configuration key, which generates the dump.

## How it works

1. **Generate the dump** — with `sql-cache: true` in `.packaging-tools.neon`, `composer pack-to update` adds a `sql-cache` script (`SqlCache::dump`) to `composer.json`; running `composer sql-cache` then dumps the current SQLite DB to `tests/Data/seeded.sql` (configurable path).
2. **Load in tests** — the `LoadsSeededSql` trait loads that dump on first access, detected by checking if any table exists.

## Usage

```php
use SchenkeIo\PackagingTools\Traits\LoadsSeededSql;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MyFeatureTest extends TestCase
{
    use DatabaseTransactions;  // wrap each test in a transaction — do NOT use RefreshDatabase
    use LoadsSeededSql;

    public function setUp(): void
    {
        parent::setUp();
        $this->loadSeededSql();           // default: tests/Data/seeded.sql
        // $this->loadSeededSql('tests/Data/custom.sql');   // custom path
    }
}
```

`loadSeededSql()` is a no-op if any table already exists in the current connection, so it is safe to call in every test without redundant reloads.

## Generating the SQL dump

In `.packaging-tools.neon`:

```neon
sql-cache: true            # dumps to tests/Data/seeded.sql
# sql-cache: tests/Data/custom.sql   # custom path
# sql-cache: null          # disabled
```

Then run `composer pack-to update` once to add the `sql-cache` script, and `composer sql-cache` whenever you need a fresh dump.

`@sql-cache` itself only dumps the existing database; it does not run migrations or seeders. To migrate, seed and dump in one step, add your own script to `composer.json` that runs the migrations/seeders first and then calls `@sql-cache`:

```json
"scripts": {
    "seed": [
        "@php artisan migrate:fresh --seed",
        "@sql-cache"
    ]
}
```

## Important

- Use `DatabaseTransactions`, **not** `RefreshDatabase`. `RefreshDatabase` re-runs migrations and undoes the seeded state.
- The SQL file must be committed to the repository so CI can load it without running seeders.
- Regenerate the dump whenever your schema or seed data changes.

## Migrating to spatie/laravel-db-snapshots

Install the package as a dev dependency:

```bash
composer require --dev spatie/laravel-db-snapshots
```

Create a snapshot of the migrated and seeded database once:

```bash
php artisan migrate:fresh --seed
php artisan snapshot:create seeded
```

Load it again with `php artisan snapshot:load seeded`, or load it in your test setup instead of calling `loadSeededSql()`:

```php
use Illuminate\Support\Facades\Artisan;

Artisan::call('snapshot:load', ['name' => 'seeded', '--force' => true]);
```

Then remove the `sql-cache` key from `.packaging-tools.neon` and the `LoadsSeededSql` trait from your tests.

## Works well with

Smoke-test all GET routes, including Folio pages, in one test with `spatie/pest-plugin-route-testing`:

```php
use function Spatie\RouteTesting\routeTesting;

routeTesting('all folio pages')
    ->bind('post', fn () => Post::first())
    ->assertSuccessful();
```

Smoke-test JavaScript-heavy pages with `pestphp/pest-plugin-browser`:

```php
visit(['/', '/dashboard', '/profile'])->assertNoSmoke();
```

- `./vendor/bin/pest --parallel` runs the suite in several worker processes; use `ParallelTesting::setUpProcess()` to load the snapshot once per worker instead of once per test.
- `./vendor/bin/pest --profile` lists the slowest tests, so you know where seeding time is actually spent.
