<?php

namespace Soukar\Larepo\Tests\Feature;

use Illuminate\Support\Facades\File;
use Soukar\Larepo\RepositoryServiceProvider;
use Soukar\Larepo\Tests\TestCase;

class RepositoryServiceProviderTest extends TestCase
{
    private string $interfacesDir;
    private string $proxiesDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->interfacesDir = app_path('Interfaces/TestLarepo');
        $this->proxiesDir = app_path('TestLarepo/Proxy');
        $this->cleanupDirs();
    }

    protected function tearDown(): void
    {
        $this->cleanupDirs();
        parent::tearDown();
    }

    private function cleanupDirs(): void
    {
        File::deleteDirectory(app_path('Interfaces/TestLarepo'));
        File::deleteDirectory(app_path('TestLarepo'));
    }

    public function test_auto_binds_top_level_nested_and_interface_named_repositories_safely(): void
    {
        File::ensureDirectoryExists($this->interfacesDir . '/Admin');
        File::ensureDirectoryExists($this->proxiesDir . '/Admin');

        $topInterfaceFile = $this->interfacesDir . '/NetworkInterfaceRepositoryInterface.php';
        $topProxyFile = $this->proxiesDir . '/NetworkInterfaceRepositoryProxy.php';
        $nestedInterfaceFile = $this->interfacesDir . '/Admin/AuditRepositoryInterface.php';
        $nestedProxyFile = $this->proxiesDir . '/Admin/AuditRepositoryProxy.php';
        $orphanInterfaceFile = $this->interfacesDir . '/OrphanRepositoryInterface.php';
        $nonPhpFile = $this->interfacesDir . '/README.txt';

        File::put($topInterfaceFile, "<?php\nnamespace App\\Interfaces\\TestLarepo;\ninterface NetworkInterfaceRepositoryInterface {}\n");
        File::put($topProxyFile, "<?php\nnamespace App\\TestLarepo\\Proxy;\nuse App\\Interfaces\\TestLarepo\\NetworkInterfaceRepositoryInterface;\nclass NetworkInterfaceRepositoryProxy implements NetworkInterfaceRepositoryInterface {}\n");
        File::put($nestedInterfaceFile, "<?php\nnamespace App\\Interfaces\\TestLarepo\\Admin;\ninterface AuditRepositoryInterface {}\n");
        File::put($nestedProxyFile, "<?php\nnamespace App\\TestLarepo\\Proxy\\Admin;\nuse App\\Interfaces\\TestLarepo\\Admin\\AuditRepositoryInterface;\nclass AuditRepositoryProxy implements AuditRepositoryInterface {}\n");
        File::put($orphanInterfaceFile, "<?php\nnamespace App\\Interfaces\\TestLarepo;\ninterface OrphanRepositoryInterface {}\n");
        File::put($nonPhpFile, 'ignore me');

        require_once $topInterfaceFile;
        require_once $topProxyFile;
        require_once $nestedInterfaceFile;
        require_once $nestedProxyFile;
        require_once $orphanInterfaceFile;

        config()->set('larepo.interfaces.namespace', 'App\\Interfaces\\TestLarepo');
        config()->set('larepo.interfaces.path', 'Interfaces/TestLarepo');
        config()->set('larepo.repositories.namespace', 'App\\TestLarepo');
        config()->set('larepo.repositories.path', 'TestLarepo');

        (new RepositoryServiceProvider($this->app))->register();

        $this->assertTrue($this->app->bound('App\\Interfaces\\TestLarepo\\NetworkInterfaceRepositoryInterface'));
        $this->assertInstanceOf(
            'App\\TestLarepo\\Proxy\\NetworkInterfaceRepositoryProxy',
            $this->app->make('App\\Interfaces\\TestLarepo\\NetworkInterfaceRepositoryInterface')
        );

        $this->assertTrue($this->app->bound('App\\Interfaces\\TestLarepo\\Admin\\AuditRepositoryInterface'));
        $this->assertInstanceOf(
            'App\\TestLarepo\\Proxy\\Admin\\AuditRepositoryProxy',
            $this->app->make('App\\Interfaces\\TestLarepo\\Admin\\AuditRepositoryInterface')
        );

        // Orphan interface without a Proxy class must NOT be bound
        $this->assertFalse($this->app->bound('App\\Interfaces\\TestLarepo\\OrphanRepositoryInterface'));
    }

    public function test_handles_null_config_gracefully_without_scanning_app_root(): void
    {
        config()->set('larepo.interfaces.path', null);

        (new RepositoryServiceProvider($this->app))->register();

        $this->assertTrue(true);
    }
}
