<?php

namespace SchenkeIo\PackagingTools\Tests\Unit;

pest()->group('unit');

use SchenkeIo\PackagingTools\Setup;
use SchenkeIo\PackagingTools\Setup\Config;

it('calls Config::doConfiguration in handle', function () {
    $oldArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['vendor/bin/packaging-tools', 'setup'];

    Config::$silent = false;
    ob_start();
    Setup::handle();
    $output = ob_get_clean();
    Config::$silent = true;

    $_SERVER['argv'] = $oldArgv;

    expect($output)->toContain('Everything is up to date.');
});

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
