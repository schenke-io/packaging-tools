---
name: packaging-tools-badges
type: Agent Skill
title: packaging-tools-badges
description: Generate SVG badges for project metrics
timestamp: 2026-06-29
---

# Badges

## Purpose
Generate SVG badges for project metrics including coverage, PHP version, and more.

## When to Use
Use when you need to generate or update SVG badge files for a project's README, or when adding badge configuration to a Markdown assembler script.

## Quick start

Generate all auto-detected badges at once:

```bash
composer pack-to badges
```

This calls `MakeBadge::auto()`, which scans for known source files (clover.xml, phpstan.neon, infection-report.json, composer.json) and writes SVG files under the selected asset directory's `svg/`. Without an override, it retains the existing Markdown source directory behavior. The package's `composer badges` command uses `.github/readme/`; consumer-level `composer pack-to badges` keeps its default source directory.

Select a project-relative directory when generating badges separately:

```php
MakeBadge::auto(assetDirectory: '.github/readme');
```

## Auto-detected badge types

| Badge | Source | Detection |
|---|---|---|
| Coverage | clover.xml | path from phpunit.xml |
| PhpStan | phpstan.neon / phpstan.neon.dist | auto-discovered |
| Infection | infection-report.json | auto-discovered |
| PHP version | composer.json | `require.php` constraint |
| Latest version | composer.json | package name → Packagist |
| Downloads | composer.json | package name → Packagist |
| Laravel version | composer.json | `require.laravel/framework` |
| Tests | composer.json | GitHub repo → Actions |
| License | composer.json | `license` field |

## PHP API

```php
use SchenkeIo\PackagingTools\Badges\MakeBadge;

// auto-generate all detected badges
MakeBadge::auto();

// generate specific badges (path optional, auto-detected when omitted)
MakeBadge::makeCoverageBadge();                          // from clover.xml
MakeBadge::makePhpStanBadge(color: '2563eb');            // blue by default
MakeBadge::makeInfectionBadge();
MakeBadge::makePhpVersionBadge();

// with explicit paths
MakeBadge::makeCoverageBadge('build/logs/clover.xml');
MakeBadge::makePhpStanBadge('phpstan.neon', '16a34a');

// custom badge
MakeBadge::define('My Label', 'passing', '27AE60')
    ->store('resources/md/svg/my-badge.svg');
```

`store()` signature: `store(?string $filepath = null, ?BadgeStyle $style = null)`. When `$filepath` is null, the badge is stored at `$markdownDir/svg/{subject-slug}.svg`.

## Badge styles

```php
use SchenkeIo\PackagingTools\Enums\BadgeStyle;

BadgeStyle::Flat          // flat (default)
BadgeStyle::FlatSquare    // flat-square
BadgeStyle::Plastic       // plastic
BadgeStyle::ForTheBadge   // for-the-badge
```

## Forge badge (requires explicit parameters)

The Forge deployment badge is not auto-detected and must be added via the Markdown assembler:

```php
$assembler->badges()->forge(
    hash: 'your-hash',
    server: 123456,
    site: 654321,
    date: 1,   // 1 = show date, 0 = hide
    label: 1   // 1 = show label, 0 = hide
);
```
