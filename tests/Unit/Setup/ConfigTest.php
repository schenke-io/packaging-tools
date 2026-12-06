<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use Nette\Neon\Neon;
use Nette\Schema\Expect;
use Nette\Schema\Schema;
use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;
use SchenkeIo\PackagingTools\Setup\Composer;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\Definitions\BaseDefinition;
use SchenkeIo\PackagingTools\Setup\ProjectContext;
use SchenkeIo\PackagingTools\Setup\Requirements;

it('Config throws exception on invalid neon', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']), 'invalid: neon: content:');
    $projectContext = new ProjectContext($filesystem);

    new Config(null, $projectContext);
})->throws(Exception::class, "Invalid configuration file '.packaging-tools.neon'");

it('Config throws exception on schema violation', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']), 'unknownKey: true');
    $projectContext = new ProjectContext($filesystem);

    new Config(null, $projectContext);
})->throws(Exception::class, "Configuration error in '.packaging-tools.neon'");

it('does not load packaging configuration from the parent directory', function () {
    $projectRoot = '/consumer/package';
    $composerPath = $projectRoot.'/composer.json';
    $configPath = $projectRoot.'/.packaging-tools.neon';
    $parentConfigPath = dirname($projectRoot).'/.packaging-tools.neon';
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->with($projectRoot)->andReturn(true);
    $filesystem->shouldReceive('exists')->with($composerPath)->andReturn(true);
    $filesystem->shouldReceive('get')->with($composerPath)->andReturn(json_encode(['name' => 'consumer/package']));
    $filesystem->shouldReceive('exists')->with($configPath)->andReturn(false);
    $filesystem->shouldNotReceive('exists')->with($parentConfigPath);

    $config = new Config(null, new ProjectContext($filesystem, $projectRoot));

    expect($config->configFound)->toBeFalse();
});

it('loads existing explicit legacy markdown configuration', function () {
    $projectRoot = '/consumer/package';
    $composerPath = $projectRoot.'/composer.json';
    $configPath = $projectRoot.'/.packaging-tools.neon';
    $legacyCommand = 'SchenkeIo\\PackagingTools\\Workbench\\MakeMarkdown::run';
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->with($projectRoot)->andReturn(true);
    $filesystem->shouldReceive('exists')->with($composerPath)->andReturn(true);
    $filesystem->shouldReceive('get')->with($composerPath)->andReturn(json_encode(['name' => 'consumer/package']));
    $filesystem->shouldReceive('exists')->with($configPath)->andReturn(true);
    $filesystem->shouldReceive('get')->with($configPath)->andReturn(Neon::encode(['markdown' => $legacyCommand], true));

    $config = new Config(null, new ProjectContext($filesystem, $projectRoot));

    expect($config->config->markdown)->toBe($legacyCommand);
});

it('warns once and ignores a retired sql-cache key in file and array configurations', function ($source, $value) {
    $root = '/consumer/package';
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->with($root.'/composer.json')->andReturn(true);
    $filesystem->shouldReceive('get')->with($root.'/composer.json')->andReturn(json_encode(['name' => 'consumer/package']));
    if ($source === 'file') {
        $filesystem->shouldReceive('exists')->with($root.'/.packaging-tools.neon')->andReturn(true);
        $filesystem->shouldReceive('get')->with($root.'/.packaging-tools.neon')->andReturn(Neon::encode(['sql-cache' => $value], true));
    }
    $filesystem->shouldNotReceive('put');
    $context = Mockery::mock(ProjectContext::class, [$filesystem, $root])->makePartial();
    $context->shouldNotReceive('runProcess');
    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };

    try {
        $config = new Config($source === 'file' ? null : ['sql-cache' => $value], $context);
        $pending = (new Composer($context))->getPendingScripts($config);
    } finally {
        Config::$outputHandler = null;
    }

    expect($messages)->toHaveCount(1)
        ->and($messages[0])->toContain('sql-cache', 'remove', 'Composer script', '@sql-cache', 'trait')
        ->and($config->config)->not->toHaveProperty('sql-cache')
        ->and($config->taskRegistry->getTask('sql-cache'))->toBeNull()
        ->and($pending)->not->toHaveKey('sql-cache');
})->with([
    ['file', null], ['file', true], ['file', false], ['file', 'cache/data.sql'],
    ['array', null], ['array', true], ['array', false], ['array', 'cache/data.sql'],
]);

