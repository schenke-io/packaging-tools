<?php

namespace SchenkeIo\PackagingTools\Setup;

use Nette\Neon\Neon;
use Nette\Schema\Expect;
use Nette\Schema\Processor;
use Nette\Schema\Schema;
use Nette\Schema\ValidationException;
use SchenkeIo\PackagingTools\Badges\MakeBadge;
use SchenkeIo\PackagingTools\Contracts\SetupDefinitionInterface;
use SchenkeIo\PackagingTools\Enums\SetupMessages;
use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;
use stdClass;

/**
 * Class Config
 *
 * Handles the configuration for the packaging tools.
 *
 * This class is responsible for loading, parsing, and validating the
 * .packaging-tools.neon configuration file. It uses Nette Schema for
 * validation and manages the registration of
 * setup tasks and provides methods to access configuration values.
 *
 * Main Responsibilities:
 * - Configuration Management: Loads Neon config and handles initial validation/processing.
 * - Tool Synchronization: Identifies tools in composer.json missing from the config and syncs them.
 * - Composer Integration: Orchestrates sync between config and composer.json, applying script changes.
 * - Package Installation: Automatically installs missing packages via composer as required by tasks.
 * - File Persistence: Persists configuration changes or merges deltas back to the Neon file.
 * - Schema Definition: Defines structure and validation rules for all configuration keys including custom tasks.
 *
 * Usage Example:
 * ```php
 * $config = new Config();
 * $testRunner = $config->config->test;
 * ```
 */
class Config
{
    public const CONFIG_BASE = '.packaging-tools.neon';

    public readonly stdClass $config;

    public readonly TaskRegistry $taskRegistry;

    public readonly ProjectContext $projectContext;

    public readonly bool $configFound;

    public static bool $silent = false;

    /**
     * @param  array<string, mixed>|stdClass|null  $data
     *
     * @throws PackagingToolException
     */
    public function __construct(
        array|stdClass|null $data = null,
        ?ProjectContext $projectContext = null
    ) {
        $projectContext = $projectContext ?? new ProjectContext;
        $this->projectContext = $projectContext;
        $this->taskRegistry = new TaskRegistry;
        $configFound = true;

        if (is_null($data)) {
            $configFile = $projectContext->projectRoot.'/'.self::CONFIG_BASE;
            if (! $projectContext->filesystem->exists($configFile)) {
                $configFile = '';
            }
            $data = [];
            if ($configFile !== '') {
                try {
                    $data = Neon::decode($projectContext->filesystem->get($configFile));
                    // manually register custom tasks before processing schema
                    foreach ($data['customTasks'] ?? [] as $taskName => $taskClass) {
                        if (class_exists($taskClass) && is_subclass_of($taskClass, SetupDefinitionInterface::class)) {
                            $this->taskRegistry->registerTask($taskName, new $taskClass);
                        }
                    }
                } catch (\Exception $e) {
                    $msg = $e->getMessage()."\nIf you want a fresh start, delete ".self::CONFIG_BASE;

                    throw PackagingToolException::invalidConfigFile(self::CONFIG_BASE, $msg);
                }
            } else {
                $configFound = false;
            }
        } elseif ($data instanceof stdClass) {
            $data = (array) $data;
        }

        $this->configFound = $configFound;

        $processor = new Processor;
        try {
            if (is_array($data)) {
                $data = $this->withoutSqlCache($data, true);
                $data = $this->syncToolsWithComposer($data, $projectContext);
            }
            $this->config = $processor->process($this->getSchema(), $data);
        } catch (ValidationException $e) {
            $message = $e->getMessage();
            if (preg_match("/Unexpected item '([^']+)'/", $message, $matches)) {
                $suggestion = $this->suggestConfigKey($matches[1]);
                if ($suggestion) {
                    $message .= " (did you mean '$suggestion'?)";
                }
            }
            throw PackagingToolException::configError(self::CONFIG_BASE, $message);
        }
    }

    /**
     * returns the directory where Markdown source files are located
     */
    public function getMarkdownDir(ProjectContext $projectContext): string
    {
        if ($projectContext->filesystem->isDirectory($projectContext->fullPath('workbench/resources/md'))) {
            return 'workbench/resources/md';
        }

        return 'resources/md';
    }

