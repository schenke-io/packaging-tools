<?php

pest()->group('unit');
use Illuminate\Filesystem\Filesystem;
use SchenkeIo\PackagingTools\Contracts\MarkdownPieceInterface;
use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;
use SchenkeIo\PackagingTools\Markdown\MarkdownAssembler;
use SchenkeIo\PackagingTools\Markdown\Pieces\Badges;
use SchenkeIo\PackagingTools\Markdown\Pieces\Classes;
use SchenkeIo\PackagingTools\Markdown\Pieces\Skills;
use SchenkeIo\PackagingTools\Markdown\Pieces\Tables;
use SchenkeIo\PackagingTools\Markdown\Pieces\TOC;
use SchenkeIo\PackagingTools\Setup\ProjectContext;

it('Table throws exception on unsupported extension', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $table = new Tables;
    $table->fromFile('test.txt');
    $table->getContent($projectContext, '');
})->throws(PackagingToolException::class);

it('Table can parse csv and build table', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $table = new Tables;
    $csv = "col1,col2\nval1,val2";
    $md = $table->fromCsvString($csv, ',')->getContent($projectContext, '');
    expect($md)->toContain('| col1 | col2 |')
        ->and($md)->toContain('| val1 | val2 |');
});

it('Table fromFile works', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturnUsing(function ($path) {
        if (str_contains($path, 'composer.json')) {
            return json_encode(['name' => 'test/project']);
        }

        return "col1,col2\nval1,val2";
    });
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $table = new Tables;
    $md = $table->fromFile('test.csv')->getContent($projectContext, '');
    expect($md)->toContain('| col1 | col2 |');
});

it('Table handles empty lines in csv', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $table = new Tables;
    $csv = "col1,col2\n\nval1,val2\n";
    $md = $table->fromCsvString($csv, ',')->getContent($projectContext, '');
    expect($md)->toContain('| col1 | col2 |')
        ->and($md)->toContain('| val1 | val2 |');
});

it('can build a markdown with various components', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']), "# Heading 1\nContent");
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $filesystem->shouldReceive('put')->once()->with(Mockery::any(), Mockery::on(function ($content) {
        return str_contains($content, '# <a name="heading-1"></a>Heading 1') &&
               str_contains($content, '* [Heading 1](#heading-1)') &&
               str_contains($content, 'Manual content');
    }));

    $projectContext = new ProjectContext($filesystem);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    $mda->addMarkdown('file.md');
    $mda->addText('Manual content');
    $mda->toc();
    ob_start();
    $mda->writeMarkdown('output.md');
    ob_get_clean();
});

it('does not add anchors to headers inside code blocks', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $filesystem->shouldReceive('put')->once()->with(Mockery::any(), Mockery::on(function ($content) {
        return str_contains($content, '# <a name="real-header"></a>Real Header') &&
               ! str_contains($content, '<a name="fake-header"></a>');
    }));

    $projectContext = new ProjectContext($filesystem);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    $mda->addText("# Real Header\n```markdown\n# Fake Header\n```");
    ob_start();
    $mda->writeMarkdown('output.md');
    ob_get_clean();
});

it('assigns unique anchors and links repeated headings correctly', function () {
    $writtenContent = '';
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $filesystem->shouldReceive('put')->once()->andReturnUsing(function ($path, $content) use (&$writtenContent) {
        $writtenContent = $content;
    });

    $mda = new MarkdownAssembler('src_dir', new ProjectContext($filesystem));
    $mda->addText('# Packaging Tools');
    $mda->addText('# Packaging Tools');
    $mda->addText('# <a name="packaging-tools-2"></a>Existing anchor');
    $mda->addTableOfContents();

    ob_start();
    $mda->writeMarkdown('output.md');
    ob_get_clean();

    expect($writtenContent)->toContain('# <a name="packaging-tools"></a>Packaging Tools')
        ->and($writtenContent)->toContain('# <a name="packaging-tools-3"></a>Packaging Tools')
        ->and($writtenContent)->toContain('# <a name="packaging-tools-2"></a>Existing anchor')
        ->and($writtenContent)->toContain('* [Packaging Tools](#packaging-tools)')
        ->and($writtenContent)->toContain('* [Packaging Tools](#packaging-tools-3)')
        ->and($writtenContent)->toContain('* [Existing anchor](#packaging-tools-2)');
});

