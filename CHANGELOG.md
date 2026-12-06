# Changelog

All notable changes to `soukar/larepo` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [v0.3.0] - 2026-12-06

### Security
- **Multi-tenant / Global Scope cache isolation in `ProxyRepository::findById()`**: Cache keys now include the model's scoped query SQL (`whereKey()`), preventing cross-tenant or soft-deleted record leakage when Eloquent Global Scopes are active.
- **Deterministic closure & object hashing in `ProxyRepository`**: Replaced `spl_object_id()` in cache key generation with recursive structural hashing (supporting `UnitEnum`, `Model`, `DateTimeInterface`, `DataObjectTransfer`, `Arrayable`, `JsonSerializable`, `Stringable`, and plain object properties with cycle protection), eliminating cross-call cache collisions caused by `spl_object_id` reuse.

### Fixed
- **`ProxyRepository::findById()` array ID support**: Safely handles arrays of IDs (e.g. `findById([1, 2])`) without throwing `Array to string conversion` or colliding cache keys.
- **Relation-aware caching across all read methods**: `findById()`, `findWhere()`, and `getData()` now include eager-loaded relations in their cache keys, preventing collisions between calls with different `$relations`.
- **Parameterized scopes caching**: Fixed `Array to string conversion` when caching queries with parameterized scopes.
- **Cache invalidation ordering on `delete()`**: `ProxyRepository::delete()` now deletes the record first and only flushes cache tags when deletion succeeds.
- **Non-taggable cache stores**: Gracefully bypasses tagged caching on non-taggable stores (such as `file` or `database`) instead of throwing `BadMethodCallException`.
- **Environment string & interval TTL handling**: `larepo.cache.ttl` now honors numeric strings from `.env` (e.g. `'3600'`), `DateTimeInterface`, `DateInterval`, and treats `0` as cache bypass instead of silently falling back to `rememberForever()`.
- **`Repository::getWhere()` & `getWhereQuery()`**:
  - Implemented `whereDoesNotHaveRelations` (previously ignored).
  - Fixed direct `Repository::getWhere()` forwarding `$scopes` to `getWhereQuery()`.
  - Fixed scope invocation bug (`is_array($key)`) so indexed, single-value, and array-argument scopes all work.
  - Added associative `orderBy` support (`['created_at' => 'desc']`) alongside existing tuple and column forms.
  - Implemented `Repository::findWhere()` directly on `Repository`.
- **`Repository::update()` & `delete()`**:
  - `update()` now respects custom primary keys via `$model->getKeyName()` instead of hardcoding `id`.
  - `delete()` safely returns `false` for non-existent IDs instead of throwing on `null`, and wraps `relationsToDelete` + model deletion in a database transaction.
- **`RepositoryQueryService::whereQuery()`**:
  - Added support for list-style filters (`['views', '>=', 100]`), `Closure` filters, and associative arrays or `Closure`s inside `and` / `or` operands without PHP 8 named-parameter errors.
  - Safely skips empty filter arrays and non-iterable inputs.
- **`DataObjectTransfer` & `ClassUtilService`**:
  - Used late static binding (`static::fromArray()`) in `fromRequest()`.
  - Supported union types (including nullable/union nested DTOs), constructors with required parameters, PHP 8.1+ `readonly` properties with promoted defaults, and `public`/`protected`/`private` non-static custom setters.
  - Fixed `toArray()` to recursively serialize nested DTOs inside arrays without leaking `private` properties.
- **`RepositoryServiceProvider`**:
  - Recursively scans subdirectories under `config('larepo.interfaces.path')` and ignores non-PHP files.
  - Uses `Str::replaceLast('Interface', 'Proxy', ...)` (with fallback to legacy `Str::replace` naming for `v0.2.2` compatibility) and checks class/interface existence before binding.
  - Falls back to package defaults if registered before `LarepoServiceProvider` without a published config file.
