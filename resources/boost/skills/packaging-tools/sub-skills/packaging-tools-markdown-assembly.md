---
name: packaging-tools-markdown-assembly
type: Agent Skill
title: packaging-tools-markdown-assembly
description: Assemble modular documentation and class references into a README
timestamp: 2026-06-29
---

# Markdown Assembler

## Purpose
Assemble modular documentation, class references, badges, and tables into a single README file.

## When to Use
Use when building or editing the script that generates `README.md` from modular source files. The assembler compiles badges, markdown partials, class docs, tables, and a table of contents into a single output file.

## Script location

`composer pack-to` does not generate a Markdown assembler script. Maintain the project-specific generator as source code; this package uses `workbench/MakeMarkdown.php` to regenerate its README.

Initialize source markdown files (creates `resources/md/` with placeholder files):

```php
MarkdownAssembler::init('resources/md');
```

## Minimal example

```php
use SchenkeIo\PackagingTools\Markdown\MarkdownAssembler;

$assembler = new MarkdownAssembler('resources/md');
$assembler->useAssetDirectory('.github/readme'); // optional; defaults to the markdown source directory

$assembler
    ->addTableOfContents()
    ->addMarkdown('header.md')
    ->badges()->all()
    ->addMarkdown('installation.md')
    ->addMarkdown('usage.md')
    ->classes()->all()
    ->writeMarkdown('README.md');
```

`MarkdownAssembler` takes the markdown source directory as its first argument. All `addMarkdown()` paths are relative to that directory.
`useAssetDirectory()` selects a separate project-relative directory for `cover.png` and automatically detected local badge SVGs; it does not change Markdown fragment lookup. When it is not called, the assembler uses the `assetDirectory` key from `.packaging-tools.neon` if set, otherwise the Markdown source directory.

## Assembler methods

| Method | Purpose |
|---|---|
| `addTableOfContents()` | Inserts a linked TOC (auto-generated from all headings) |
| `addMarkdown(string $file)` | Includes a markdown file from the source directory |
| `addText(string $content)` | Inlines raw markdown text |
| `autoHeader(?string $title)` | Auto-generates title, description, cover image, and all badges |
| `skipWrittenBy()` | Omits the "DO NOT EDIT" header comment and footer |
| `image(string $alt, string $path, string $url)` | Adds a linked image |
| `addContentProvider(MarkdownPieceInterface $provider)` | Adds a custom content block |
| `writeMarkdown(string $filepath)` | Assembles and writes the final file |

## Badges: `badges()`

```php
$assembler->badges()->all();                             // all auto-detected badges
$assembler->badges()->version(BadgeStyle::Flat);
$assembler->badges()->test('run-tests.yml');
$assembler->badges()->download(BadgeStyle::FlatSquare);
$assembler->badges()->php();
$assembler->badges()->local('My Badge', 'resources/md/svg/my-badge.svg');
$assembler->badges()->forge(hash: 'abc', server: 1, site: 2, date: 1, label: 1);
```

`all()` automatically includes local SVG badges from `$assetDirectory/svg/` and remote badges (version, downloads, tests, php) detected from `composer.json`. Without `useAssetDirectory()`, `$assetDirectory` comes from the configured `assetDirectory` key, falling back to the Markdown source directory. Paths passed to `local()` remain explicit and are not rewritten.

When generating local badges separately, `MakeBadge::auto()` accepts the same optional asset directory; without it, badge SVGs retain the existing Markdown source directory behavior:

```php
MakeBadge::auto(assetDirectory: '.github/readme');
```

## Classes: `classes()`

Documents PHP classes by extracting PHPDoc and method signatures:

```php
$assembler->classes()->all();                            // all classes in src/
$assembler->classes()->add(MyClass::class);              // single class
$assembler->classes()->glob('src/Models/*.php');         // glob pattern
$assembler->classes()->custom(MyClass::class, fn($data) => "## {$data->name}");
```

Only classes with `@markdown` in their PHPDoc or significant documentation are rendered.

## Tables: `tables()`

```php
$assembler->tables()->fromFile('data/table.csv');
$assembler->tables()->fromCsvString($csv, ',');
$assembler->tables()->fromArray([['Col1', 'Col2'], ['a', 'b']]);
```

## Skills: `skills()`

```php
$assembler->skills()->all();                             // all skills in resources/boost/skills/
$assembler->skills()->add('my-skill-name');              // specific skill
$assembler->skillOverview();                             // summary table (name + description)
```

The package README no longer embeds skills. The project's README generator does not call `skills()` or `skillOverview()`; guidelines are produced from a separate `Pieces\Skills` object instead:

```php
(new Skills)->all()->writeGuidelines(new ProjectContext, 'resources/boost/guidelines/core.blade.php');
```

The assembler methods remain available for consumers who want to embed skills in their own README.

## Failures

The project's Markdown generator script does not catch assembly exceptions. A failure therefore exits nonzero, and `composer markdown` or `composer release` fails instead of passing. Only badge-generation exceptions in `MakeBadge::auto()` are skipped; see the badges sub-skill.

## Table of Contents

The TOC is auto-built from all `#` headings across all assembled blocks. Use `addTableOfContents()` to place a placeholder; it is replaced with the full linked TOC at write time. Heading anchors (`<a name="...">`) are injected automatically.