it('ignores a retired sql-cache key when merging configuration', function () {
    $root = '/consumer/package';
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->with($root.'/composer.json')->andReturn(json_encode([
        'name' => 'consumer/package', 'require-dev' => ['phpstan/phpstan' => '*'],
    ]));
    $filesystem->shouldReceive('get')->with($root.'/.packaging-tools.neon')->andReturn("sql-cache: true\n");
    $written = null;
    $filesystem->shouldReceive('put')->once()->with($root.'/.packaging-tools.neon', Mockery::type('string'))
        ->andReturnUsing(function ($path, $contents) use (&$written) {
            $written = $contents;

            return true;
        });
    $context = new ProjectContext($filesystem, $root);
    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };

    try {
        $config = new Config(null, $context);
        $config->writeConfig($context);
    } finally {
        Config::$outputHandler = null;
    }

    expect($written)->not->toContain('sql-cache')
        ->and(array_values(array_filter($messages, fn ($message) => str_contains($message, '@sql-cache'))))->toHaveCount(1);
});

it('preserves obsolete consumer scripts without generating or executing the retired task during update', function () {
    $root = '/consumer/package';
    $scripts = ['sql-cache' => 'legacy-command', 'quick' => ['@sql-cache']];
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->with($root.'/composer.json')->andReturn(json_encode([
        'name' => 'consumer/package', 'scripts' => $scripts, 'require-dev' => ['laravel/pint' => '*'],
    ]));
    $filesystem->shouldReceive('get')->with($root.'/.packaging-tools.neon')->andReturn("sql-cache: true\npint: true\ntest: ''\n");
    $saved = null;
    $filesystem->shouldReceive('put')->once()->with($root.'/composer.json', Mockery::type('string'))
        ->andReturnUsing(function ($path, $contents) use (&$saved) {
            $saved = json_decode($contents, true);

            return true;
        });
    $context = Mockery::mock(ProjectContext::class, [$filesystem, $root])->makePartial();
    $context->shouldNotReceive('runProcess');
    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };

    try {
        Config::doConfiguration($context, ['update']);
    } finally {
        Config::$outputHandler = null;
    }

    expect($saved['scripts']['sql-cache'])->toBe($scripts['sql-cache'])
        ->and($saved['scripts']['quick'])->toBe($scripts['quick'])
        ->and($saved['scripts'])->toHaveKey('pint')
        ->and(array_values(array_filter($messages, fn ($message) => str_contains($message, '@sql-cache'))))->toHaveCount(1);
});

it('does not warn when the retired sql-cache key is absent', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn('{}');
    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };
    try {
        new Config([], new ProjectContext($filesystem));
    } finally {
        Config::$outputHandler = null;
    }

    expect($messages)->toBeEmpty();
});

it('Config can handle custom tasks', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $neonContent = 'customTasks:
  my-task: SchenkeIo\PackagingTools\Tests\Unit\Setup\CustomTask';
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']), $neonContent);
    $projectContext = new ProjectContext($filesystem);

    $config = new Config(null, $projectContext);
    expect($config->config->customTasks)->toBe(['my-task' => 'SchenkeIo\PackagingTools\Tests\Unit\Setup\CustomTask']);
});

it('Config can do configuration', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(
        json_encode(['name' => 'test/project', 'scripts' => []]), // composer.json
        '' // .packaging-tools.neon
    );
    $filesystem->shouldReceive('put')->atLeast()->once();

    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['composer', 'pack-to', 'update'];

    $projectContext = Mockery::mock(ProjectContext::class, [$filesystem])->makePartial();
    $projectContext->shouldReceive('runProcess');

    ob_start();
    Config::doConfiguration($projectContext);
    ob_get_clean();

    $_SERVER['argv'] = $oldArgv;
    expect($projectContext->projectName)->toBe('test/project');
});

