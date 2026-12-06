<?php

namespace SchenkeIo\PackagingTools\Tests\Unit;

pest()->group('unit');

use Illuminate\Filesystem\Filesystem;
use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;
use SchenkeIo\PackagingTools\Setup;
use SchenkeIo\PackagingTools\Setup\Config;

it('calls Config::doConfiguration in handle', function () {
    $directory = dirname(__DIR__, 2).'/.ai/tmp/packaging-tools-setup-'.bin2hex(random_bytes(8));
    $filesystem = new Filesystem;
    $filesystem->makeDirectory($directory, 0755, true);
    $filesystem->put($directory.'/composer.json', '{"name":"fixture/example"}');
    $filesystem->put($directory.'/.packaging-tools.neon', "test: ''\n");
    $previousDirectory = getcwd();
    $oldArgv = $_SERVER['argv'];
    $previousSilent = Config::$silent;

    try {
        chdir($directory);
        $_SERVER['argv'] = ['composer', 'pack-to'];
        Config::$silent = false;
        ob_start();
        try {
            Setup::handle();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        expect($output)->toContain('Everything is up to date.');
    } finally {
        chdir($previousDirectory);
        $_SERVER['argv'] = $oldArgv;
        Config::$silent = $previousSilent;
        $filesystem->deleteDirectory($directory);
    }
});

it('forwards event arguments to configuration', function () {
    $event = new class
    {
        public function getArguments(): array
        {
            return ['unknown'];
        }
    };

    expect(fn () => Setup::handle($event))->toThrow(PackagingToolException::class, "unknown parameter 'unknown'");
});

it('dispatches only badge generation with or without a Composer-style event', function (bool $withEvent) {
    $directory = sys_get_temp_dir().'/packaging-tools-badges-'.bin2hex(random_bytes(8));
    $filesystem = new Filesystem;
    $filesystem->makeDirectory($directory);
    $manifest = '{"name":"fixture/example"}';
    $filesystem->put($directory.'/composer.json', $manifest);
    $filesystem->put($directory.'/phpstan.neon', "parameters:\n    level: 8\n");
    $previousDirectory = getcwd();
    $previousArgv = $_SERVER['argv'];

    try {
        chdir($directory);
        $_SERVER['argv'] = ['composer', 'badges', 'config'];

        if ($withEvent) {
            Setup::badges(new \stdClass);
        } else {
            Setup::badges();
        }

        $badge = $directory.'/resources/md/svg/phpstan.svg';
        expect($filesystem->exists($badge))->toBeTrue()
            ->and($filesystem->get($badge))->toContain('<svg')
            ->and($filesystem->get($directory.'/composer.json'))->toBe($manifest)
            ->and($filesystem->exists($directory.'/.packaging-tools.neon'))->toBeFalse();
    } finally {
        chdir($previousDirectory);
        $_SERVER['argv'] = $previousArgv;
        $filesystem->deleteDirectory($directory);
    }
})->with([false, true]);

it('loads Setup from outside the consumer project root', function () {
    $autoload = getcwd().'/vendor/autoload.php';
    $code = 'require '.var_export($autoload, true).'; class_exists('.var_export(Setup::class, true).');';
    $process = proc_open(
        [PHP_BINARY, '-r', $code],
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

    expect($exitCode)->toBe(0)
        ->and($stderr)->toBe('')
        ->and($stdout)->toBe('');
});
