<?php

namespace SchenkeIo\PackagingTools\Tests\Unit\Setup\Definitions;

pest()->group('unit');

use Nette\Schema\Schema;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\Definitions\MigrationsDefinition;
use SchenkeIo\PackagingTools\Setup\ProjectContext;
use SchenkeIo\PackagingTools\Setup\Requirements;

test('schema returns a Schema object', function () {
    $definition = new MigrationsDefinition;
    expect($definition->schema())->toBeInstanceOf(Schema::class);
});

test('explainConfig returns a string', function () {
    $definition = new MigrationsDefinition;
    expect($definition->explainConfig())->toBeString();
});

describe('packages', function () {
    test('returns empty Requirements if migrations is disabled', function () {
        $definition = new MigrationsDefinition;
        $config = new Config(['migrations' => null], new ProjectContext);
        expect($definition->packages($config))->toBeInstanceOf(Requirements::class);
        expect($definition->packages($config)->devPackages())->toBeEmpty();
    });

    test('returns empty Requirements even if migrations is enabled', function () {
        $definition = new MigrationsDefinition;
        $config = new Config(['migrations' => 'mysql'], new ProjectContext);
        $requirements = $definition->packages($config);
        expect($requirements)->toBeInstanceOf(Requirements::class);
        expect($requirements->devPackages())->toBeEmpty();
    });
});

describe('commands', function () {
    test('returns empty array if migrations is disabled', function () {
        $definition = new MigrationsDefinition;
        $config = new Config(['migrations' => null], new ProjectContext);
        expect($definition->commands($config))->toBeArray()->toBeEmpty();
    });

    test('returns one failing command for enabled migrations without invoking Artisan or the cleaner', function (string $migrationConfig) {
        $definition = new MigrationsDefinition;
        $config = new Config(['migrations' => $migrationConfig], new ProjectContext);
        $commands = $definition->commands($config);

        expect($commands)->toBeArray()->toHaveCount(1);
        expect($commands[0])->toContain('exit(1)')->toContain('unsupported')
            ->not->toContain('artisan')
            ->not->toContain('MigrationCleaner');
    })->with([
        ['mysql'],
        ['mysql:*'],
        ['mysql:users,posts'],
    ]);

    test('exits nonzero with a clear migration failure message', function () {
        $definition = new MigrationsDefinition;
        $config = new Config(['migrations' => 'mysql'], new ProjectContext);
        $command = str_replace('@php', escapeshellarg(PHP_BINARY), $definition->commands($config)[0]);
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            sys_get_temp_dir()
        );

        expect(is_resource($process))->toBeTrue();
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        expect($exitCode)->not->toBe(0)
            ->and($stderr)->toContain('unsupported')
            ->and($stdout)->toBe('');
    });

    test('reaches null branch if task name is different', function () {
        $definition = new MigrationsDefinition('pint');
        $config = new Config(['pint' => true, 'migrations' => null], new ProjectContext);
        expect($definition->commands($config))->toBe([]);
    });

});

test('explainTask returns a string', function () {
    $definition = new MigrationsDefinition;
    expect($definition->explainTask())->toBeString();
});
