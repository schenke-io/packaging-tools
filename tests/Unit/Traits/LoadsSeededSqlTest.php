<?php

pest()->group('unit');
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;
use SchenkeIo\PackagingTools\Traits\LoadsSeededSql;

class TraitUser
{
    use LoadsSeededSql;
}

afterEach(function () {
    Mockery::close();
    Facade::clearResolvedInstances();
});

function mockSeededSqlConnection(string $driver, array $tables = []): void
{
    $schema = Mockery::mock(Builder::class);
    $schema->shouldReceive('getTableListing')->andReturn($tables);

    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->andReturn($driver);
    $connection->shouldReceive('getSchemaBuilder')->andReturn($schema);

    DB::shouldReceive('connection')->andReturn($connection);
}

describe('LoadsSeededSql Trait', function () {
    it('attempts to load the SQL file if it exists', function () {
        mockSeededSqlConnection('sqlite');
        File::shouldReceive('exists')->with('tests/Data/seeded.sql')->andReturn(true);
        File::shouldReceive('get')->with('tests/Data/seeded.sql')->andReturn('SQL CONTENT');
        DB::shouldReceive('unprepared')->with('SQL CONTENT')->once();

        $user = new TraitUser;
        $user->loadSeededSql();
    });

    it('does nothing if the SQL file does not exist', function () {
        mockSeededSqlConnection('sqlite');
        File::shouldReceive('exists')->with('tests/Data/seeded.sql')->andReturn(false);
        DB::shouldReceive('unprepared')->never();

        $user = new TraitUser;
        $user->loadSeededSql();
        expect(true)->toBeTrue();
    });

    it('does nothing if the schema already has tables', function () {
        mockSeededSqlConnection('sqlite', ['main.users']);
        File::shouldReceive('exists')->never();
        DB::shouldReceive('unprepared')->never();

        $user = new TraitUser;
        $user->loadSeededSql();
        expect(true)->toBeTrue();
    });

    it('throws on a non-SQLite connection', function () {
        mockSeededSqlConnection('mysql');
        File::shouldReceive('exists')->never();
        DB::shouldReceive('unprepared')->never();

        $user = new TraitUser;
        expect(fn () => $user->loadSeededSql())
            ->toThrow(PackagingToolException::class, 'loadSeededSql() only supports SQLite connections, got: mysql');
    });

    it('loads the SQL once on SQLite with an empty schema and an existing file', function () {
        mockSeededSqlConnection('sqlite', []);
        File::shouldReceive('exists')->with('tests/Data/custom.sql')->once()->andReturn(true);
        File::shouldReceive('get')->with('tests/Data/custom.sql')->once()->andReturn('SQL CONTENT');
        DB::shouldReceive('unprepared')->with('SQL CONTENT')->once();

        $user = new TraitUser;
        $user->loadSeededSql('tests/Data/custom.sql');
        expect(true)->toBeTrue();
    });
});
