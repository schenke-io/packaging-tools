<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use SchenkeIo\PackagingTools\Enums\SetupMessages;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\ProjectContext;
use SchenkeIo\PackagingTools\Setup\SqlCache;

describe('SqlCache', function () {
    it('does nothing if sql-cache is disabled', function () {
        $filesystem = Mockery::mock(Filesystem::class);
        $filesystem->shouldReceive('isDirectory')->with('.')->andReturn(true);
        $filesystem->shouldReceive('exists')->with('./composer.json')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./composer.json')->andReturn(json_encode(['name' => 'test/test', 'type' => 'library']));
        $filesystem->shouldReceive('exists')->with('./.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./.packaging-tools.neon')->andReturn('sql-cache: false');
        $projectContext = new ProjectContext($filesystem, '.', 'src');

        $messages = [];
        Config::$outputHandler = function ($message, ...$args) use (&$messages) {
            $messages[] = $message;
        };

        SqlCache::dump(null, $projectContext);

        expect($messages)->toBeEmpty();
        Config::$outputHandler = null;
    });

    it('does nothing if sql-cache is missing from config', function () {
        $filesystem = Mockery::mock(Filesystem::class);
        $filesystem->shouldReceive('isDirectory')->with('.')->andReturn(true);
        $filesystem->shouldReceive('exists')->with('./composer.json')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./composer.json')->andReturn(json_encode(['name' => 'test/test', 'type' => 'library']));
        $filesystem->shouldReceive('exists')->with('./.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./.packaging-tools.neon')->andReturn('pint: true');
        $projectContext = new ProjectContext($filesystem, '.', 'src');

        $messages = [];
        Config::$outputHandler = function ($message, ...$args) use (&$messages) {
            $messages[] = $message;
        };

        SqlCache::dump(null, $projectContext);

        expect($messages)->toBeEmpty();
        Config::$outputHandler = null;
    });

    it('creates a dump if sql-cache is enabled', function () {
        $filesystem = Mockery::mock(Filesystem::class);

        $filesystem->shouldReceive('isDirectory')->andReturn(true);
        $filesystem->shouldReceive('exists')->with('./composer.json')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./composer.json')->andReturn(json_encode(['name' => 'test/test', 'type' => 'library']));

        /** @var ProjectContext $projectContext */
        $projectContext = Mockery::mock(ProjectContext::class, [$filesystem, '.', 'src'])->makePartial();
        $projectContext->filesystem = $filesystem;
        $projectContext->projectRoot = '.';

        $filesystem->shouldReceive('exists')->with('./.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./.packaging-tools.neon')->andReturn('sql-cache: true');

        $projectContext->shouldReceive('fullPath')->with('tests/Data/seeded.sql')->andReturn('./tests/Data/seeded.sql');
        $projectContext->shouldReceive('getEnv')->with('DB_DATABASE')->andReturn('database/database.sqlite');

        $filesystem->shouldReceive('isAbsolute')->with('database/database.sqlite')->andReturn(false);
        $projectContext->shouldReceive('fullPath')->with('database/database.sqlite')->andReturn('./database/database.sqlite');
        $filesystem->shouldReceive('exists')->with('./database/database.sqlite')->andReturn(true);

        $filesystem->shouldReceive('isDirectory')->with('./tests/Data')->andReturn(true);

        $projectContext->shouldReceive('runProcess')->once()->andReturn(true);

        $outputCalled = false;
        $deprecatedCalled = false;
        Config::$outputHandler = function ($message, ...$args) use (&$outputCalled, &$deprecatedCalled) {
            if ($message === SetupMessages::sqlCacheDumped && $args[0] === 'tests/Data/seeded.sql') {
                $outputCalled = true;
            }
            if ($message === SetupMessages::sqlCacheDeprecated) {
                $deprecatedCalled = true;
            }
        };

        SqlCache::dump(null, $projectContext);

        expect($outputCalled)->toBeTrue()
            ->and($deprecatedCalled)->toBeTrue()
            ->and(SetupMessages::sqlCacheDeprecated->value)->toContain('v0.6.0');
        Config::$outputHandler = null;
    });

    it('reports a failed dump command', function () {
        $filesystem = Mockery::mock(Filesystem::class);

        $filesystem->shouldReceive('exists')->with('./composer.json')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./composer.json')->andReturn(json_encode(['name' => 'test/test', 'type' => 'library']));
        $filesystem->shouldReceive('isDirectory')->with('.')->andReturn(true);

        /** @var ProjectContext $projectContext */
        $projectContext = Mockery::mock(ProjectContext::class, [$filesystem, '.', 'src'])->makePartial();
        $projectContext->filesystem = $filesystem;
        $projectContext->projectRoot = '.';

        $filesystem->shouldReceive('exists')->with('./.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./.packaging-tools.neon')->andReturn('sql-cache: true');

        $projectContext->shouldReceive('fullPath')->with('tests/Data/seeded.sql')->andReturn('./tests/Data/seeded.sql');
        $projectContext->shouldReceive('getEnv')->with('DB_DATABASE')->andReturn('database/database.sqlite');
        $projectContext->shouldReceive('fullPath')->with('database/database.sqlite')->andReturn('./database/database.sqlite');
        $filesystem->shouldReceive('exists')->with('./database/database.sqlite')->andReturn(true);
        $filesystem->shouldReceive('isDirectory')->with('./tests/Data')->andReturn(true);

        $projectContext->shouldReceive('runProcess')->once()->andReturn(false);

        $messages = [];
        $failedCommand = null;
        Config::$outputHandler = function ($message, ...$args) use (&$messages, &$failedCommand) {
            $messages[] = $message;
            if ($message === SetupMessages::commandFailed) {
                $failedCommand = $args[0];
            }
        };

        SqlCache::dump(null, $projectContext);

        expect($messages)->toContain(SetupMessages::commandFailed)
            ->and($messages)->not->toContain(SetupMessages::sqlCacheDumped)
            ->and($failedCommand)->toContain('sqlite3');
        Config::$outputHandler = null;
    });

    it('does nothing if no database file is found', function () {
        $filesystem = Mockery::mock(Filesystem::class);

        $filesystem->shouldReceive('exists')->with('./composer.json')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./composer.json')->andReturn(json_encode(['name' => 'test/test', 'type' => 'library']));
        $filesystem->shouldReceive('isDirectory')->with('.')->andReturn(true);

        /** @var ProjectContext $projectContext */
        $projectContext = Mockery::mock(ProjectContext::class, [$filesystem, '.', 'src'])->makePartial();
        $projectContext->filesystem = $filesystem;
        $projectContext->projectRoot = '.';

        $filesystem->shouldReceive('exists')->with('./.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./.packaging-tools.neon')->andReturn('sql-cache: true');

        $projectContext->shouldReceive('getEnv')->with('DB_DATABASE')->andReturn(null);
        $filesystem->shouldReceive('exists')->with('./database/database.sqlite')->andReturn(false);
        $filesystem->shouldReceive('exists')->with('./workbench/database/database.sqlite')->andReturn(false);

        $projectContext->shouldNotReceive('runProcess');

        $noDatabaseArgs = null;
        Config::$outputHandler = function ($message, ...$args) use (&$noDatabaseArgs) {
            if ($message === SetupMessages::sqlCacheNoDatabase) {
                $noDatabaseArgs = $args;
            }
        };

        SqlCache::dump(null, $projectContext);

        expect($noDatabaseArgs)->toBe(['database/database.sqlite, workbench/database/database.sqlite']);
        Config::$outputHandler = null;
    });

    it('creates the directory if it does not exist', function () {
        $filesystem = Mockery::mock(Filesystem::class);

        $filesystem->shouldReceive('exists')->with('./composer.json')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./composer.json')->andReturn(json_encode(['name' => 'test/test', 'type' => 'library']));
        $filesystem->shouldReceive('isDirectory')->with('.')->andReturn(true);

        /** @var ProjectContext $projectContext */
        $projectContext = Mockery::mock(ProjectContext::class, [$filesystem, '.', 'src'])->makePartial();
        $projectContext->filesystem = $filesystem;
        $projectContext->projectRoot = '.';

        $filesystem->shouldReceive('exists')->with('./.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./.packaging-tools.neon')->andReturn('sql-cache: true');

        $projectContext->shouldReceive('fullPath')->with('tests/Data/seeded.sql')->andReturn('./tests/Data/seeded.sql');
        $projectContext->shouldReceive('getEnv')->with('DB_DATABASE')->andReturn('database/database.sqlite');
        $filesystem->shouldReceive('isAbsolute')->with('database/database.sqlite')->andReturn(false);
        $projectContext->shouldReceive('fullPath')->with('database/database.sqlite')->andReturn('./database/database.sqlite');
        $filesystem->shouldReceive('exists')->with('./database/database.sqlite')->andReturn(true);

        $filesystem->shouldReceive('isDirectory')->with('./tests/Data')->andReturn(false);
        $filesystem->shouldReceive('makeDirectory')->with('./tests/Data', 0755, true)->once();

        $projectContext->shouldReceive('runProcess')->once()->andReturn(true);

        Config::$outputHandler = function () {};

        SqlCache::dump(null, $projectContext);

        expect(true)->toBeTrue();
        Config::$outputHandler = null;
    });

    it('uses a custom path if sql-cache is a string', function () {
        $filesystem = Mockery::mock(Filesystem::class);

        $filesystem->shouldReceive('exists')->with('./composer.json')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./composer.json')->andReturn(json_encode(['name' => 'test/test', 'type' => 'library']));
        $filesystem->shouldReceive('isDirectory')->with('.')->andReturn(true);

        /** @var ProjectContext $projectContext */
        $projectContext = Mockery::mock(ProjectContext::class, [$filesystem, '.', 'src'])->makePartial();
        $projectContext->filesystem = $filesystem;
        $projectContext->projectRoot = '.';

        $filesystem->shouldReceive('exists')->with('./.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with('./.packaging-tools.neon')->andReturn('sql-cache: custom/path.sql');

        $projectContext->shouldReceive('fullPath')->with('custom/path.sql')->andReturn('./custom/path.sql');
        $projectContext->shouldReceive('getEnv')->with('DB_DATABASE')->andReturn('database/database.sqlite');
        $filesystem->shouldReceive('isAbsolute')->with('database/database.sqlite')->andReturn(false);
        $projectContext->shouldReceive('fullPath')->with('database/database.sqlite')->andReturn('./database/database.sqlite');
        $filesystem->shouldReceive('exists')->with('./database/database.sqlite')->andReturn(true);

        $filesystem->shouldReceive('isDirectory')->with('./custom')->andReturn(true);

        $projectContext->shouldReceive('runProcess')->once()->andReturn(true);

        $outputCalled = false;
        Config::$outputHandler = function ($message, ...$args) use (&$outputCalled) {
            if ($message === SetupMessages::sqlCacheDumped && $args[0] === 'custom/path.sql') {
                $outputCalled = true;
            }
        };

        SqlCache::dump(null, $projectContext);

        expect($outputCalled)->toBeTrue();
        Config::$outputHandler = null;
    });
});
