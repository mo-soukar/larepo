# Larepo

Larepo is a Laravel package for implementing the **Repository Pattern**, **Proxy Caching**, **Data Transfer Objects (DTOs)**, and **CRUD Scaffolding** cleanly and consistently across Laravel applications.

## Features

- **Repository Pattern**: Abstract Eloquent queries, filtering, relations, scopes, joins, ordering, and pagination behind clean interfaces.
- **Transparent Proxy Caching**: Opt-in per-repository caching via the `ShouldCache` marker interface, with automatic cache invalidation on writes and related-model cache flushing via `RepositoryHasRelatedModels`.
- **Automatic Interface-to-Proxy Binding**: `RepositoryServiceProvider` automatically binds generated repository interfaces to their corresponding proxy classes (including nested subdirectories).
- **Data Transfer Objects (DTOs)**: Hydrate DTOs from `FormRequest` or arrays with support for nested DTOs, union types, private/protected properties, and custom setters.
- **Artisan Generators**: Scaffold Repositories, DTOs, Form Requests, JSON Resources, Controllers, and Routes in seconds.
- **Customizable Stubs & Configuration**: Publish both `config/larepo.php` and stubs to match your project conventions.

---

## Requirements

- PHP `^8.1`
- Laravel `^10.15 | ^11.0 | ^12.0 | ^13.0`

---

## Installation

Install the package via Composer:

```bash
composer require soukar/larepo
```

Publish the configuration file (optional):

```bash
php artisan vendor:publish --tag="larepo"
```

Publish the stubs to customize generated files (optional):

```bash
php artisan vendor:publish --tag="larepo-stubs"
```

---

## Artisan Commands

### 1. Generate a Repository Stack
Generates the Repository Interface, Repository, and Proxy Repository for an existing model:

```bash
php artisan larepo:repository Post
```

### 2. Generate a DTO
Generates a DTO class extending `DataObjectTransfer`:

```bash
php artisan larepo:dto Post
```

### 3. Generate Full CRUD
Generates Repository, Proxy, Interface, DTO, Add/Update FormRequests, Collection/Info Resources, Controller, and appends routes:

```bash
# API CRUD (appends Route::apiResource to routes/api.php)
php artisan larepo:crud Post

# Web CRUD (appends Route::resource to routes/web.php)
php artisan larepo:crud Post --view
```

---

## Caching with `ShouldCache`

To enable automatic tagged caching for a repository, implement `Soukar\Larepo\Interfaces\ShouldCache`:

```php
use Soukar\Larepo\Interfaces\ShouldCache;
use Soukar\Larepo\Repositories\Repository;

class PostRepository extends Repository implements PostRepositoryInterface, ShouldCache
{
    public function __construct(private Post $model)
    {
        parent::__construct($this->model);
    }
}
```

### Flushing Related Models
Implement `Soukar\Larepo\Interfaces\RepositoryHasRelatedModels` to flush related model cache tags when mutations occur:

```php
use Soukar\Larepo\Interfaces\RepositoryHasRelatedModels;

class CommentRepository extends Repository implements CommentRepositoryInterface, ShouldCache, RepositoryHasRelatedModels
{
    public function getRelatedModels(): array
    {
        return [Post::class];
    }
}
```

> **Note:** Tagged caching requires a taggable cache store (e.g., `redis`, `memcached`, or `array`). When using a non-taggable driver such as `file` or `database`, Larepo safely bypasses tagged caching instead of throwing an exception. You can also configure `cache.store`, `cache.ttl`, `cache.enabled`, and `cache.use_fqcn_tags` in `config/larepo.php`.

---

## Query Filtering Examples

```php
use Soukar\Larepo\Services\DataLimitService;

$posts = $postRepository->getWhere(
    whereFilters: [
        'status' => 'published',
        ['and' => ['views', '>=', 100]],
        'andGroup' => [
            ['title' => 'Intro'],
            ['or' => ['views', '>', 500]],
        ],
    ],
    whereInFilters: ['status' => ['published', 'featured']],
    dataLimit: new DataLimitService(
        limitType: DataLimitService::PAGINATION,
        paginationPageItemsCount: 15,
        paginationPage: 1
    ),
    relations: ['comments'],
    whereHasRelations: ['comments'],
    whereDoesNotHaveRelations: ['reports'],
    orderBy: ['created_at' => 'desc'],
    scopes: ['published', 'minViews' => [50]]
);
```

---

## AI Agent Support (Laravel Boost & Skills)

Larepo ships AI guidelines and an [Agent Skill](https://agentskills.io) that teach coding agents how to use the package correctly: generators, filter syntax, DTOs, caching rules, and common pitfalls.

```
resources/boost/
├── guidelines/core.blade.php           # short rules loaded in every agent session
└── skills/larepo-development/SKILL.md  # detailed, on-demand skill
```

### With Laravel Boost (recommended)

Nothing to configure. Boost discovers Larepo's guidelines and skill automatically:

```bash
php artisan boost:install   # first time
php artisan boost:update    # after upgrading Larepo
```

### Without Laravel Boost (fallback command)

Publish the skill directly into your agent's skills directory:

```bash
# Default: .ai/skills/larepo-development
php artisan larepo:skill

# One or more agents: ai, agents, antigravity, claude, codex, copilot, cursor, gemini, junie
php artisan larepo:skill --agent=claude --agent=cursor

# Any custom directory (absolute, or relative to the project root)
php artisan larepo:skill --path=.agents/skills

# Overwrite an existing copy (e.g. after upgrading Larepo)
php artisan larepo:skill --agent=claude --force
```

| Agent | Directory |
|---|---|
| `ai` (default) | `.ai/skills` |
| `agents` / `codex` / `antigravity` | `.agents/skills` |
| `claude` | `.claude/skills` |
| `cursor` | `.cursor/skills` |
| `copilot` | `.github/skills` |
| `gemini` | `.gemini/skills` |
| `junie` | `.junie/skills` |

> Existing skills are never overwritten unless `--force` is passed, so local edits are safe.

---

## Upgrading from `v0.2.x`

This release is designed to be a drop-in upgrade for existing `v0.2.x` production applications (generated repositories, proxies, DTOs, published `config/larepo.php`, and `ApiResponse` overrides remain backward-compatible).

### Recommended Post-Upgrade Steps

1. **Clear your application cache once after deploying:**
   ```bash
   php artisan cache:clear
   ```
   Cache keys in `ProxyRepository` were hardened to isolate eager-loaded relations, Eloquent Global Scopes (multi-tenancy / `SoftDeletes`), and array IDs in `findById()`. Clearing the cache removes legacy keys previously stored with `rememberForever()`.

2. **Review any existing calls passing `whereDoesNotHaveRelations` or direct `Repository::getWhere(..., scopes: ...)`:**
   In `v0.2.2`, `whereDoesNotHaveRelations` was ignored and direct `Repository::getWhere()` did not forward `$scopes`. Both now execute as intended.

3. **Optional — refresh AI skills (if using Boost or `larepo:skill`):**
   ```bash
   php artisan boost:update
   # or, without Boost:
   php artisan larepo:skill --force
   ```

---

## Running Tests

```bash
composer test
```

## License

MIT
