<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\ProjectContext;

it('displays "add" for missing scripts', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'name' => 'test/project',
                'scripts' => [],
            ]);
        }
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return "pint: true\ntest: ''";
        }

        return '';
    });

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext, []);
    Config::$silent = true;
    $output = ob_get_clean();

    expect($output)->toContain('add script pint');
});

it('reports replacement of different scripts', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'name' => 'test/project',
                'require-dev' => [
                    'laravel/pint' => '^1.0',
                ],
                'scripts' => [
                    'pint' => 'something else',
                ],
            ]);
        }
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return "pint: true\ntest: ''";
        }

        return '';
    });

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext, []);
    Config::$silent = true;
    $output = ob_get_clean();

    expect($output)->not->toContain('differs from recommendations')
        ->and($output)->toContain('replace script pint')
        ->and($output)->not->toContain('Everything is up to date.');
});

it('reports all managed differences without writing', function () {
    $root = '/consumer/package';
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->with($root.'/composer.json')->andReturn(json_encode([
        'name' => 'consumer/package',
        'require-dev' => ['pestphp/pest' => '*', 'phpunit/phpunit' => '*', 'laravel/pint' => '*'],
        'scripts' => [
            'test' => 'vendor/bin/pest',
            'badges' => ['SchenkeIo\\PackagingTools\\Setup\\Config::doConfiguration(null, ["badges"])'],
            'migrations' => ['old migration command'],
            'pint' => 'custom disabled pint',
            'custom' => 'custom command',
        ],
    ]));
    $filesystem->shouldReceive('get')->with($root.'/.packaging-tools.neon')->andReturn("test: phpunit\nbadges: true\nmigrations: 'sqlite:*'\npint: false\nquick: [test]\n");
    $filesystem->shouldNotReceive('put');

    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };
    try {
        Config::doConfiguration(new ProjectContext($filesystem, $root), []);
    } finally {
        Config::$outputHandler = null;
    }

    $output = implode("\n", $messages);
    expect($output)->toContain('replace script test')
        ->toContain('replace script badges')
        ->toContain('preserve differing script migrations')
        ->toContain('add script quick')
        ->not->toContain('script pint')
        ->not->toContain('script custom')
        ->not->toContain('Everything is up to date.');
});

it('reports script differences even when configuration has not been created', function () {
    $root = '/consumer/package';
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->with($root.'/composer.json')->andReturn(true);
    $filesystem->shouldReceive('exists')->with($root.'/.packaging-tools.neon')->andReturn(false);
    $filesystem->shouldReceive('get')->with($root.'/composer.json')->andReturn(json_encode([
        'name' => 'consumer/package',
        'require-dev' => ['pestphp/pest' => '*'],
        'scripts' => ['test' => 'old test command'],
    ]));
    $filesystem->shouldNotReceive('put');
    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };
    try {
        Config::doConfiguration(new ProjectContext($filesystem, $root), []);
    } finally {
        Config::$outputHandler = null;
    }

    $output = implode("\n", $messages);
    expect($output)->toContain('to create a new configuration')
        ->toContain('replace script test')
        ->not->toContain('Everything is up to date.');
});
