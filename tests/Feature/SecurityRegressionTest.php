<?php

namespace Soukar\Larepo\Tests\Feature;

use DateInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Soukar\Larepo\Interfaces\DataObjectTransfer;
use Soukar\Larepo\Interfaces\ShouldCache;
use Soukar\Larepo\Repositories\ProxyRepository;
use Soukar\Larepo\Repositories\Repository;
use Soukar\Larepo\RepositoryServiceProvider;
use Soukar\Larepo\Services\DataLimitService;
use Soukar\Larepo\Tests\Fixtures\Comment;
use Soukar\Larepo\Tests\Fixtures\Post;
use Soukar\Larepo\Tests\TestCase;
use Soukar\Larepo\Traits\ApiResponse;
use stdClass;

/**
 * Regression tests for issues found in the pre-release security / BC audit.
 */
class SecurityRegressionTest extends TestCase
{
    private ProxyRepository $postProxy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();

        Schema::create('tenant_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('tenant_id');
            $table->string('secret_number');
            $table->timestamps();
        });

        $this->postProxy = new ProxyRepository(new RegressionCachedRepository(new Post), new Post);
        TenantInvoice::$currentTenantId = 1;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(app_path('Interfaces/LegacyLarepo'));
        File::deleteDirectory(app_path('LegacyLarepo'));
        parent::tearDown();
    }

    public function test_find_by_id_cache_respects_global_scopes_multi_tenancy(): void
    {
        $invoice = TenantInvoice::create(['tenant_id' => 1, 'secret_number' => 'T1-SECRET']);
        $proxy = new ProxyRepository(new RegressionCachedRepository(new TenantInvoice), new TenantInvoice);

        $this->assertNotNull($proxy->findById($invoice->id));

        TenantInvoice::$currentTenantId = 2;
        $this->assertNull($proxy->findById($invoice->id), 'Tenant 2 must not read Tenant 1 cached record');
    }

    public function test_find_by_id_accepts_array_of_ids_without_collision(): void
    {
        $p1 = Post::create(['title' => 'P1']);
        $p2 = Post::create(['title' => 'P2']);
        $p3 = Post::create(['title' => 'P3']);

        $this->assertEqualsCanonicalizing([$p1->id, $p2->id], $this->postProxy->findById([$p1->id, $p2->id])->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$p2->id, $p3->id], $this->postProxy->findById([$p2->id, $p3->id])->pluck('id')->all());
    }

    public function test_numeric_string_ttl_date_interval_and_zero_ttl_are_honored(): void
    {
        config()->set('larepo.cache.ttl', '1');
        $post = Post::create(['title' => 'Before']);

        $this->postProxy->findById($post->id);
        Post::whereKey($post->id)->update(['title' => 'After']);
        $this->travel(5)->seconds();

        $this->assertSame('After', $this->postProxy->findById($post->id)->title);
        $this->travelBack();

        // DateInterval TTL
        Cache::flush();
        config()->set('larepo.cache.ttl', new DateInterval('PT1S'));
        $this->assertSame('After', $this->postProxy->findById($post->id)->title);
        Post::whereKey($post->id)->update(['title' => 'AfterInterval']);
        $this->travel(5)->seconds();
        $this->assertSame('AfterInterval', $this->postProxy->findById($post->id)->title);
        $this->travelBack();

        // Zero TTL bypasses permanent caching
        Cache::flush();
        config()->set('larepo.cache.ttl', '0');
        $this->assertSame('AfterInterval', $this->postProxy->findById($post->id)->title);
        Post::whereKey($post->id)->update(['title' => 'AfterZero']);
        $this->assertSame('AfterZero', $this->postProxy->findById($post->id)->title);

        config()->set('larepo.cache.ttl', null);
    }

    public function test_closure_capturing_short_lived_and_cyclic_objects_does_not_collide(): void
    {
        $post = Post::create(['title' => 'P']);
        Comment::create(['post_id' => $post->id, 'body' => 'App', 'approved' => true]);
        Comment::create(['post_id' => $post->id, 'body' => 'Pend', 'approved' => false]);

        $run = function (bool $approved) {
            $bag = (object) ['approved' => $approved];

            return $this->postProxy->getWhere(
                dataLimit: new DataLimitService(DataLimitService::ALL),
                relations: ['comments' => fn ($q) => $q->where('approved', $bag->approved)]
            )->first()->comments->first()->body;
        };

        $this->assertSame('App', $run(true));
        $this->assertSame('Pend', $run(false));

        // Cyclic object captured in closure must not cause infinite recursion
        $cyclic = new stdClass;
        $cyclic->self = $cyclic;
        $cyclicRes = $this->postProxy->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            relations: ['comments' => fn ($q) => $q->where('approved', (bool) $cyclic)]
        );
        $this->assertCount(1, $cyclicRes);
    }

    public function test_and_or_operands_accept_associative_arrays_closures_and_enums(): void
    {
        Post::create(['title' => 'P1', 'status' => 'published']);
        Post::create(['title' => 'P2', 'status' => 'draft']);
        Post::create(['title' => 'P3', 'status' => 'archived']);

        $result = $this->postProxy->getWhere(
            whereFilters: ['title' => 'P1', 'or' => ['title' => 'P2']],
            dataLimit: new DataLimitService(DataLimitService::ALL),
        );

        $this->assertEqualsCanonicalizing(['P1', 'P2'], $result->pluck('title')->all());

        $closureResult = $this->postProxy->getWhere(
            whereFilters: ['title' => 'P1', 'or' => fn ($q) => $q->where('title', 'P3')],
            dataLimit: new DataLimitService(DataLimitService::ALL),
        );

        $this->assertEqualsCanonicalizing(['P1', 'P3'], $closureResult->pluck('title')->all());

        $enumResult = $this->postProxy->getWhere(
            whereFilters: [
                'status' => RegressionPostStatusEnum::Published,
                ['created_at', '<=', now()->addMinute()],
            ],
            whereInFilters: [
                'status' => [RegressionPostStatusEnum::Published, RegressionPostStatusEnum::Draft],
            ],
            dataLimit: new DataLimitService(DataLimitService::ALL),
        );

        $this->assertSame(['P1'], $enumResult->pluck('title')->all());
    }

    public function test_dto_supports_private_setters_and_readonly_properties(): void
    {
        $this->assertSame(hash('sha256', 'secret'), PrivateSetterDTO::fromArray(['token' => 'secret'])->token);

        $dto = ReadonlyDTO::fromArray(['title' => 'custom']);
        $this->assertSame('custom', $dto->title);
        $this->assertSame('member', $dto->role);
        $this->assertSame('default', ReadonlyDTO::fromArray([])->title);

        $required = RequiredReadonlyDTO::fromArray(['name' => 'Larepo']);
        $this->assertSame('Larepo', $required->name);
    }

    public function test_legacy_and_modern_child_controllers_overriding_success_response_stay_compatible(): void
    {
        $child = new LegacyChildController;
        $this->assertSame(200, $child->callSuccess(['ok' => true])->getStatusCode());

        $modern = new ModernChildController;
        $this->assertSame(201, $modern->callCreated(['id' => 1])->getStatusCode());
    }

    public function test_service_provider_falls_back_to_defaults_and_legacy_proxy_name(): void
    {
        $interfacesDir = app_path('Interfaces/LegacyLarepo');
        $proxiesDir = app_path('LegacyLarepo/Proxy');
        File::ensureDirectoryExists($interfacesDir);
        File::ensureDirectoryExists($proxiesDir);

        $interfaceFile = $interfacesDir.'/PaymentInterfaceRepositoryInterface.php';
        $legacyProxyFile = $proxiesDir.'/PaymentProxyRepositoryProxy.php';

        File::put($interfaceFile, "<?php\nnamespace App\\Interfaces\\LegacyLarepo;\ninterface PaymentInterfaceRepositoryInterface {}\n");
        File::put($legacyProxyFile, "<?php\nnamespace App\\LegacyLarepo\\Proxy;\nuse App\\Interfaces\\LegacyLarepo\\PaymentInterfaceRepositoryInterface;\nclass PaymentProxyRepositoryProxy implements PaymentInterfaceRepositoryInterface {}\n");

        require_once $interfaceFile;
        require_once $legacyProxyFile;

        config()->set('larepo.interfaces.namespace', 'App\\Interfaces\\LegacyLarepo');
        config()->set('larepo.interfaces.path', 'Interfaces/LegacyLarepo');
        config()->set('larepo.repositories.namespace', 'App\\LegacyLarepo');
        config()->set('larepo.repositories.path', 'LegacyLarepo');

        (new RepositoryServiceProvider($this->app))->register();

        $this->assertTrue($this->app->bound('App\\Interfaces\\LegacyLarepo\\PaymentInterfaceRepositoryInterface'));
        $this->assertInstanceOf(
            'App\\LegacyLarepo\\Proxy\\PaymentProxyRepositoryProxy',
            $this->app->make('App\\Interfaces\\LegacyLarepo\\PaymentInterfaceRepositoryInterface')
        );

        // Out-of-order registration (larepo config completely unset/null) merges defaults cleanly
        $saved = config('larepo');
        config()->set('larepo', null);

        (new RepositoryServiceProvider($this->app))->register();
        $this->assertSame('App\\Interfaces\\LaRepositories', config('larepo.interfaces.namespace'));

        config()->set('larepo', $saved);
    }
}

