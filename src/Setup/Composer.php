<?php

namespace SchenkeIo\PackagingTools\Setup;

use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;

/**
 * Class Composer
 *
 * Handles interactions with composer.json.
 *
 * This class provides methods to read, modify, and save the composer.json file.
 * It manages script entries, package requirements, and identifies available
 * commands for the task.
 *
 * Main Responsibilities:
 * - Loading and decoding composer.json in the constructor.
 * - Saving modifications back to the filesystem with save().
 * - Checking if specific packages are installed using hasPackage() or packageFound().
 * - Detecting known tool packages from composer.json with getToolsFromComposer().
 * - Identifying pending script and package changes with getPendingScripts() and getPendingPackages().
 * - Managing standard update scripts ('low' and 'stable').
 *
 * Usage Example:
 * ```php
 * $composer = new Composer($projectContext);
 * $config = new Config(null, $projectContext);
 * $pendingScripts = $composer->getPendingScripts($config);
 * $composer->save();
 * ```
 */
class Composer
{
    /**
     * @var array<string,mixed>
     */
    public array $composer = [];

    public Requirements $requirements;

    /**
     * @throws PackagingToolException
     */
    public function __construct(
        protected ProjectContext $projectContext = new ProjectContext
    ) {
        $this->requirements = new Requirements;
        $this->composer = json_decode($this->projectContext->composerJsonContent, true);
        /*
         * add some special commands if not already present
         */
        if (empty($this->composer['scripts']['low'])) {
            $this->composer['scripts']['low'] = 'composer update --prefer-lowest --prefer-dist';
        }
        if (empty($this->composer['scripts']['stable'])) {
            $this->composer['scripts']['stable'] = 'composer update --prefer-stable --prefer-dist';
        }
    }

    /**
     * persists the modified composer.json back to disk
     */
    public function save(): void
    {
        $this->projectContext->filesystem->put(
            $this->projectContext->composerJsonPath,
            json_encode(
                $this->composer,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            ) ?: ''
        );
    }

    /**
     * checks if a package is already present in composer.json
     */
    public function hasPackage(string $packageWanted, ?string $key = null): bool
    {
        return self::packageFoundIn($this->composer, $packageWanted, $key);
    }

    /**
     * checks if a package is already present in composer.json
     */
    public static function packageFound(string $packageWanted, ?string $key = null, ?ProjectContext $projectContext = null): bool
    {
        $projectContext = $projectContext ?? new ProjectContext;
        $composer = json_decode($projectContext->composerJsonContent, true);

        return self::packageFoundIn(is_array($composer) ? $composer : [], $packageWanted, $key);
    }

    /**
     * Checks package membership in the selected Composer sections.
     *
     * @param  array<string,mixed>  $composer
     */
    private static function packageFoundIn(array $composer, string $packageWanted, ?string $key): bool
    {
        $sources = $key === null ? ['require', 'require-dev'] : [$key];
        foreach ($sources as $source) {
            if (isset($composer[$source][$packageWanted])) {
                return true;
            }
        }

        return false;
    }

    /**
     * scans composer.json for known tool packages and returns their configuration states
     *
     * @return array<string, string|bool>
     */
    public function getToolsFromComposer(): array
    {
        $foundTools = [];

        $tools = [
            'phpstan/phpstan' => ['analyse', true],
            'phpstan/phpstan-phpunit' => ['analyse', true],
            'larastan/larastan' => ['analyse', true],
            'laravel/pint' => ['pint', true],
            'infection/infection' => ['infection', true],
            'phpunit/phpunit' => ['test', 'phpunit'],
            'pestphp/pest' => ['test', 'pest'],
        ];

        foreach ($tools as $package => $config) {
            if ($this->hasPackage($package)) {
                $foundTools[$config[0]] = $config[1];
            }
        }

        return $foundTools;
    }

    /**
     * returns an array of scripts that are missing or different in composer.json
     *
     * @return array<string, array{expected: string|array<int, string>, status: string}>
     */
    public function getPendingScripts(Config $config): array
    {
        $pending = [];
        foreach ($config->taskRegistry->getAllTasks() as $name => $task) {
            $expected = $task->commands($config);
            if ($expected === [] || $expected === '') {
                continue;
            }
            $current = $this->composer['scripts'][$name] ?? null;
            if ($current !== $expected) {
                if (is_null($current) || $current === '' || $current === [] || $current === false) {
                    $status = 'missing';
                } else {
                    $status = 'discrepancy';
                }
                $pending[$name] = [
                    'expected' => $expected,
                    'status' => $status,
                ];
            }
        }

        return $pending;
    }

    /**
     * returns an array of packages that are missing in composer.json
     *
     * @return array<string, array{key: string, task: string}>
     */
    public function getPendingPackages(Config $config): array
    {
        $pending = [];
        foreach ($config->taskRegistry->getAllTasks() as $task) {
            $packages = $task->packages($config)->data();
            foreach ($packages as $key => $names) {
                foreach ($names as $name) {
                    if (! isset($this->composer['require'][$name]) && ! isset($this->composer['require-dev'][$name])) {
                        $pending[$name] = [
                            'key' => $key,
                            'task' => $task->explainTask(),
                        ];
                    }
                }
            }
        }

        return $pending;
    }
}