it('Config rejects an unknown parameter from argv', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->once()->andReturn(json_encode(['name' => 'test/project', 'scripts' => []]));
    $filesystem->shouldNotReceive('put');

    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['composer', 'pack-to', 'foo'];
    try {
        $projectContext = new ProjectContext($filesystem);
        expect(fn () => Config::doConfiguration($projectContext))->toThrow(PackagingToolException::class, "unknown parameter 'foo'");
    } finally {
        $_SERVER['argv'] = $oldArgv;
    }
});

it('rejects invalid argument lists before loading config or performing actions', function (array $parameters, string $message) {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->once()->andReturn(true);
    $filesystem->shouldReceive('exists')->once()->with('/fixture/composer.json')->andReturn(true);
    $filesystem->shouldReceive('get')->once()->with('/fixture/composer.json')->andReturn('{"name":"fixture/test"}');
    $filesystem->shouldNotReceive('put');
    $filesystem->shouldNotReceive('makeDirectory');
    $context = Mockery::mock(ProjectContext::class, [$filesystem, '/fixture'])->makePartial();
    $context->shouldNotReceive('runProcess');

    expect(fn () => Config::doConfiguration($context, $parameters))->toThrow(PackagingToolException::class, $message);
})->with([
    [['unknown'], "unknown parameter 'unknown'"],
    [['unknown', 'update'], "unknown parameter 'unknown'"],
    [['update', 'unknown'], "unknown parameter 'unknown'"],
    [['config', 'unknown'], "unknown parameter 'unknown'"],
    [['config', 'config'], 'only one'],
    [['update', 'update'], 'only one'],
    [['badges', 'badges'], 'only one'],
    [['config', 'update'], 'only one'],
    [['update', 'badges'], 'only one'],
]);

it('Config writeConfig skips if file exists and no data', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(
        json_encode(['name' => 'test/project', 'scripts' => []]), // composer.json
        '' // .packaging-tools.neon
    );
    // expect NO put for composer.json AND NO put for the neon config
    $filesystem->shouldNotReceive('put');

    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['composer', 'pack-to', 'config'];

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext);
    Config::$silent = true;
    $output = ob_get_clean();

    $_SERVER['argv'] = $oldArgv;
    expect($output)->toContain('config file .packaging-tools.neon is already up to date.');
});

it('outputs a message when no script changes are pending', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(
        json_encode(['name' => 'test/project', 'require-dev' => ['pestphp/pest' => '*'], 'scripts' => ['test' => 'vendor/bin/pest']]),
        'test: pest'
    );
    $filesystem->shouldReceive('put')->andReturn(true);
    $projectContext = Mockery::mock(ProjectContext::class, [$filesystem])->makePartial();
    $projectContext->shouldReceive('runProcess')->andReturn(true);

    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['composer', 'pack-to', 'update'];
    ob_start();
    Config::$silent = false;
    try {
        Config::doConfiguration($projectContext, ['update']);
    } finally {
        Config::$silent = true;
        $_SERVER['argv'] = $oldArgv;
        $output = ob_get_clean();
    }

    expect($output)->toContain('No script changes pending');
});

