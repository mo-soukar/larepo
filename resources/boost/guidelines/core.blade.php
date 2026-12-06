## Larepo (soukar/larepo)

This application uses Larepo for the Repository Pattern, transparent Proxy caching, DTOs, and CRUD scaffolding.

- Always access data through the generated repository **interface** (e.g. `PostRepositoryInterface`), injected via the constructor. Never instantiate a repository or proxy manually, and never bind them by hand: `RepositoryServiceProvider` auto-binds every interface in `config('larepo.interfaces.path')` to its `Proxy\{Model}RepositoryProxy`.
- Prefer the generators over writing the classes by hand: `php artisan larepo:repository {Model}`, `php artisan larepo:dto {Model}`, `php artisan larepo:crud {Model} [--view]`. The model must already exist in `config('larepo.models.path')`.
- Query with `getWhere()` / `getWhereQuery()` using named arguments (`whereFilters`, `whereInFilters`, `dataLimit`, `relations`, `whereHasRelations`, `whereDoesNotHaveRelations`, `orderBy`, `joins`, `select`, `scopes`) and control pagination with `Soukar\Larepo\Services\DataLimitService`.
- Write data through DTOs extending `Soukar\Larepo\Interfaces\DataObjectTransfer` (`PostDTO::fromRequest($request)`), and keep validation rules in the DTO's `addRules()` / `updateRules()`.
- Caching is opt-in: implement `Soukar\Larepo\Interfaces\ShouldCache` on the repository. It requires a taggable cache store (redis, memcached, array); otherwise caching is silently skipped.
- Use the `larepo-development` skill for detailed filter syntax, caching rules, DTO conventions, and customization.
