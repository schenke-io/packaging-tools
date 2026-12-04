# Changelog

## Unreleased

### Breaking Changes

- Removed the unused `MakerScriptBuilder`, `ReflectionProvider`, and unregistered `PackagingToolsServiceProvider` APIs.
- Removed `ClassReader::getSkillData()` and the associated `@skill` class-data convention.
- Removed `PackagingToolException::privateRepositoryNotSupported()` and unused `SetupMessages` cases.
- Removed `Composer::setCommands()`, `setPackages()`, and `setAddPackages()` and the package's empty `scripts.add` and `scripts.migrations` entries. Existing consumer-defined `scripts.add` entries remain preserved.
- Removed the unsupported Laravel version badge and its SVG asset.