it('can add content from provider', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $filesystem->shouldReceive('put')->once();

    $projectContext = new ProjectContext($filesystem);

    $provider = Mockery::mock(MarkdownPieceInterface::class);
    $provider->shouldReceive('getContent')->andReturn('Provider Content');

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    $mda->addContentProvider($provider);

    ob_start();
    $mda->writeMarkdown('output.md');
    ob_get_clean();
});

it('can be initialized via init and creates directory', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true, false); // first for composer.json, second for md file
    $filesystem->shouldReceive('isDirectory')->andReturnUsing(function ($path) {
        if (str_contains($path, 'test-md')) {
            return false;
        }

        return true;
    });
    $filesystem->shouldReceive('makeDirectory')->once()->andReturn(true);
    $filesystem->shouldReceive('put')->atLeast()->once();
    $projectContext = new ProjectContext($filesystem);

    MarkdownAssembler::init('test-md', $projectContext);
    expect(true)->toBeTrue();
});

it('can use autoHeader with public repo', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'description' => 'test desc']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $projectContext = Mockery::mock(ProjectContext::class, [$filesystem])->makePartial();
    $projectContext->shouldReceive('isPublicRepository')->andReturn(true);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    $mda->autoHeader();
    expect(true)->toBeTrue();
});

it('renders autoHeader covers from the default or configured asset directory', function (?string $assetDirectory, string $expectedDirectory) {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->with('/root/composer.json')->once()->andReturn(true);
    $filesystem->shouldReceive('get')->with('/root/composer.json')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->with('/root/.packaging-tools.neon')->andReturn(false);
    $filesystem->shouldReceive('exists')->with('/root/'.$expectedDirectory.'/cover.png')->once()->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem, '/root');

    $assembler = new MarkdownAssembler('workbench/resources/md', $projectContext);
    if ($assetDirectory !== null) {
        $assembler->useAssetDirectory($assetDirectory);
    }
    $assembler->autoHeader();

    $blocks = (new ReflectionClass($assembler))->getProperty('blocks')->getValue($assembler);
    expect($blocks)->toContain('<img src="'.$expectedDirectory.'/cover.png" alt="cover" />');
})->with([
    [null, 'workbench/resources/md'],
    ['.github/readme', '.github/readme'],
]);

it('renders autoHeader covers from the configured asset directory when no directory is selected', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('exists')->with('/root/composer.json')->andReturn(true);
    $filesystem->shouldReceive('get')->with('/root/composer.json')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->with('/root/.packaging-tools.neon')->andReturn(true);
    $filesystem->shouldReceive('get')->with('/root/.packaging-tools.neon')->andReturn("assetDirectory: .github/readme\n");
    $filesystem->shouldReceive('exists')->with('/root/.github/readme/cover.png')->once()->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem, '/root');

    $assembler = new MarkdownAssembler('workbench/resources/md', $projectContext);
    $assembler->autoHeader();

    $blocks = (new ReflectionClass($assembler))->getProperty('blocks')->getValue($assembler);
    expect($blocks)->toContain('<img src=".github/readme/cover.png" alt="cover" />');
});

it('keeps Markdown fragment lookup in the source directory when assets are relocated', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->with('/root/composer.json')->andReturn(true);
    $filesystem->shouldReceive('get')->with('/root/composer.json')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('get')->with('/root/workbench/resources/md/header.md')->once()->andReturn('# Header');
    $projectContext = new ProjectContext($filesystem, '/root');

    $assembler = new MarkdownAssembler('workbench/resources/md', $projectContext);
    $assembler->useAssetDirectory('.github/readme')->addMarkdown('header.md');

    expect(true)->toBeTrue();
});

