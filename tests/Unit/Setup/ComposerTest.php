<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use SchenkeIo\PackagingTools\Setup\Composer;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\ProjectContext;

it('can initialize Composer', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'scripts' => []]));

    $projectContext = new ProjectContext($filesystem);

    $composer = new Composer($projectContext);
    expect($composer->composer)->toHaveKey('scripts');
});

it('can save composer.json', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'scripts' => []]));
    $filesystem->shouldReceive('put')->once();

    $projectContext = new ProjectContext($filesystem);
    $composer = new Composer($projectContext);
    $composer->save();
});

it('preserves consumer-defined scripts when saving composer.json', function () {
    $customAdd = ['@php artisan custom:script'];
    $customMigrations = ['@php artisan package:migrations'];
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode([
        'name' => 'test/project',
        'scripts' => ['add' => $customAdd, 'migrations' => $customMigrations],
    ]));
    $filesystem->shouldReceive('put')->once()->with('/root/composer.json', Mockery::on(function ($content) use ($customAdd, $customMigrations) {
        $composer = json_decode($content, true);

        return ($composer['scripts']['add'] ?? null) === $customAdd
            && ($composer['scripts']['migrations'] ?? null) === $customMigrations;
    }));

    $projectContext = new ProjectContext($filesystem, '/root');
    $composer = new Composer($projectContext);
    $composer->composer['scripts']['test'] = 'vendor/bin/pest';
    $composer->save();

    expect($composer->composer['scripts']['add'])->toBe($customAdd)
        ->and($composer->composer['scripts']['migrations'])->toBe($customMigrations);
});

it('can find packages', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'name' => 'test/project',
                'require' => ['php' => '^8.2'],
                'require-dev' => ['pestphp/pest' => '^3.0'],
            ]);
        }

        return '';
    });

    $projectContext = new ProjectContext($filesystem);

    expect(Composer::packageFound('php', null, $projectContext))->toBeTrue()
        ->and(Composer::packageFound('pestphp/pest', null, $projectContext))->toBeTrue()
        ->and(Composer::packageFound('not/found', null, $projectContext))->toBeFalse()
        ->and(Composer::packageFound('php', 'require', $projectContext))->toBeTrue()
        ->and(Composer::packageFound('php', 'require-dev', $projectContext))->toBeFalse()
        ->and(Composer::packageFound('pestphp/pest', 'require-dev', $projectContext))->toBeTrue()
        ->and(Composer::packageFound('pestphp/pest', 'require', $projectContext))->toBeFalse();
});

it('uses mutable instance composer data for instance package lookups', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'require' => []]));

    $projectContext = new ProjectContext($filesystem);
    $composer = new Composer($projectContext);
    $composer->composer['require']['example/package'] = '^1.0';

    expect($composer->hasPackage('example/package'))->toBeTrue()
        ->and(Composer::packageFound('example/package', null, $projectContext))->toBeFalse();
});

it('detects tools from composer.json', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode([
        'require-dev' => [
            'pestphp/pest' => '^3.0',
            'laravel/pint' => '^1.0',
        ],
    ]));

    $projectContext = new ProjectContext($filesystem);
    $composer = new Composer($projectContext);
    $tools = $composer->getToolsFromComposer();

    expect($tools)->toHaveKey('test', 'pest')
        ->and($tools)->toHaveKey('pint', true)
        ->and($tools)->not->toHaveKey('analyse');
});

it('identifies pending scripts', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode(['scripts' => []]);
        }

        return '';
    });

    $projectContext = new ProjectContext($filesystem);
    $composer = new Composer($projectContext);
    $config = new Config(['test' => 'pest'], $projectContext);

    $pending = $composer->getPendingScripts($config);

    expect($pending)->toHaveKey('test')
        ->and($pending['test']['status'])->toBe('missing');
});

it('identifies discrepancies in existing scripts', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode(['scripts' => ['test' => 'old-command']]);
        }

        return '';
    });

    $projectContext = new ProjectContext($filesystem);
    $composer = new Composer($projectContext);
    $config = new Config(['test' => 'pest'], $projectContext);

    $pending = $composer->getPendingScripts($config);

    expect($pending)->toHaveKey('test')
        ->and($pending['test']['status'])->toBe('discrepancy');
});

it('compares managed strings and arrays strictly and ignores disabled or unrelated scripts', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode([
        'name' => 'test/project',
        'scripts' => [
            'test' => ['vendor/bin/phpunit'],
            'badges' => 'SchenkeIo\\PackagingTools\\Setup::badges',
            'pint' => 'custom pint',
            'unrelated' => 'custom',
        ],
    ]));
    $context = new ProjectContext($filesystem);
    $composer = new Composer($context);
    $pending = $composer->getPendingScripts(new Config(['test' => 'phpunit', 'badges' => true, 'pint' => false], $context));

    expect($pending['test'])->toBe(['expected' => 'vendor/bin/phpunit', 'status' => 'discrepancy'])
        ->and($pending['badges'])->toBe(['expected' => ['SchenkeIo\\PackagingTools\\Setup::badges'], 'status' => 'discrepancy'])
        ->and($pending)->not->toHaveKey('pint')
        ->and($pending)->not->toHaveKey('unrelated');
});

it('identifies missing or empty scripts as missing', function ($currentValue) {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) use ($currentValue) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode(['scripts' => ['test' => $currentValue]]);
        }

        return '';
    });

    $projectContext = new ProjectContext($filesystem);
    $composer = new Composer($projectContext);
    $config = new Config(['test' => 'pest'], $projectContext);

    $pending = $composer->getPendingScripts($config);

    expect($pending)->toHaveKey('test')
        ->and($pending['test']['status'])->toBe('missing');
})->with([
    [''],
    [[]],
    [false],
]);

it('identifies pending packages', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([]);
        }

        return '';
    });

    $projectContext = new ProjectContext($filesystem);
    $composer = new Composer($projectContext);
    $config = new Config(['test' => 'pest'], $projectContext);

    $pending = $composer->getPendingPackages($config);

    expect($pending)->toHaveKey('pestphp/pest')
        ->and($pending['pestphp/pest']['key'])->toBe('require-dev');
});
