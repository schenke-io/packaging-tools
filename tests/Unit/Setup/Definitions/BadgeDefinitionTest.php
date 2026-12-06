<?php

pest()->group('unit');
use Nette\Schema\Schema;
use SchenkeIo\PackagingTools\Setup;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\Definitions\BadgeDefinition;
use SchenkeIo\PackagingTools\Setup\ProjectContext;

test('schema returns a Schema object', function () {
    $definition = new BadgeDefinition;
    expect($definition->schema())->toBeInstanceOf(Schema::class);
});

test('explainConfig returns a string', function () {
    $definition = new BadgeDefinition;
    expect($definition->explainConfig())->toBeString();
});

describe('commands', function () {
    test('returns empty array if disabled', function () {
        $definition = new BadgeDefinition;
        $config = new Config(['badges' => false], new ProjectContext);
        expect($definition->commands($config))->toBeArray()->toBeEmpty();
    });

    test('returns a public static Composer callable if enabled', function () {
        $definition = new BadgeDefinition;
        $config = new Config(['badges' => true], new ProjectContext);
        $commands = $definition->commands($config);

        expect($commands)->toBe([Setup::class.'::badges']);
        expect($commands[0])->not->toMatch('/[\s()]/');
        expect(is_callable($commands[0]))->toBeTrue();
        $method = new ReflectionMethod(Setup::class, 'badges');
        expect($method->isPublic())->toBeTrue()
            ->and($method->isStatic())->toBeTrue();
    });
});

test('explainTask returns the expected string', function () {
    $definition = new BadgeDefinition;
    expect($definition->explainTask())->toBe('generate SVG badges for project metrics');
});