it('reconciles managed scripts and leaves disabled, unrelated and migration scripts unchanged on repeated updates', function () {
    $root = '/consumer/package';
    $composerContent = json_encode([
        'name' => 'consumer/package',
        'require-dev' => ['pestphp/pest' => '*', 'phpunit/phpunit' => '*', 'laravel/pint' => '*'],
        'scripts' => [
            'test' => 'vendor/bin/pest',
            'badges' => ['SchenkeIo\\PackagingTools\\Setup\\Config::doConfiguration(null, ["badges"])'],
            'migrations' => ['old migration command'],
            'pint' => 'custom disabled pint',
            'release' => '@test',
            'custom' => ['custom command'],
        ],
    ]);
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->with($root.'/composer.json')->andReturnUsing(function () use (&$composerContent) {
        return $composerContent;
    });
    $filesystem->shouldReceive('get')->with($root.'/.packaging-tools.neon')->andReturn("test: phpunit\nbadges: true\nmigrations: 'sqlite:*'\npint: false\nquick: [test]\nrelease: [test]\n");
    $filesystem->shouldReceive('put')->once()->with($root.'/composer.json', Mockery::any())->andReturnUsing(function ($path, $content) use (&$composerContent) {
        $composerContent = $content;

        return true;
    });
    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };
    try {
        Config::doConfiguration(new ProjectContext($filesystem, $root), ['update']);
        $firstMessages = $messages;
        $messages = [];
        Config::doConfiguration(new ProjectContext($filesystem, $root), ['update']);
    } finally {
        Config::$outputHandler = null;
    }

    $scripts = json_decode($composerContent, true)['scripts'];
    expect($scripts['test'])->toBe('vendor/bin/phpunit')
        ->and($scripts['badges'])->toBe(['SchenkeIo\\PackagingTools\\Setup::badges'])
        ->and($scripts['quick'])->toBe(['@test'])
        ->and($scripts['release'])->toBe(['@test'])
        ->and($scripts['migrations'])->toBe(['old migration command'])
        ->and($scripts['pint'])->toBe('custom disabled pint')
        ->and($scripts['custom'])->toBe(['custom command'])
        ->and($firstMessages)->toContain('replaced script: test', 'replaced script: badges', 'replaced script: release', 'added script: quick')
        ->and($messages)->toContain('No script changes pending.');
});

it('adds a missing migration script but preserves any existing migration entry', function ($existing, $value) {
    $root = '/consumer/package';
    $scripts = $existing ? ['migrations' => $value] : [];
    $composerContent = json_encode(['name' => 'consumer/package', 'scripts' => $scripts]);
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->with($root.'/composer.json')->andReturn($composerContent);
    $filesystem->shouldReceive('get')->with($root.'/.packaging-tools.neon')->andReturn("test: ''\nmigrations: 'sqlite:*'\n");
    $saved = null;
    if ($existing) {
        $filesystem->shouldNotReceive('put');
    } else {
        $filesystem->shouldReceive('put')->once()->with($root.'/composer.json', Mockery::any())->andReturnUsing(function ($path, $content) use (&$saved) {
            $saved = json_decode($content, true);

            return true;
        });
    }
    $messages = [];
    Config::$outputHandler = function ($message, ...$args) use (&$messages) {
        $messages[] = $message->format(...$args);
    };
    try {
        Config::doConfiguration(new ProjectContext($filesystem, $root), []);
        $status = implode("\n", $messages);
        Config::doConfiguration(new ProjectContext($filesystem, $root), ['update']);
    } finally {
        Config::$outputHandler = null;
    }

    if ($existing) {
        expect($status)->toContain('preserve differing script migrations')
            ->and($saved)->toBeNull();
    } else {
        expect($status)->toContain('add script migrations')
            ->and($saved['scripts']['migrations'])->toContain('@php -r "fwrite(STDERR, \'Migration generation via Composer scripts is unsupported; resolve migration changes manually.\'.PHP_EOL); exit(1);"');
    }
})->with([
    'absent' => [false, null],
    'null' => [true, null],
    'empty string' => [true, ''],
    'empty array' => [true, []],
    'false' => [true, false],
    'custom script' => [true, ['custom migration']],
]);

it('Config constructor handles stdClass data', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($p) => str_ends_with($p, 'composer.json')))->andReturn(json_encode(['name' => 'test/project']));
    $projectContext = new ProjectContext($filesystem);

    $data = new stdClass;
    $data->pint = true;

    $config = new Config($data, $projectContext);
    expect($config->config->pint)->toBeTrue();
});

it('getMarkdownDir returns resources/md if workbench dir missing', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturnUsing(function ($p) {
        return ! str_ends_with($p, 'workbench/resources/md');
    });
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'scripts' => []]));

    $projectContext = new ProjectContext($filesystem);

    $config = new Config([], $projectContext);
    expect($config->getMarkdownDir($projectContext))->toBe('resources/md');
});

