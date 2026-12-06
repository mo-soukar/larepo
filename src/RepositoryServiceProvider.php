<?php

namespace Soukar\Larepo;

use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $config = $this->app->make('config');
        if (! is_array($config->get('larepo'))) {
            $config->set('larepo', require __DIR__.'/Config/larepo.php');
        }

        $interfacesNamespace = config('larepo.interfaces.namespace');
        $repositoriesNamespace = config('larepo.repositories.namespace');
        $interfacesRelativePath = config('larepo.interfaces.path');

        if (! $interfacesNamespace || ! $repositoriesNamespace || ! $interfacesRelativePath) {
            return;
        }

        $proxiesNamespace = rtrim($repositoriesNamespace, '\\').'\\Proxy';
        $interfacesPath = app_path($interfacesRelativePath);

        if (! File::isDirectory($interfacesPath)) {
            return;
        }

        $interfacesFiles = File::allFiles($interfacesPath);

        foreach ($interfacesFiles as $interface) {
            if ($interface->getExtension() !== 'php') {
                continue;
            }

            $interfaceName = $interface->getFilenameWithoutExtension();
            $proxyName = Str::replaceLast('Interface', 'Proxy', $interfaceName);

            $relativePath = $interface->getRelativePath();
            $subNamespace = $relativePath !== ''
                ? '\\'.str_replace(['/', '\\'], '\\', $relativePath)
                : '';

            $interfaceFqcn = rtrim($interfacesNamespace, '\\').$subNamespace.'\\'.$interfaceName;
            $proxyFqcn = $proxiesNamespace.$subNamespace.'\\'.$proxyName;

            if (! class_exists($proxyFqcn)) {
                $legacyProxyName = Str::replace('Interface', 'Proxy', $interfaceName);
                $legacyProxyFqcn = $proxiesNamespace.$subNamespace.'\\'.$legacyProxyName;

                if ($legacyProxyFqcn !== $proxyFqcn && class_exists($legacyProxyFqcn)) {
                    $proxyFqcn = $legacyProxyFqcn;
                }
            }

            if (interface_exists($interfaceFqcn) && class_exists($proxyFqcn)) {
                $this->app->bind($interfaceFqcn, $proxyFqcn);
            }
        }
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
