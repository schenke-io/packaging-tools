<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\ProjectContext;

beforeEach(function () {
    $this->filesystem = Mockery::mock(Filesystem::class);
    $this->filesystem->shouldReceive('isDirectory')->andReturn(true);
    $this->filesystem->shouldReceive('exists')->with(Mockery::on(fn ($path) => str_ends_with($path, 'composer.json')))->andReturn(true);
    $this->filesystem->shouldReceive('get')->with(Mockery::on(fn ($path) => str_ends_with($path, 'composer.json')))->andReturn(json_encode(['name' => 'test/project']));
    $this->projectContext = new ProjectContext($this->filesystem);
});

it('handles Neon::decode exception in writeConfig', function () {
    $configPath = $this->projectContext->fullPath('.packaging-tools.neon');
    // The constructor sees no config; writeConfig sees the file created afterwards.
    $this->filesystem->shouldReceive('exists')->with($configPath)->andReturn(false, true);

    // Config constructor with empty data and no file
    $config = new Config(null, $this->projectContext);

    // Now make the file exist but be invalid for writeConfig
    $this->filesystem->shouldReceive('get')->with($configPath)->andReturn('invalid neon: [');
    $this->filesystem->shouldReceive('put')->andReturn(true);

    // We expect it to not crash because of the try-catch
    $config->writeConfig($this->projectContext);
    expect(true)->toBeTrue();
});

it('handles scalar data after decoding in writeConfig', function () {
    $configPath = $this->projectContext->fullPath('.packaging-tools.neon');
    // The constructor sees no config; writeConfig sees the file created afterwards.
    $this->filesystem->shouldReceive('exists')->with($configPath)->andReturn(false, true);

    // Config constructor with empty data and no file
    $config = new Config(null, $this->projectContext);

    // Now make the file exist but return a scalar
    $this->filesystem->shouldReceive('get')->with($configPath)->andReturn('some scalar');
    $this->filesystem->shouldReceive('put')->andReturn(true);

    $config->writeConfig($this->projectContext);
    expect(true)->toBeTrue();
});

it('returns null asset directory when the config file cannot be decoded', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($path) => str_ends_with($path, 'composer.json')))
        ->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($path) => str_ends_with($path, '.packaging-tools.neon')))
        ->andReturn('invalid neon: [');
    $projectContext = new ProjectContext($filesystem);

    expect(Config::readAssetDirectory($projectContext))->toBeNull();
});

it('throws a config error when an invalid sql-cache value is written during an update', function () {
    Config::$silent = true;
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($path) => str_ends_with($path, 'composer.json')))
        ->andReturn(json_encode(['name' => 'test/project', 'require-dev' => ['laravel/pint' => '*']]));
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($path) => str_ends_with($path, '.packaging-tools.neon')))
        ->andReturn('test: pest');
    $filesystem->shouldReceive('put')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);
    $config = new Config(['test' => 'pest'], $projectContext);

    $config->writeConfig($projectContext, ['sql-cache' => ['invalid']]);
})->throws(PackagingToolException::class);