it('merges config when deltas exist', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(
        json_encode(['name' => 'test/project', 'require-dev' => ['laravel/pint' => '*']]), // composer.json
        '' // .packaging-tools.neon
    );
    $filesystem->shouldReceive('put')->atLeast()->once()->andReturn(true);

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext, ['config']);
    $output = ob_get_clean();
    Config::$silent = true;

    expect($output)->toContain('merge these keys');
});

it('detects Laravel and Workbench while writing configuration', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(
        json_encode(['name' => 'test/project']),
        'pint: true'
    );
    $filesystem->shouldReceive('put')->andReturn(true);
    $projectContext = Mockery::mock(ProjectContext::class, [$filesystem])->makePartial();
    $projectContext->shouldReceive('isLaravel')->andReturn(true);
    $projectContext->shouldReceive('isWorkbench')->andReturn(true);

    ob_start();
    Config::$silent = false;
    try {
        (new Config(null, $projectContext))->writeConfig($projectContext);
    } finally {
        Config::$silent = true;
        $output = ob_get_clean();
    }

    expect($output)->toContain('Laravel detected')
        ->and($output)->toContain('Workbench detected');
});

it('writes the default task configuration without a workbench command', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturnUsing(fn ($path) => str_ends_with($path, 'composer.json'));
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $writtenConfig = null;
    $filesystem->shouldReceive('put')->once()->andReturnUsing(function ($path, $content) use (&$writtenConfig) {
        $writtenConfig = $content;

        return true;
    });
    $projectContext = new ProjectContext($filesystem);

    (new Config(null, $projectContext))->writeConfig($projectContext);

    expect($writtenConfig)->toContain("quick:\n\t- pint\n\t- test\n\t- markdown")
        ->and($writtenConfig)->toContain("release:\n\t- pint\n\t- analyse\n\t- coverage\n\t- markdown")
        ->and($writtenConfig)->toContain('markdown: null')
        ->and($writtenConfig)->not->toContain('Workbench\\MakeMarkdown::run');
});

it('accepts a configured asset directory and writes it to the generated configuration', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturnUsing(fn ($path) => str_ends_with($path, 'composer.json'));
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $writtenConfig = null;
    $filesystem->shouldReceive('put')->once()->andReturnUsing(function ($path, $content) use (&$writtenConfig) {
        $writtenConfig = $content;

        return true;
    });
    $projectContext = new ProjectContext($filesystem);

    expect((new Config(['assetDirectory' => '.github/readme'], $projectContext))->getConfiguredAssetDirectory())->toBe('.github/readme')
        ->and((new Config([], $projectContext))->getConfiguredAssetDirectory())->toBeNull();

    (new Config(null, $projectContext))->writeConfig($projectContext);

    expect($writtenConfig)->toContain('assetDirectory: null');
});

it('handles a Neon read failure and scalar config data when writing configuration', function (bool $throwOnRead) {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($path) => str_ends_with($path, 'composer.json')))
        ->andReturn(json_encode(['name' => 'test/project']));
    $neonReads = 0;
    $filesystem->shouldReceive('get')->with(Mockery::on(fn ($path) => str_ends_with($path, '.packaging-tools.neon')))
        ->andReturnUsing(function () use (&$neonReads, $throwOnRead) {
            if (++$neonReads === 1) {
                return 'pint: true';
            }
            if ($throwOnRead) {
                throw new Exception('read failure');
            }

            return 'true';
        });
    $filesystem->shouldReceive('put')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);
    $config = new Config(null, $projectContext);
    $exception = null;
    try {
        $config->writeConfig($projectContext);
    } catch (Throwable $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeNull();
})->with([
    [true],
    [false],
]);

it('outputs message when no packages to install', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(
        json_encode(['name' => 'test/project', 'require-dev' => ['laravel/pint' => '*']]), // composer.json
        "pint: true\ntest: ''" // .packaging-tools.neon
    );
    $filesystem->shouldReceive('put')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext, ['update']);
    $output = ob_get_clean();
    Config::$silent = true;

    expect($output)->toContain('No missing packages found');
});