- **Generators & Routes**:
  - Fixed `RoutesGeneratorService` generating invalid `Route::resources()` instead of `Route::resource()` for `--view` routes, corrected `prefix()` chaining order, prevented duplicate route appends, and handled missing `routes/api.php` (Laravel 11+) gracefully.
  - Fixed `MakeCrudCommand`, `MakeDTOCommand`, and `MakeRepositoryCommand` exit codes, descriptions, and `PromptsForMissingInput` support.
  - Fixed `FileAlreadyExistsException` and `ModelDoesNtExistsException` overwriting custom messages.
- **Full `v0.2.2` Backward Compatibility**: Preserved `ApiResponse::successResponse($data, $message = null)` signature (reading optional 3rd HTTP status code argument dynamically) so existing child controllers overriding it compile without errors.

### Added
- **Laravel Boost & AI Agent Skill Support**:
  - Added `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/larepo-development/SKILL.md` for automatic discovery via `php artisan boost:install` / `boost:update`.
  - Added fallback `php artisan larepo:skill` command supporting `ai`, `agents`, `antigravity`, `claude`, `codex`, `copilot`, `cursor`, `gemini`, `junie`, custom `--path`, and `--force`.
- **Configurable cache & model settings** in `config/larepo.php` (`cache.enabled`, `cache.store`, `cache.ttl`, `cache.use_fqcn_tags`, `models.namespace`, `models.path`).
- **Publishable stubs** via `php artisan vendor:publish --tag="larepo-stubs"` (overrides resolved from `stubs/larepo/`).
- **`ProxyRepository::__call()`** forwarding for custom repository methods.
- **`ModelDoesNotExistException`** (extends `ModelDoesNtExistsException` for BC).
- **`DataLimitService::getCacheSuffix()`** and **`ResourceService::generateResourceFile()`**.
- **Comprehensive PHPUnit test suite** (41 tests, 168 assertions) and GitHub Actions CI matrix across PHP `8.1`–`8.4` and Laravel `10.*`–`13.*`.
- **`.gitattributes` and `.gitignore`** to exclude dev/test files from Packagist distributions and untrack previously committed `vendor/`, `.idea/`, and `composer.lock`.

### Changed
- Updated `composer.json` with explicit PHP `^8.1` and Laravel `^10.15|^11.0|^12.0|^13.0` (`illuminate/*`) constraints and `"type": "library"`.
- Updated `ApiResponse::successResponse()` to support any `ResourceCollection` wrapping a `LengthAwarePaginator` and an optional 3rd HTTP status code argument.
- `DataLimitService` now throws `InvalidArgumentException` for unsupported limit types and safely falls back to defaults when config values are `null`.
- Improved `DTO.stub` with PHP 8.4-compatible explicit `?FormRequest $request = null` signatures.

### Deprecated
- `DataLimitService::getCaheSuffix()` — use `getCacheSuffix()` instead.
- `ResourceService::generateRequestFile()` — use `generateResourceFile()` instead.
- `ModelDoesNtExistsException` — use `ModelDoesNotExistException` instead.

### Upgrade Notes (from `v0.2.x`)
- Run `php artisan cache:clear` once after deploying to flush legacy cache keys previously stored with `rememberForever()`.
- Review any existing queries that previously passed `whereDoesNotHaveRelations` or direct `Repository::getWhere(..., scopes: ...)`, as both now execute properly.

---

## [v0.2.2] - 2025-06-20

### Added
- Support for JSON Resource generation in `larepo:crud`.

## [v0.2.1] - 2025-06-20

### Fixed
- File system path handling on Linux environments.

## [v0.2] - 2025-05-28

### Added
- Full CRUD generator command (`larepo:crud`), controller/request/route generation services, and stubs.

[v0.3.0]: https://github.com/mo-soukar/larepo/compare/v0.2.2...v0.3.0
[v0.2.2]: https://github.com/mo-soukar/larepo/compare/v0.2.1...v0.2.2
[v0.2.1]: https://github.com/mo-soukar/larepo/compare/v0.2...v0.2.1
[v0.2]: https://github.com/mo-soukar/larepo/releases/tag/v0.2