it('calls various piece methods', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    expect($mda->badges())->toBeInstanceOf(Badges::class)
        ->and($mda->classes())->toBeInstanceOf(Classes::class)
        ->and($mda->tables())->toBeInstanceOf(Tables::class)
        ->and($mda->toc())->toBeInstanceOf(TOC::class)
        ->and($mda->skills())->toBeInstanceOf(Skills::class);
});

it('can add an image', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    $mda->image('alt', 'path', 'url');
    expect(true)->toBeTrue();
});

it('can add skill overview', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $projectContext = new ProjectContext($filesystem);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    expect($mda->skillOverview())->toBeInstanceOf(Skills::class);
});

it('supports the requested fluent chain from an attached Markdown piece', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturnUsing(fn ($path) => str_ends_with($path, 'composer.json'));
    $filesystem->shouldReceive('files')->andReturn([]);
    $filesystem->shouldReceive('allFiles')->with('/root/src')->andReturn([]);
    $filesystem->shouldReceive('get')->with(Mockery::type('string'))->andReturnUsing(function ($path) {
        return match (basename($path)) {
            'composer.json' => json_encode(['name' => 'test/project']),
            'header.md' => '# Header',
            'usage.md' => '# Usage',
            default => '',
        };
    });
    $filesystem->shouldReceive('put')->once()->with('/root/README.md', Mockery::on(function ($content) {
        return str_contains($content, '* [Header](#header)') &&
            str_contains($content, '* [Usage](#usage)') &&
            strpos($content, '# <a name="header"></a>Header') < strpos($content, '# <a name="usage"></a>Usage');
    }));
    $projectContext = new ProjectContext($filesystem, '/root');

    $assembler = new MarkdownAssembler('docs', $projectContext);
    ob_start();
    try {
        $assembler->addTableOfContents()
            ->addMarkdown('header.md')
            ->badges()
            ->all()
            ->addMarkdown('usage.md')
            ->classes()
            ->all()
            ->writeMarkdown('README.md');
    } finally {
        ob_end_clean();
    }

    expect(true)->toBeTrue();
});

it('resolves a second badges block that is not extracted as the header badges', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $filesystem->shouldReceive('exists')->andReturnUsing(fn ($path) => str_ends_with($path, 'composer.json'));
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project']));
    $filesystem->shouldReceive('put')->once()->with('/root/README.md', Mockery::on(function ($content) {
        return str_contains($content, '[![Alpha](img/alpha.svg)](img/alpha.svg)') &&
            str_contains($content, '[![Beta](img/beta.svg)](img/beta.svg)') &&
            strpos($content, 'Alpha') < strpos($content, 'Beta');
    }));
    $projectContext = new ProjectContext($filesystem, '/root');

    $assembler = new MarkdownAssembler('docs', $projectContext);
    $assembler->badges()->local('Alpha', 'img/alpha.svg');
    $assembler->addText('# Middle');
    $assembler->badges()->local('Beta', 'img/beta.svg');
    ob_start();
    try {
        $assembler->writeMarkdown('README.md');
    } finally {
        ob_end_clean();
    }

    expect(true)->toBeTrue();
});