it('updates existing neon file with deltas', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn(
        json_encode(['name' => 'test/project', 'require-dev' => ['laravel/pint' => '*']]), // composer.json
        'test: pest' // .packaging-tools.neon
    );
    $filesystem->shouldReceive('put')->with(Mockery::on(fn ($p) => str_ends_with($p, '.packaging-tools.neon')), Mockery::on(fn ($c) => str_contains($c, 'pint: true')))->once()->andReturn(true);
    $filesystem->shouldReceive('put')->with(Mockery::on(fn ($p) => str_ends_with($p, 'composer.json')), Mockery::any())->andReturn(true);

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext, ['config']);
    $output = ob_get_clean();
    Config::$silent = true;

    expect($output)->toContain('updated');
});

class CustomTask extends BaseDefinition
{
    public function schema(): Schema
    {
        return Expect::string();
    }

    public function explainConfig(): string
    {
        return '';
    }

    protected function getPackages(Config $config): Requirements
    {
        return new Requirements;
    }

    protected function getCommands(Config $config): string|array
    {
        return '';
    }

    public function explainTask(): string
    {
        return '';
    }
}

it('can detect c2p deltas', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'require-dev' => [
                    'pestphp/pest' => '^3.0',
                    'laravel/pint' => '^1.0',
                ],
            ]);
        }
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return 'pint: false';
        }

        return '';
    });
    $projectContext = new ProjectContext($filesystem);

    $config = new Config(null, $projectContext);
    $deltas = $config->getC2pDeltas();

    expect($deltas)->toHaveKey('test', 'pest')
        ->and($deltas)->toHaveKey('pint', true);
});

it('merges deltas in writeConfig', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'require-dev' => [
                    'pestphp/pest' => '^3.0',
                ],
            ]);
        }
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return 'pint: true';
        }

        return '';
    });
    $filesystem->shouldReceive('put')->withArgs(function ($path, $content) {
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return str_contains($content, 'test: pest') && str_contains($content, 'pint: true');
        }

        return true;
    })->once();

    $projectContext = new ProjectContext($filesystem);
    $config = new Config(null, $projectContext);

    ob_start();
    $config->writeConfig($projectContext);
    ob_get_clean();
});

it('reports discrepancies', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'name' => 'test/project',
                'scripts' => ['test' => 'old-command'],
                'require-dev' => ['pestphp/pest' => '^5.0'],
            ]);
        }
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return 'test: pest';
        }

        return '';
    });

    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['composer', 'pack-to']; // no params = show what to do

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext);
    Config::$silent = true;
    $output = ob_get_clean();

    $_SERVER['argv'] = $oldArgv;

    expect($output)->not->toContain('differs from recommendations')
        ->and($output)->toContain('replace script test')
        ->and($output)->not->toContain('Everything is up to date.');
});

it('suggests adding missing scripts', function () {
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
            return 'test: pest';
        }

        return '';
    });

    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['composer', 'pack-to']; // no params = show what to do

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext);
    Config::$silent = true;
    $output = ob_get_clean();

    $_SERVER['argv'] = $oldArgv;

    expect($output)->toContain('add script test');
});

it('getC2pDeltas detects mismatch between composer.json and neon', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'require-dev' => [
                    'pestphp/pest' => '^3.0',
                ],
            ]);
        }
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return 'test: phpunit'; // mismatch
        }

        return '';
    });
    $projectContext = new ProjectContext($filesystem);

    $config = new Config(null, $projectContext);
    $deltas = $config->getC2pDeltas();

    expect($deltas)->toHaveKey('test', 'pest');
});

it('suggests adding missing packages', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_ends_with($path, 'composer.json')) {
            return json_encode([
                'name' => 'test/project',
                'require-dev' => [],
            ]);
        }
        if (str_ends_with($path, '.packaging-tools.neon')) {
            return 'test: pest';
        }

        return '';
    });

    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['composer', 'pack-to'];

    $projectContext = new ProjectContext($filesystem);

    ob_start();
    Config::$silent = false;
    Config::doConfiguration($projectContext);
    Config::$silent = true;
    $output = ob_get_clean();

    $_SERVER['argv'] = $oldArgv;

    expect($output)->toContain('add package pestphp/pest');
});