    /**
     * returns the configured project-relative asset directory or null if not set
     */
    public function getConfiguredAssetDirectory(): ?string
    {
        return self::normalizeAssetDirectory($this->config->assetDirectory ?? null);
    }

    /**
     * reads the configured asset directory from the configuration file without validating the whole file
     */
    public static function readAssetDirectory(ProjectContext $projectContext): ?string
    {
        $configPath = $projectContext->fullPath(self::CONFIG_BASE);
        if (! $projectContext->filesystem->exists($configPath)) {
            return null;
        }
        try {
            $data = Neon::decode($projectContext->filesystem->get($configPath));
        } catch (\Exception $e) {
            return null;
        }

        return self::normalizeAssetDirectory(is_array($data) ? ($data['assetDirectory'] ?? null) : null);
    }

    private static function normalizeAssetDirectory(mixed $assetDirectory): ?string
    {
        if (! is_string($assetDirectory) || trim($assetDirectory, '/') === '') {
            return null;
        }

        return trim($assetDirectory, '/');
    }

    /**
     * @var \Closure|null A custom handler for output messages, useful for testing
     */
    public static ?\Closure $outputHandler = null;

    /**
     * outputs a message to the console unless silent mode is active
     */
    public static function output(SetupMessages $message, mixed ...$args): void
    {
        if (self::$outputHandler) {
            (self::$outputHandler)($message, ...$args);

            return;
        }
        if (self::$silent) {
            return;
        }
        echo $message->format(...$args).PHP_EOL;
    }

    /**
     * Entry point for configuration updates
     *
     * @param  array<int, string>|null  $parameters
     *
     * @throws PackagingToolException
     */
    public static function doConfiguration(?ProjectContext $projectContext = null, ?array $parameters = null): void
    {
        $parameters = array_values($parameters ?? array_slice($_SERVER['argv'] ?? [], 2));
        $validatedParameters = [];
        foreach ($parameters as $parameter) {
            if (! in_array($parameter, ['config', 'update', 'badges'], true)) {
                throw new PackagingToolException(SetupMessages::unknownParameter->format($parameter));
            }
            $validatedParameters[] = $parameter;
        }
        if (count($parameters) > 1) {
            throw new PackagingToolException(SetupMessages::multipleParameters->value);
        }

        $projectContext = $projectContext ?? new ProjectContext;
        // create config instance and run update
        (new self(null, $projectContext))->updateComposerJson($projectContext, $validatedParameters);
    }

    /**
     * returns a list of deltas from composer.json to configuration
     *
     * @return array<string, mixed>
     */
    public function getC2pDeltas(): array
    {
        $composer = new Composer($this->projectContext);
        $tools = $composer->getToolsFromComposer();
        $deltas = [];

        /*
         * we need the original data from the neon file to see what's actually there
         */
        $configPath = $this->projectContext->fullPath(self::CONFIG_BASE);
        $fileData = [];
        if ($this->projectContext->filesystem->exists($configPath)) {
            try {
                $fileData = Neon::decode($this->projectContext->filesystem->get($configPath));
            } catch (\Exception $e) {
                $fileData = [];
            }
        }

        foreach ($tools as $key => $value) {
            $current = $fileData[$key] ?? null;
            if ($current !== $value) {
                $deltas[$key] = $value;
            }
        }

        return $deltas;
    }