it('forwards each public assembler operation from an attached piece', function () {
    $assembler = Mockery::mock(MarkdownAssembler::class);
    $piece = new Classes($assembler);
    $provider = Mockery::mock(MarkdownPieceInterface::class);
    $provider->shouldReceive('getContent')->andReturn('content');
    $assembler->shouldReceive('skipWrittenBy')->once()->andReturnSelf();
    $assembler->shouldReceive('autoHeader')->once()->with('Title')->andReturnSelf();
    $assembler->shouldReceive('addMarkdown')->once()->with('header.md')->andReturnSelf();
    $assembler->shouldReceive('addTableOfContents')->once()->andReturnSelf();
    $assembler->shouldReceive('addText')->once()->with('text')->andReturnSelf();
    $assembler->shouldReceive('addContentProvider')->once()->with($provider)->andReturnSelf();
    $assembler->shouldReceive('badges')->once()->andReturn(new Badges($assembler));
    $assembler->shouldReceive('classes')->once()->andReturn(new Classes($assembler));
    $assembler->shouldReceive('tables')->once()->andReturn(new Tables($assembler));
    $assembler->shouldReceive('toc')->once()->andReturn(new TOC($assembler));
    $assembler->shouldReceive('skills')->once()->andReturn(new Skills($assembler));
    $assembler->shouldReceive('skillOverview')->once()->andReturn(new Skills($assembler));
    $assembler->shouldReceive('image')->once()->with('alt', 'image.png', '')->andReturnSelf();
    $assembler->shouldReceive('writeMarkdown')->once()->with('README.md');

    expect($piece->skipWrittenBy())->toBe($assembler)
        ->and($piece->autoHeader('Title'))->toBe($assembler)
        ->and($piece->addMarkdown('header.md'))->toBe($assembler)
        ->and($piece->addTableOfContents())->toBe($assembler)
        ->and($piece->addText('text'))->toBe($assembler)
        ->and($piece->addContentProvider($provider))->toBe($assembler)
        ->and($piece->badges())->toBeInstanceOf(Badges::class)
        ->and($piece->classes())->toBeInstanceOf(Classes::class)
        ->and($piece->tables())->toBeInstanceOf(Tables::class)
        ->and($piece->toc())->toBeInstanceOf(TOC::class)
        ->and($piece->skills())->toBeInstanceOf(Skills::class)
        ->and($piece->skillOverview())->toBeInstanceOf(Skills::class)
        ->and($piece->image('alt', 'image.png'))->toBe($assembler);
    $piece->writeMarkdown('README.md');
});

it('autoHeader handles missing cover.png', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'description' => 'test desc']));
    $filesystem->shouldReceive('exists')->andReturnUsing(function ($path) {
        if (str_contains($path, 'cover.png')) {
            return false;
        }

        return true;
    });
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $projectContext = Mockery::mock(ProjectContext::class, [$filesystem])->makePartial();
    $projectContext->shouldReceive('isPublicRepository')->andReturn(true);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    $mda->autoHeader();
    $filesystem->shouldReceive('put')->once()->with(Mockery::any(), Mockery::on(function ($content) {
        return str_contains($content, '<!-- cover.png not found in markdown directory -->');
    }));
    ob_start();
    $mda->writeMarkdown('output.md');
    ob_get_clean();
});

it('getInitialContent handles composer description and missing title block', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'description' => 'test desc']));
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $projectContext = new ProjectContext($filesystem);

    $mda = new MarkdownAssembler('src_dir', $projectContext);
    $filesystem->shouldReceive('put')->once()->with(Mockery::any(), Mockery::on(function ($content) {
        return str_contains($content, '> test desc');
    }));
    ob_start();
    $mda->writeMarkdown('output.md');
    ob_get_clean();
});

it('renders getInitialContent covers from the default or configured asset directory', function (?string $assetDirectory, string $expectedDirectory) {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('get')->andReturn(json_encode(['name' => 'test/project', 'description' => 'test desc']));
    $filesystem->shouldReceive('exists')->andReturnUsing(fn ($path) => str_ends_with($path, 'composer.json') || str_ends_with($path, $expectedDirectory.'/cover.png'));
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('files')->andReturn([]);
    $filesystem->shouldReceive('put')->once()->with('/root/README.md', Mockery::on(fn ($content) => str_contains($content, '![cover]('.$expectedDirectory.'/cover.png)')));
    $projectContext = new ProjectContext($filesystem, '/root');

    $assembler = new MarkdownAssembler('workbench/resources/md', $projectContext);
    if ($assetDirectory !== null) {
        $assembler->useAssetDirectory($assetDirectory);
    }
    ob_start();
    try {
        $assembler->writeMarkdown('README.md');
    } finally {
        ob_end_clean();
    }
})->with([
    [null, 'workbench/resources/md'],
    ['.github/readme', '.github/readme'],
]);

it('can be instantiated with default project context', function () {
    $mda = new MarkdownAssembler('src_dir');
    expect(true)->toBeTrue();
});
