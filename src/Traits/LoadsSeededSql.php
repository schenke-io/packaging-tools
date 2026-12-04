<?php

namespace SchenkeIo\PackagingTools\Traits;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;

/**
 * Trait LoadsSeededSql
 *
 * This trait provides a convenient method for loading a pre-generated SQL
 * seed file into the database. It is particularly useful in testing
 * environments where speed is critical, and standard migrations/seeders
 * are too slow.
 *
 * This trait is designed for use within a Laravel testing context,
 * typically in conjunction with the DatabaseTransactions trait.
 * By loading a SQL dump, the database state can be quickly restored
 * to a known baseline without the overhead of executing individual
 * migration files and seeders. It only works on SQLite connections and
 * treats a schema that already contains any table as already loaded,
 * so the dump is applied at most once per database connection.
 *
 * @deprecated Use spatie/laravel-db-snapshots instead; will be removed in v0.6.0.
 */
trait LoadsSeededSql
{
    /**
     * Load the seeded SQL file into the database.
     *
     * This method bypasses RefreshDatabase and should be used with DatabaseTransactions.
     * It throws on non-SQLite connections, does nothing when the schema already
     * has tables, and does nothing when the SQL file does not exist.
     *
     * @deprecated Use spatie/laravel-db-snapshots instead; will be removed in v0.6.0.
     *
     * @param  string  $path  The relative path to the SQL file from the project root.
     *
     * @throws PackagingToolException When the default connection is not SQLite.
     */
    public function loadSeededSql(string $path = 'tests/Data/seeded.sql'): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw PackagingToolException::sqliteConnectionRequired($connection->getDriverName());
        }
        if ($connection->getSchemaBuilder()->getTableListing() !== []) {
            return; // schema already loaded
        }
        if (File::exists($path)) {
            DB::unprepared(File::get($path));
        }
    }
}