    /**
     * orchestrates the update of composer.json based on current config
     *
     * @param  array<int, 'config'|'update'|'badges'>  $parameters
     */
    protected function updateComposerJson(ProjectContext $projectContext, array $parameters): void
    {
        $composer = new Composer($projectContext);

        if (empty($parameters)) {
            $c2pDeltas = $this->getC2pDeltas();

            if (! $this->configFound) {
                self::output(SetupMessages::runSetupConfigToCreate, self::CONFIG_BASE);
                foreach ($c2pDeltas as $key => $value) {
                    self::output(SetupMessages::listKeyAndValue, $key, json_encode($value));
                }
            }

            $pendingScripts = $composer->getPendingScripts($this);
            $pendingPackages = $composer->getPendingPackages($this);

            if ($this->configFound && empty($c2pDeltas) && empty($pendingScripts) && empty($pendingPackages)) {
                self::output(SetupMessages::everythingUpToDate);

                return;
            }

            if ($this->configFound && ! empty($c2pDeltas)) {
                self::output(SetupMessages::runSetupConfigToDoChanges, self::CONFIG_BASE);
                foreach ($c2pDeltas as $key => $value) {
                    self::output(SetupMessages::listKeyAndValue, $key, json_encode($value));
                }
            }

            if (! empty($pendingScripts) || ! empty($pendingPackages)) {
                self::output(SetupMessages::runSetupUpdateToDoChanges);
                foreach ($pendingScripts as $name => $info) {
                    $preserve = $name === 'migrations' && array_key_exists($name, $composer->composer['scripts'] ?? []);
                    $verb = $preserve ? 'preserve differing' : ($info['status'] === 'missing' ? 'add' : 'replace');
                    self::output(SetupMessages::listVerbScript, $verb, $name);
                }
                foreach ($pendingPackages as $name => $info) {
                    self::output(SetupMessages::listAddPackageForTask, $name, $info['task']);
                }
            }

            return;
        }

        match ($parameters[0]) {
            'config' => $this->writeConfig($projectContext),
            'badges' => MakeBadge::auto($projectContext),
            'update' => $this->runUpdate($composer),
        };
    }

    protected function runUpdate(Composer $composer): void
    {
        $this->applyScripts($composer);
        $this->runInstallCommands($composer);
    }

    protected function applyScripts(Composer $composer): void
    {
        $pending = $composer->getPendingScripts($this);
        $toUpdate = array_filter(
            $pending,
            fn ($info, $name) => $name !== 'migrations' || ! array_key_exists($name, $composer->composer['scripts'] ?? []),
            ARRAY_FILTER_USE_BOTH
        );
        if (empty($toUpdate)) {
            self::output(SetupMessages::noScriptChangesPending);

            return;
        }
        foreach ($toUpdate as $name => $info) {
            $composer->composer['scripts'][$name] = $info['expected'];
            self::output(SetupMessages::scriptVerbName, $info['status'] === 'missing' ? 'added' : 'replaced', $name);
        }
        $composer->save();
        self::output(SetupMessages::composerJsonUpdated);
    }

    protected function runInstallCommands(Composer $composer): void
    {
        $pending = $composer->getPendingPackages($this);
        if (empty($pending)) {
            self::output(SetupMessages::noMissingPackagesFound);

            return;
        }
        foreach ($pending as $name => $info) {
            $key = $info['key'];
            $command = ($key === 'require-dev') ? "composer require --dev $name" : "composer require $name";
            self::output(SetupMessages::installingPackageForTask, $name, $info['task']);
            self::output(SetupMessages::runningCommand, $command);
            if (! $this->projectContext->runProcess($command)) {
                self::output(SetupMessages::commandFailed, $command);
            }
        }
    }

