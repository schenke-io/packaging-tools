<?php

namespace SchenkeIo\PackagingTools\Workbench;

require_once __DIR__.'/../vendor/autoload.php'; // important

use SchenkeIo\PackagingTools\Badges\MakeBadge;
use SchenkeIo\PackagingTools\Markdown\MarkdownAssembler;
use SchenkeIo\PackagingTools\Markdown\Pieces\Skills;
use SchenkeIo\PackagingTools\Setup\Config;
use SchenkeIo\PackagingTools\Setup\ProjectContext;
use SchenkeIo\PackagingTools\Setup\TaskRegistry;

/*
 * this script makes the package itself and tests its functionality
 */

class MakeMarkdown
{
    public static function runBadges(mixed $event = null): void
    {
        $projectContext = $event instanceof ProjectContext ? $event : null;
        MakeBadge::auto($projectContext, '.github/readme');
    }

    public static function run(mixed $event = null): void
    {
        MakeBadge::auto(null, '.github/readme');

        $markdownAssembler = new MarkdownAssembler('workbench/resources/md');
        $markdownAssembler->useAssetDirectory('.github/readme');
        $markdownAssembler->autoHeader('Packaging Tools');

        $markdownAssembler->addMarkdown('header.md');

        $markdownAssembler->toc();

        (new Skills)->all()->writeGuidelines(new ProjectContext, 'resources/boost/guidelines/core.blade.php');

        $table[] = ['key', 'description'];
        $taskRegistry = new TaskRegistry;
        foreach ($taskRegistry->getAllTasks() as $name => $task) {
            $table[] = [$name, $task->explainConfig()];
        }
        $markdownAssembler->tables()->fromArray($table);

        $markdownAssembler->classes()
            ->add(MarkdownAssembler::class)
            ->add(MakeBadge::class)
            ->add(Config::class);

        $markdownAssembler->writeMarkdown('README.md');

        echo "Markdown and badge generation completed successfully.\n";

    }
}
