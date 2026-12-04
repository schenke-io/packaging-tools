# Changelog

## Unreleased

### Breaking Changes

- Removed the unused `MakerScriptBuilder`, `ReflectionProvider`, and unregistered `PackagingToolsServiceProvider` APIs.
- Removed `ClassReader::getSkillData()` and the associated `@skill` class-data convention.
- Removed `PackagingToolException::privateRepositoryNotSupported()` and unused `SetupMessages` cases.
- Removed `Composer::setCommands()`, `setPackages()`, and `setAddPackages()` and the package's empty `scripts.add` and `scripts.migrations` entries. Existing consumer-defined `scripts.add` entries remain preserved.
- Removed the unsupported Laravel version badge and its SVG asset.
- Removed the Poser constructor-reflection shim and the flat-style fallback; badge rendering now requires `badges/poser` `^3.4` and reports skipped badge failures with their type and reason.
- Made `Config` and `ProjectContext` constructor contracts explicit, replaced `Requirements` magic properties with `requirePackages()` and `devPackages()`, and removed the cwd-relative autoload include from `Setup.php`.