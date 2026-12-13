# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

- `[Unreleased]` for upcoming features.
- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities

## [2.0.0] - 2026.12.13

### Added

- Added tests, static analysis and GitHub Actions workflow

### Changed

- **Breaking:** Moved `Encryptor` dependency to be passed in via the class constructor
- Updated minimum PHP version to 8.2
- Updated dependencies
- `hasPermission` now compares permissions as strings, consistent with `hasAnyPermissions` and `hasAllPermissions`
- Improved `UserServiceFilters` template tag parsing performance
- `isLoggedIn` only triggers the `user.refresh` event once until the next login or logout

### Fixed

- Fixed `login` leaving a partially logged-in session when the refresh token could not be encrypted
- Fixed `refresh` triggering the `user.refresh` event with an empty refresh cookie
- Fixed possible infinite recursion when a `user.refresh` subscriber checks if a user is logged in
- Fixed PHP warning when a template tag is closed without being opened
- Fixed previous exception not being passed to thrown exceptions

### Security

- The session ID is regenerated on `login` to prevent session fixation
- Template tags fail closed: a `UserServiceException` is thrown if the template tags cannot be parsed,
  rather than returning the content unfiltered

## [1.2.0] - 2026.05.14

### Changed

- Updated regex in `UserServiceFilters` to support nested template tags

## [1.1.1] - 2026.01.08

### Changed

- Updated cookies to ensure they are removed in the same manner they are set.

## [1.1.0] - 2025.11.04

### Changed

- Ensure a refresh attempt is performed if a user is not logged in.

## [1.0.0] - 2025.03.07

### Added

- Initial release.