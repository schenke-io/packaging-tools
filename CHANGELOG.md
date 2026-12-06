# Changelog

## v0.5.0

### Breaking Changes

- Removed the public SQL-cache APIs (`SqlCache`, `SqlCacheDefinition`, and the `LoadsSeededSql` trait). The `sql-cache` configuration key is ignored with a one-release warning and will be rejected in a later release.
- `composer pack-to` rejects unknown arguments and more than one argument with an exception; only `config`, `update`, and `badges` are accepted.
- `composer pack-to update` no longer overwrites an existing `migrations` script; it is preserved, and only missing or differing non-migration scripts are added or replaced.
- Migration generation clears the migrations directory before generating, ignores a failed generator call, and sets generated migration files to read-only (`0444`).
- Removed the unused `MakerScriptBuilder`, `ReflectionProvider`, and unregistered `PackagingToolsServiceProvider` APIs.
- Removed `ClassReader::getSkillData()` and the associated `@skill` class-data convention.
- Removed `PackagingToolException::privateRepositoryNotSupported()` and unused `SetupMessages` cases.
- Removed `Composer::setCommands()`, `setPackages()`, and `setAddPackages()` and the package's empty `scripts.add` and `scripts.migrations` entries. Existing consumer-defined `scripts.add` entries remain preserved.
- Removed the unsupported Laravel version badge and its SVG asset.
- Removed the Poser constructor-reflection shim and the flat-style fallback; badge rendering now requires `badges/poser` `^3.4` and reports skipped badge failures with their type and reason.
- Made `Config` and `ProjectContext` constructor contracts explicit, replaced `Requirements` magic properties with `requirePackages()` and `devPackages()`, and removed the cwd-relative autoload include from `Setup.php`.

### Added

- Added the `assetDirectory` setting to `.packaging-tools.neon`, a project-relative directory for cover and badge assets. It defaults to `null`, which uses the Markdown source directory.

### Fixed

- Badge generation (`MakeBadge`) and Markdown assembly (`MarkdownAssembler`) now read the configured `assetDirectory`, so badges and cover images are written to and referenced from the configured location.
- The `badges` setup task now runs `Setup::badges` instead of calling `Config` directly.

### Upgrade Instructions

- Remove the `sql-cache` key from `.packaging-tools.neon`, any obsolete SQL-cache Composer script, `@sql-cache` references, and `LoadsSeededSql` trait usage.
- Run `composer pack-to update` after upgrading to refresh package-managed Composer scripts; review any preserved `migrations` script manually.
- Use only `config`, `update`, or `badges` as arguments to `composer pack-to`.

## v0.4.0

### Breaking Changes

- Requires Laravel 13.24 or newer: all `illuminate/*` packages are now `^13.24`, so Laravel 12 support was removed.

### Added

- Declared `illuminate/console`, `illuminate/contracts`, `illuminate/database`, and `illuminate/support` as explicit requirements, all at `^13.24`.
- Added `symfony/finder` (`^7.1 || ^8.0`) as a dev dependency.

### Changed

- Widened `symfony/console` to `^7.1 || ^8.0`.
- Ignored the `.claude` directory in `.gitignore` and removed the `.claude/skills` files from the repository.
- Improved the test suite.

### Fixed

- The `Tables` Markdown piece parses CSV rows without a quote character, so quotes inside table cells are kept as written.

## v0.3.0

### Breaking Changes

- Requires PHP `^8.4` (previously `^8.3`).
- Renamed the Composer script `setup` to `pack-to`.
- Moved `kitloong/laravel-migrations-generator` to `require-dev` and listed it in `suggest`, so it is no longer a runtime dependency.

### Added

- Added Laravel 13 support (`illuminate/filesystem` and `illuminate/http` `^12.61.1 || ^13.0`).
- Added a private repository mode for automatic badge generation, which `MarkdownAssembler` and the `Badges` piece now honour.
- Added the `badges` setup task (`BadgeDefinition`), with a matching `badges` Composer script, and a `speed` Composer script.
- Added the `sql-cache` configuration key, which accepts `true` for the default path or a custom SQL file path.
- Added automatic anchors for headings in assembled Markdown, so the table of contents links to named targets.
- Added the `packaging-tools` Laravel Boost skill with sub-skills for badges, guidelines, imported migrations, Markdown assembly, setup, skill design, and speed seeding.

### Changed

- Raised the `badges/poser` requirement to `^3.3` and the dev tooling to PHPUnit `^13.0` and Pest `^5.0`, and added Paratest and `phpstan/phpstan-phpunit`.
- Removed the `File` facade from the codebase and reworked the setup definitions, `Requirements`, `MigrationHelper`, and `TaskRegistry` internals.
- Reworked the Boost skills into kebab-case names and simplified their headers.
- Clarified the comments in `.packaging-tools.neon` for the `coverage`, `markdown`, `migrations`, `quick`, `release`, and `test` keys.

### Fixed

- `MakeBadge` falls back to the Flat style when the For-the-Badge template is not available, instead of failing.
- The `Skills` Markdown piece renders each skill separately and uses the skill `title` metadata for its links.

## v0.2.0

### Added

- Added Laravel Boost integration with guidelines (`resources/boost/guidelines/core.blade.php`) and skills for badges, guidelines, imported migrations, Markdown assembly, setup, and speed seeding.
- Added the `Skills` Markdown piece, which scans `resources/boost/skills/` and renders the skill overview into generated documentation.
- Added skill metadata reading to `ClassReader`, so classes can declare their skill data.

### Changed

- Reworked the README and the workbench Markdown sources for the new Laravel Boost documentation.

## v0.1.0

### Breaking Changes

- Requires PHP `^8.3` and Laravel 12 (`illuminate/filesystem` and `illuminate/http` `^12.0`); Laravel 11 support was removed.
- Renamed the `check` configuration key and Composer script to `quick`, and removed the `dev` key and the `DeveloperMenu` script.
- Removed the Markdown traits (`MarkdownBadges`, `MarkdownClasses`, `MarkdownTables`, `TableOfContents`), the `Table` class, and the legacy `Setup\Base`, `Setup\Definition`, and `Setup\Tasks` classes in favour of the new pieces and task registry.

### Added

- Added the `.packaging-tools.neon` keys `infection`, `migrations`, and `customTasks` for custom setup tasks.
- Added the `migrations` setup task, which generates database migrations from an existing database via `kitloong/laravel-migrations-generator`.
- Added badge drivers for coverage (Clover), GitHub tests, Infection, PHPStan, downloads, release version, Laravel version, and license.
- Added the Markdown pieces `Badges`, `Classes`, `TOC`, and `Tables`, plus `MakerScriptBuilder` for generating Composer scripts.
- Added `ProjectContext`, `TaskRegistry`, `MigrationCleaner`, and a `PackagingToolException` class with typed error messages.

### Changed

- Reworked the setup definitions (analyse, coverage, group, markdown, pint, test) and the `Config` and `Composer` handling for the new configuration keys.
- Moved the Markdown sources from `resources/md` to `workbench/resources/md` and rewrote the README around the new configuration.
- Raised the dev tooling to PHPUnit `^12.3`, Pest `^4.2`, Larastan `^3.5`, and Pint `^1.24`, and made `composer coverage` run in parallel.