enum RegressionPostStatusEnum: string
{
    case Published = 'published';
    case Draft = 'draft';
}

class TenantInvoice extends Model
{
    protected $table = 'tenant_invoices';

    protected $guarded = [];

    public static int $currentTenantId = 1;

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', fn (Builder $b) => $b->where('tenant_id', self::$currentTenantId));
    }
}

class RegressionCachedRepository extends Repository implements ShouldCache {}

class PrivateSetterDTO extends DataObjectTransfer
{
    public string $token;

    private function setToken(string $raw): void
    {
        $this->token = hash('sha256', $raw);
    }

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class ReadonlyDTO extends DataObjectTransfer
{
    public function __construct(
        public readonly string $title = 'default',
        public readonly string $role = 'member',
    ) {}

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class RequiredReadonlyDTO extends DataObjectTransfer
{
    public function __construct(public readonly string $name) {}

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class LegacyBaseController
{
    use ApiResponse;
}

class LegacyChildController extends LegacyBaseController
{
    // Exact v0.2.2 signature — must still compile after upgrading.
    protected function successResponse($data, $message = null)
    {
        return parent::successResponse($data, $message);
    }

    public function callSuccess($data)
    {
        return $this->successResponse($data);
    }
}

class ModernChildController extends LegacyBaseController
{
    protected function successResponse($data, $message = null, int $code = 200)
    {
        return parent::successResponse($data, $message, $code);
    }

    public function callCreated($data)
    {
        return $this->successResponse($data, 'Created', 201);
    }
}
