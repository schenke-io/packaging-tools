<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use SchenkeIo\PackagingTools\Markdown\MarkdownAssembler;
use SchenkeIo\PackagingTools\Markdown\Pieces\Classes;
use SchenkeIo\PackagingTools\Setup\ProjectContext;
use Symfony\Component\Finder\SplFileInfo;

it('Classes piece can add a class and get content', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_contains($path, 'composer.json')) {
            return json_encode(['name' => 'test/project']);
        }

        return 'markdown content';
    });
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $classes = new Classes;
    $classes->add(MarkdownAssembler::class);
    $md = $classes->getContent($projectContext, 'markdown_dir');

    expect($md)->toContain('### MarkdownAssembler');
});

it('Classes piece can use custom callback', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $classes = new Classes;
    $classes->custom(MarkdownAssembler::class, function ($data) {
        return 'Custom: '.$data['short'];
    });
    $md = $classes->getContent($projectContext, 'markdown_dir');

    expect($md)->toBe('Custom: MarkdownAssembler');
});

it('Classes piece can use glob to add classes', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $reflection = new ReflectionClass(MarkdownAssembler::class);
    $assemblerPath = $reflection->getFileName();

    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) use ($assemblerPath) {
        if (str_contains($path, 'composer.json')) {
            return json_encode(['name' => 'test/project']);
        }
        if ($path == $assemblerPath) {
            return file_get_contents($assemblerPath);
        }

        return 'markdown content';
    });
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('glob')->andReturn([$assemblerPath]);
    $filesystem->shouldReceive('fullPath')->andReturnArg(0);

    $projectContext = new ProjectContext($filesystem);

    $classes = new Classes;
    $classes->glob('src/Markdown/*.php');
    $md = $classes->getContent($projectContext, 'markdown_dir');

    expect($md)->toContain('### MarkdownAssembler');
});

it('Classes piece can use all() to add classes', function () {
    $classes = new Classes;
    $classes->all();

    $reflection = new ReflectionClass($classes);
    $property = $reflection->getProperty('buffer');
    $buffer = $property->getValue($classes);

    expect($buffer)->toContain(['type' => 'all', 'value' => 'src']);
});

it('Classes piece recursively discovers php files in deterministic order without duplicates or links', function () {
    $makeFile = function (string $path, bool $isLink = false): SplFileInfo {
        $file = Mockery::mock(SplFileInfo::class);
        $file->shouldReceive('getExtension')->andReturn(pathinfo($path, PATHINFO_EXTENSION));
        $file->shouldReceive('getPathname')->andReturn($path);
        $file->shouldReceive('isLink')->andReturn($isLink);

        return $file;
    };
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->with('/root/composer.json')->andReturn(true);
    $filesystem->shouldReceive('get')->with('/root/composer.json')->once()->ordered()->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('allFiles')->with('/root/src')->once()->andReturn([
        $makeFile('/root/src/Link.php', true),
        $makeFile('/root/src/Nested/B.php'),
        $makeFile('/root/src/A.php'),
        $makeFile('/root/src/A.php'),
        $makeFile('/root/src/ignored.md'),
    ]);
    $filesystem->shouldReceive('get')->with('/root/src/A.php')->once()->ordered()->andReturn('<?php class MarkdownClassDiscoveryRootFixture {}');
    $filesystem->shouldReceive('get')->with('/root/src/Nested/B.php')->once()->ordered()->andReturn('<?php class MarkdownClassDiscoveryNestedFixture {}');
    $projectContext = new ProjectContext($filesystem, '/root');

    $markdown = (new Classes)->all()->getContent($projectContext, 'docs');

    expect($markdown)->toContain('### MarkdownClassDiscoveryRootFixture')
        ->toContain('### MarkdownClassDiscoveryNestedFixture')
        ->and(strpos($markdown, '### MarkdownClassDiscoveryRootFixture'))
        ->toBeLessThan(strpos($markdown, '### MarkdownClassDiscoveryNestedFixture'));
});

it('Classes piece handles an empty recursive source tree', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->with('/root/composer.json')->andReturn(true);
    $filesystem->shouldReceive('get')->with('/root/composer.json')->once()->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('allFiles')->with('/root/src')->once()->andReturn([]);
    $projectContext = new ProjectContext($filesystem, '/root');

    expect((new Classes)->all()->getContent($projectContext, 'docs'))->toBe('');
});

it('Classes piece handles a missing recursive source directory', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->with('/root')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->with('/root/src')->andReturn(false);
    $filesystem->shouldReceive('exists')->with('/root/composer.json')->andReturn(true);
    $filesystem->shouldReceive('get')->with('/root/composer.json')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldNotReceive('allFiles');
    $projectContext = new ProjectContext($filesystem, '/root');

    expect((new Classes)->all()->getContent($projectContext, 'docs'))->toBe('');
});

it('unattached pieces explain that assembler forwarding is unavailable', function () {
    (new Classes)->addMarkdown('header.md');
})->throws(LogicException::class, 'not attached to a MarkdownAssembler');

class MarkdownClassDiscoveryRootFixture {}

class MarkdownClassDiscoveryNestedFixture {}
