<?php

use SchenkeIo\PackagingTools\Workbench\MakeMarkdown;

pest()->group('unit');

function markdownProject(bool $withHeader): string
{
    $sourceRoot = dirname((new ReflectionClass(MakeMarkdown::class))->getFileName(), 2);
    $project = $sourceRoot.'/.ai/tmp/markdown-'.bin2hex(random_bytes(8));

    mkdir($project.'/workbench/resources/md', 0755, true);
    mkdir($project.'/resources/boost/guidelines', 0755, true);
    mkdir($project.'/resources/boost/skills/packaging-tools', 0755, true);
    file_put_contents($project.'/composer.json', json_encode([
        'name' => 'example/markdown-project',
        'description' => 'Isolated Markdown project',
        'type' => 'library',
    ]));
    symlink($sourceRoot.'/resources/boost/skills/packaging-tools/SKILL.md', $project.'/resources/boost/skills/packaging-tools/SKILL.md');
    symlink($sourceRoot.'/resources/boost/skills/packaging-tools/sub-skills', $project.'/resources/boost/skills/packaging-tools/sub-skills');

    if ($withHeader) {
        copy($sourceRoot.'/workbench/resources/md/header.md', $project.'/workbench/resources/md/header.md');
        mkdir($project.'/workbench/resources/md/Markdown');
        copy($sourceRoot.'/workbench/resources/md/Markdown/MarkdownAssembler.md', $project.'/workbench/resources/md/Markdown/MarkdownAssembler.md');
    }

    return $project;
}

function runMarkdownProject(string $project): array
{
    $sourceRoot = dirname((new ReflectionClass(MakeMarkdown::class))->getFileName(), 2);
    $code = 'require '.var_export($sourceRoot.'/vendor/autoload.php', true).'; '.MakeMarkdown::class.'::run();';
    $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $project);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $output, $error];
}

it('exits nonzero when markdown assembly fails', function () {
    $project = markdownProject(false);

    [$status, $output, $error] = runMarkdownProject($project);

    expect($status)->not->toBe(0)
        ->and($output.$error)->toContain('header.md')
        ->and(file_exists($project.'/README.md'))->toBeFalse();
});

it('generates guidelines without embedding package skills in the readme', function () {
    $project = markdownProject(true);

    [$status, $output, $error] = runMarkdownProject($project);

    expect($status)->toBe(0, $output.$error)
        ->and($output.$error)->not->toContain('ERROR:')
        ->and(file_exists($project.'/README.md'))->toBeTrue();
    $readme = file_get_contents($project.'/README.md');
    $guidelines = file_get_contents($project.'/resources/boost/guidelines/core.blade.php');

    expect($readme)->not->toContain('[packaging-tools](resources/boost/skills/packaging-tools/SKILL.md)')
        ->not->toContain('This skill provides a set of tools to simplify publishing GitHub packages')
        ->not->toContain('## Skills: `skills()`')
        ->toContain('composer pack-to')
        ->toContain('MakeBadge')
        ->toContain('MarkdownAssembler')
        ->and($guidelines)->toContain('## example/markdown-project')
        ->toContain('- packaging-tools: Tools to simplify publishing github packages');
});
