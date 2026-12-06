<?php

namespace Soukar\Larepo\Tests\Feature;

use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Soukar\Larepo\Console\Commands\MakeCrudCommand;
use Soukar\Larepo\Console\Commands\MakeDTOCommand;
use Soukar\Larepo\Console\Commands\MakeRepositoryCommand;
use Soukar\Larepo\Exceptions\FileAlreadyExistsException;
use Soukar\Larepo\Exceptions\ModelDoesNotExistException;
use Soukar\Larepo\Exceptions\ModelDoesNtExistsException;
use Soukar\Larepo\Services\DTOService;
use Soukar\Larepo\Services\RoutesGeneratorService;
use Soukar\Larepo\Tests\TestCase;
use Soukar\Larepo\Traits\ApiResponse;

class GeneratorsAndCommandsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanupGeneratedPaths();
    }

    protected function tearDown(): void
    {
        $this->cleanupGeneratedPaths();
        parent::tearDown();
    }

    private function cleanupGeneratedPaths(): void
    {
        $paths = [
            app_path('Models/Article.php'),
            app_path('Interfaces/LaRepositories'),
            app_path('LaRepositories'),
            app_path('DTO'),
            app_path('Http/Requests'),
            app_path('Http/Resources'),
            app_path('Http/Controllers/ArticleController.php'),
            base_path('routes/api.php'),
            base_path('stubs/larepo'),
        ];

        foreach ($paths as $path) {
            if (File::isDirectory($path)) {
                File::deleteDirectory($path);
            } elseif (File::exists($path)) {
                File::delete($path);
            }
        }
    }

    public function test_commands_implement_prompts_for_missing_input_and_have_descriptions(): void
    {
        $commands = [
            new MakeCrudCommand(),
            new MakeDTOCommand(),
            new MakeRepositoryCommand(),
        ];

        foreach ($commands as $command) {
            $this->assertInstanceOf(PromptsForMissingInput::class, $command);
            $this->assertNotSame('Command description', $command->getDescription());
            $this->assertNotEmpty($command->getDescription());
        }
    }

    public function test_routes_generator_builds_valid_api_and_web_routes_and_handles_missing_file(): void
    {
        $apiRoutesPath = base_path('routes/api.php');
        File::delete($apiRoutesPath);

        $service = new RoutesGeneratorService(false);
        $this->assertFalse($service->appendCrudRoutes('Article', 'App\\Http\\Controllers\\ArticleController'));

        File::put($apiRoutesPath, "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n");

        $added = $service->appendCrudRoutes(
            'BlogPost',
            'App\\Http\\Controllers\\BlogPostController',
            [
                'prefix'     => 'v1',
                'middleware' => ['auth:sanctum', 'verified'],
                'except'     => ['destroy'],
            ]
        );

        $this->assertTrue($added);
        $contents = File::get($apiRoutesPath);
        $this->assertStringContainsString(
            "Route::prefix('v1')->apiResource('blog-posts', \\App\\Http\\Controllers\\BlogPostController::class)->middleware(['auth:sanctum', 'verified'])->except(['destroy']);",
            $contents
        );

        // Duplicate call should not append again
        $this->assertFalse($service->appendCrudRoutes(
            'BlogPost',
            'App\\Http\\Controllers\\BlogPostController',
            [
                'prefix'     => 'v1',
                'middleware' => ['auth:sanctum', 'verified'],
                'except'     => ['destroy'],
            ]
        ));

        // Web routes must use singular Route::resource()
        $webRoutesPath = base_path('routes/web.php');
        $originalWeb = File::exists($webRoutesPath) ? File::get($webRoutesPath) : null;
        File::put($webRoutesPath, "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n");

        $webService = new RoutesGeneratorService(true);
        $this->assertTrue($webService->appendCrudRoutes('BlogPost', 'App\\Http\\Controllers\\BlogPostController'));
        $webContents = File::get($webRoutesPath);
        $this->assertStringContainsString(
            "Route::resource('blog-posts', \\App\\Http\\Controllers\\BlogPostController::class);",
            $webContents
        );
        $this->assertStringNotContainsString('Route::resources(', $webContents);

        if ($originalWeb !== null) {
            File::put($webRoutesPath, $originalWeb);
        } else {
            File::delete($webRoutesPath);
        }
    }

    public function test_crud_and_dto_commands_return_proper_exit_codes_and_generate_files(): void
    {
        // Missing model returns FAILURE exit code
        $this->artisan('larepo:repository', ['model' => 'NonExistentModel'])
            ->assertExitCode(1);

        $this->artisan('larepo:crud', ['model' => 'NonExistentModel'])
            ->assertExitCode(1);

        // Create a stub Article model
        File::ensureDirectoryExists(app_path('Models'));
        File::put(app_path('Models/Article.php'), "<?php\nnamespace App\\Models;\nclass Article {}\n");

        // Run CRUD without routes/api.php — should warn and still succeed
        $this->artisan('larepo:crud', ['model' => 'Article'])
            ->expectsOutputToContain('Crud Generated Successfully')
            ->assertExitCode(0);

        $this->assertFileExists(app_path('Interfaces/LaRepositories/ArticleRepositoryInterface.php'));
        $this->assertFileExists(app_path('LaRepositories/ArticleRepository.php'));
        $this->assertFileExists(app_path('LaRepositories/Proxy/ArticleRepositoryProxy.php'));
        $this->assertFileExists(app_path('DTO/ArticleDTO.php'));
        $this->assertFileExists(app_path('Http/Requests/AddArticleRequest.php'));
        $this->assertFileExists(app_path('Http/Requests/UpdateArticleRequest.php'));
        $this->assertFileExists(app_path('Http/Resources/ArticleCollectionResource.php'));
        $this->assertFileExists(app_path('Http/Resources/ArticleInfoResource.php'));
        $this->assertFileExists(app_path('Http/Controllers/ArticleController.php'));

        // Generated DTO stub must contain PHP 8.4-safe nullable parameter & return []
        $dtoCode = File::get(app_path('DTO/ArticleDTO.php'));
        $this->assertStringContainsString('?FormRequest $request = null', $dtoCode);
        $this->assertStringContainsString('return [', $dtoCode);

        // Running CRUD a second time must FAIL cleanly instead of printing success
        $this->artisan('larepo:crud', ['model' => 'Article'])
            ->assertExitCode(1);

        // Direct DTOService::generateDTO('ArticleDTO') must throw FileAlreadyExistsException
        $this->expectException(FileAlreadyExistsException::class);
        (new DTOService())->generateDTO('ArticleDTO');
    }

    public function test_custom_published_stubs_override_package_stubs(): void
    {
        File::ensureDirectoryExists(base_path('stubs/larepo'));
        File::put(base_path('stubs/larepo/DTO.stub'), "<?php\n// CUSTOM STUB {{ MODEL }}\n");

        $this->artisan('larepo:dto', ['model' => 'CustomItem'])
            ->assertExitCode(0);

        $this->assertStringContainsString(
            '// CUSTOM STUB CustomItem',
            File::get(app_path('DTO/CustomItemDTO.php'))
        );
    }

    public function test_exceptions_preserve_custom_messages_and_previous_throwable(): void
    {
        $prev = new \RuntimeException('root cause');
        $modelEx = new ModelDoesNotExistException('Custom model error', 404, $prev);

        $this->assertInstanceOf(ModelDoesNtExistsException::class, $modelEx);
        $this->assertSame('Custom model error', $modelEx->getMessage());
        $this->assertSame($prev, $modelEx->getPrevious());

        $fileEx = new FileAlreadyExistsException('foo.php', 'Custom file message', 409, $prev);
        $this->assertSame('Custom file message', $fileEx->getMessage());
        $this->assertSame($prev, $fileEx->getPrevious());
    }

    public function test_api_response_trait_supports_custom_resource_collection_and_custom_status_code(): void
    {
        $responder = new class {
            use ApiResponse;

            public function ok($data, $message = null, int $code = 200)
            {
                return $this->successResponse($data, $message, $code);
            }
        };

        $paginator = new LengthAwarePaginator(
            collect([['id' => 1], ['id' => 2]]),
            10,
            2,
            1
        );

        $collection = new class($paginator) extends ResourceCollection {
            public $collects = JsonResource::class;
        };

        $response = $responder->ok($collection, 'Listed');
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Success', $payload['status']);
        $this->assertSame(5, $payload['lastPage']);
        $this->assertSame(1, $payload['currentPage']);
        $this->assertTrue($payload['hasMore']);
        $this->assertSame(10, $payload['total']);
        $this->assertCount(2, $payload['data']);

        $created = $responder->ok(['id' => 1], 'Created', 201);
        $this->assertSame(201, $created->getStatusCode());
    }
}
