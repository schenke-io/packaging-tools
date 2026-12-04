<?php

namespace SchenkeIo\PackagingTools\Setup\Definitions;

use Nette\Schema\Expect;
use Nette\Schema\Schema;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\Requirements;

/**
 * Class MigrationsDefinition
 *
 * Task definition for safely disabling generated Composer migration scripts.
 *
 * Main Responsibilities:
 * - Schema Definition: Defines the migration configuration values.
 * - Command Generation: Fails enabled Composer migration scripts before they can modify migrations.
 *
 * Usage Example:
 * ```php
 * $migrations = new MigrationsDefinition();
 * $commands = $migrations->commands($config);
 * ```
 */
class MigrationsDefinition extends BaseDefinition
{
    /**
     * Return the schema of the configuration for this SetupDefinitionInterface.
     */
    public function schema(): Schema
    {
        return Expect::anyOf(
            Expect::null(),
            Expect::string()
        )->default(null);
    }

    /**
     * Return help text for this config key.
     */
    public function explainConfig(): string
    {
        return 'null = disabled; connection:* or connection:table1,table2 = enabled but Composer migration generation fails safely';
    }

    /**
     * Return the list of required packages.
     */
    protected function getPackages(Config $config): Requirements
    {
        return new Requirements;
    }

    /**
     * Line or lines which will be executed when the script is called.
     */
    protected function getCommands(Config $config): string|array
    {
        if (($config->config->migrations ?? null) === null) {
            return [];
        }

        return [
            '@php -r "fwrite(STDERR, \'Migration generation via Composer scripts is unsupported; resolve migration changes manually.\'.PHP_EOL); exit(1);"',
        ];
    }

    /**
     * Return help text for task.
     */
    public function explainTask(): string
    {
        return 'fail safely for enabled Composer migration generation; resolve migration changes manually';
    }
}