    /**
     * writes a default configuration file if it doesn't exist or merges deltas
     *
     * @param  array<string,mixed>  $data
     */
    public function writeConfig(ProjectContext $projectContext, array $data = []): void
    {
        if ($projectContext->isLaravel()) {
            self::output(SetupMessages::laravelDetected);
        }
        if ($projectContext->isWorkbench()) {
            self::output(SetupMessages::workbenchDetected);
        }

        $configPath = $projectContext->fullPath(self::CONFIG_BASE);
        $isUpdate = $projectContext->filesystem->exists($configPath);

        if ($isUpdate && empty($data)) {
            try {
                $data = Neon::decode($projectContext->filesystem->get($configPath)) ?? [];
            } catch (\Exception $e) {
                $data = [];
            }
        }

        if (is_scalar($data)) {
            $data = [];
        }

        if (! $isUpdate) {
            /*
            * build the default configuration
            */
            $data = [
                'test' => 'pest',
                'quick' => ['pint', 'test', 'markdown'],
                'release' => ['pint', 'analyse', 'coverage', 'markdown'],
                'markdown' => null,
                'pint' => true,
                'customTasks' => [],
            ];
        }

        $deltas = $this->getC2pDeltas();
        if (empty($deltas)) {
            if ($isUpdate) {
                self::output(SetupMessages::configFileUpToDate, self::CONFIG_BASE);

                return;
            }
        } else {
            self::output(SetupMessages::mergingKeysIntoConfig, self::CONFIG_BASE);
            foreach ($deltas as $key => $value) {
                self::output(SetupMessages::listKeyAndValue, $key, json_encode($value));
            }
            $data = array_merge($data, $deltas);
        }

        try {
            $data = $this->withoutSqlCache($data, false);
        } catch (ValidationException $e) {
            throw PackagingToolException::configError(self::CONFIG_BASE, $e->getMessage());
        }

        $processor = new Processor;
        // generate configuration from schema
        $processed = $processor->process($this->getSchema(), $data);
        $neon = $this->getNeonWithComments($processed);
        // write neon content to config file
        if ($projectContext->filesystem->put($configPath, $neon) === false) {
            self::output(SetupMessages::errorWritingConfig, self::CONFIG_BASE);

            return;
        }
        if ($isUpdate) {
            self::output(SetupMessages::configFileUpdated, self::CONFIG_BASE);
        } else {
            self::output(SetupMessages::configFileCreated, self::CONFIG_BASE);
        }
    }

    protected function getNeonWithComments(mixed $processedConfig): string
    {
        $lines = [
            '# .packaging-tools.neon',
            '# Configuration for the packaging tools',
            '',
        ];

        foreach ($this->taskRegistry->getAllTasks() as $name => $task) {
            $lines[] = '# '.$task->explainConfig();
            $lines[] = Neon::encode([$name => $processedConfig->$name], true);
            $lines[] = '';
        }

        $lines[] = '# null = Markdown source directory, string = project-relative asset directory for cover and badges';
        $lines[] = Neon::encode(['assetDirectory' => $processedConfig->assetDirectory], true);
        $lines[] = '';

        $lines[] = '# Register custom tasks here';
        $lines[] = Neon::encode(['customTasks' => $processedConfig->customTasks], true);

        return implode("\n", $lines)."\n";
    }

    /**
     * defines the schema for the configuration file
     */
    protected function getSchema(): Schema
    {
        $keys = [];
        // include schemas for all registered tasks
        foreach ($this->taskRegistry->getAllTasks() as $name => $task) {
            $keys[$name] = $task->schema();
        }
        // include customTasks mapping in the schema
        $keys['customTasks'] = Expect::arrayOf(Expect::string(), Expect::string());
        // optional project-relative directory for cover image and generated badges
        $keys['assetDirectory'] = Expect::string()->nullable();

        return Expect::structure($keys);
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function withoutSqlCache(array $data, bool $warn): array
    {
        if (array_key_exists('sql-cache', $data)) {
            if ($warn) {
                self::output(SetupMessages::sqlCacheRemoved);
            }
            (new Processor)->process(
                Expect::structure(['sql-cache' => Expect::anyOf(Expect::null(), Expect::bool(), Expect::string())]),
                ['sql-cache' => $data['sql-cache']]
            );
            unset($data['sql-cache']);
        }

        return $data;
    }

    /**
     * merges tools found in composer.json into the current data
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    protected function syncToolsWithComposer(array $data, ProjectContext $projectContext): array
    {
        $composer = new Composer($projectContext);

        return array_merge($composer->getToolsFromComposer(), $data);
    }

    private function suggestConfigKey(string $unknownKey): ?string
    {
        $allKeys = array_keys($this->taskRegistry->getAllTasks());
        $allKeys[] = 'customTasks';

        $bestMatch = null;
        $shortestDistance = -1;
        foreach ($allKeys as $key) {
            $distance = levenshtein($unknownKey, $key);
            if ($distance <= 3 && ($shortestDistance === -1 || $distance < $shortestDistance)) {
                $bestMatch = $key;
                $shortestDistance = $distance;
            }
        }

        return $bestMatch;
    }
}
