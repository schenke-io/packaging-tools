<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use Pest\Factories\Attribute;
use Pest\TestSuite;
use PHPUnit\Framework\Attributes\Medium;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\ProjectContext;

it('informs about missing configuration during setup', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->with(Mockery::on(fn ($p) => str_ends_with($p, 'composer.json')))->andReturn(true);
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($p) => str_ends_with($p, 'composer.json')))->andReturn(json_encode([
        'name' => 'test/test',
        'require-dev' => ['phpstan/phpstan' => '*'],
    ]));

    $projectContext = new ProjectContext($filesystem, '.', 'src');

    // config file not found
    $filesystem->shouldReceive('exists')->with(Mockery::on(fn ($p) => str_ends_with($p, '.packaging-tools.neon')))->andReturn(false);

    Config::$silent = false;
    ob_start();
    Config::doConfiguration($projectContext, []);
    $output = ob_get_clean();
    Config::$silent = true;

    expect($output)->toContain("run 'composer pack-to config' to create a new configuration in '.packaging-tools.neon':")
        ->and($output)->toContain('analyse');
});

it('identifies discrepancies between composer.json and configuration', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->with(Mockery::on(fn ($p) => str_ends_with($p, 'composer.json')))->andReturn(true);
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($p) => str_ends_with($p, 'composer.json')))->andReturn(json_encode([
        'name' => 'test/test',
        'require-dev' => ['phpstan/phpstan' => '*'],
    ]));

    $projectContext = new ProjectContext($filesystem, '.', 'src');

    $filesystem->shouldReceive('exists')->with(Mockery::on(fn ($p) => str_ends_with($p, '.packaging-tools.neon')))->andReturn(true);
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($p) => str_ends_with($p, '.packaging-tools.neon')))->andReturn('analyse: false');

    Config::$silent = false;
    ob_start();
    Config::doConfiguration($projectContext, []);
    $output = ob_get_clean();
    Config::$silent = true;

    expect($output)->toContain("run 'composer pack-to config' to add these keys to '.packaging-tools.neon':")
        ->and($output)->toContain('analyse');
});

it('dispatches composer arguments or rejects them without changing project files', function (array $arguments, ?string $error, string $action) {
    $filesystem = new Filesystem;
    $directory = sys_get_temp_dir().'/packaging-tools-arguments-'.bin2hex(random_bytes(8));
    $packageRoot = dirname((new ReflectionClass(Config::class))->getFileName(), 3);
    $filesystem->makeDirectory($directory, 0755, true);
    $manifest = json_encode([
        'name' => 'fixture/example',
        'require-dev' => ['pestphp/pest' => '*'],
        'autoload' => ['psr-4' => ['SchenkeIo\\PackagingTools\\' => $packageRoot.'/src/']],
        'scripts' => ['pack-to' => 'SchenkeIo\\PackagingTools\\Setup::handle'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    $filesystem->put($directory.'/composer.json', $manifest);
    $filesystem->put($directory.'/phpstan.neon', "parameters:\n    level: 8\n");
    if ($action !== 'config') {
        $filesystem->put($directory.'/.packaging-tools.neon', "test: pest\n");
    }
    symlink($packageRoot.'/vendor', $directory.'/vendor');

    try {
        $process = proc_open(
            ['composer', '--no-plugins', '--no-interaction', 'pack-to', ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $directory,
            array_merge(getenv(), ['COMPOSER_HOME' => $directory.'/composer-home', 'COMPOSER_CACHE_DIR' => $directory.'/composer-cache'])
        );
        expect(is_resource($process))->toBeTrue();
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        if ($error !== null) {
            expect($exit)->not->toBe(0)
                ->and($output)->toContain($error)
                ->and($filesystem->get($directory.'/composer.json'))->toBe($manifest)
                ->and($filesystem->get($directory.'/.packaging-tools.neon'))->toBe("test: pest\n")
                ->and($filesystem->exists($directory.'/resources/md/svg'))->toBeFalse();
        } else {
            expect($exit)->toBe(0, $output);
            if ($action === 'status') {
                expect($output)->toContain('composer pack-to update')
                    ->and($filesystem->get($directory.'/composer.json'))->toBe($manifest)
                    ->and($filesystem->get($directory.'/.packaging-tools.neon'))->toBe("test: pest\n")
                    ->and($filesystem->exists($directory.'/resources/md/svg'))->toBeFalse();
            } elseif ($action === 'config') {
                expect($filesystem->exists($directory.'/.packaging-tools.neon'))->toBeTrue()
                    ->and($filesystem->get($directory.'/composer.json'))->toBe($manifest);
            } elseif ($action === 'update') {
                expect($filesystem->get($directory.'/composer.json'))->toContain('vendor/bin/pest')
                    ->and($filesystem->get($directory.'/.packaging-tools.neon'))->toBe("test: pest\n");
            } else {
                expect($filesystem->exists($directory.'/resources/md/svg/phpstan.svg'))->toBeTrue()
                    ->and($filesystem->get($directory.'/composer.json'))->toBe($manifest);
            }
        }
    } finally {
        unlink($directory.'/vendor');
        $filesystem->deleteDirectory($directory);
    }
})->with([
    [[], null, 'status'],
    [['config'], null, 'config'],
    [['update'], null, 'update'],
    [['badges'], null, 'badges'],
    [['unknown'], "unknown parameter 'unknown'", 'invalid'],
    [['unknown', 'update'], "unknown parameter 'unknown'", 'invalid'],
    [['update', 'unknown'], "unknown parameter 'unknown'", 'invalid'],
    [['config', 'config'], 'only one', 'invalid'],
    [['update', 'update'], 'only one', 'invalid'],
    [['badges', 'badges'], 'only one', 'invalid'],
    [['config', 'update'], 'only one', 'invalid'],
    [['update', 'badges'], 'only one', 'invalid'],
]);

// Composer subprocesses need PHPUnit's medium-test time limit.
if ($testCase = TestSuite::getInstance()->tests->get(__FILE__)) {
    $testCase->attributes[] = new Attribute(Medium::class, []);
}
