<?php

namespace Soukar\Larepo\Services;

use Binafy\LaravelStub\Facades\LaravelStub;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Soukar\Larepo\Exceptions\FileAlreadyExistsException;
use Soukar\Larepo\Exceptions\ModelDoesNtExistsException;

class RepositoryService
{
    public function generate(string $model, Command $command, bool $throw = false): void
    {
        try {
            $modelsPath = config('larepo.models.path', 'Models');
            if (! FilesService::checkFile(app_path($modelsPath . '/' . $model . '.php'))) {
                throw new ModelDoesNtExistsException();
            }

            $this->generateRepositoryInterface($model);
            $command->info($this->getInterfacesDir() . '/' . $model . 'RepositoryInterface.php created Successfully');

            $this->generateRepository($model);
            $command->info($this->getRepositoriesDir() . '/' . $model . 'Repository.php created Successfully');

            $this->generateRepositoryProxy($model);
            $command->info($this->getProxiesDir() . '/' . $model . 'RepositoryProxy.php created Successfully');
        } catch (\Throwable $throwable) {
            if ($throw) {
                throw $throwable;
            }
            $command->error($throwable->getMessage());
        }
    }

    public function generateRepositoryInterface(string $modelName)
    {
        $fullPath = $this->getInterfacesDir() . '/' . $modelName . 'RepositoryInterface.php';
        if (FilesService::checkFile($fullPath)) {
            throw new FileAlreadyExistsException($fullPath);
        }

        FilesService::createDirectoryIfNotExists($this->getInterfacesDir());

        LaravelStub::from(FilesService::resolveStubPath('RepositoryInterface.stub'))
            ->to($this->getInterfacesDir())
            ->name($modelName . 'RepositoryInterface')
            ->ext('php')
            ->replaces([
                'MODEL'                => $modelName,
                'INTERFACES_NAMESPACE' => config('larepo.interfaces.namespace'),
            ])
            ->generate();
    }

    public function generateRepository(string $modelName)
    {
        $fullPath = $this->getRepositoriesDir() . '/' . $modelName . 'Repository.php';
        if (FilesService::checkFile($fullPath)) {
            throw new FileAlreadyExistsException($fullPath);
        }

        FilesService::createDirectoryIfNotExists($this->getRepositoriesDir());

        LaravelStub::from(FilesService::resolveStubPath('Repository.stub'))
            ->to($this->getRepositoriesDir())
            ->name($modelName . 'Repository')
            ->ext('php')
            ->replaces([
                'MODEL'                  => $modelName,
                'MODELS_NAMESPACE'       => config('larepo.models.namespace', 'App\\Models'),
                'INTERFACES_NAMESPACE'   => config('larepo.interfaces.namespace'),
                'REPOSITORIES_NAMESPACE' => config('larepo.repositories.namespace'),
            ])
            ->generate();
    }

    public function generateRepositoryProxy(string $modelName)
    {
        $fullPath = $this->getProxiesDir() . '/' . $modelName . 'RepositoryProxy.php';
        if (FilesService::checkFile($fullPath)) {
            throw new FileAlreadyExistsException($fullPath);
        }

        FilesService::createDirectoryIfNotExists($this->getProxiesDir());

        LaravelStub::from(FilesService::resolveStubPath('RepositoryProxy.stub'))
            ->to($this->getProxiesDir())
            ->name($modelName . 'RepositoryProxy')
            ->ext('php')
            ->replaces([
                'MODEL'                  => $modelName,
                'MODELS_NAMESPACE'       => config('larepo.models.namespace', 'App\\Models'),
                'INTERFACES_NAMESPACE'   => config('larepo.interfaces.namespace'),
                'REPOSITORIES_NAMESPACE' => config('larepo.repositories.namespace'),
            ])
            ->generate();
    }

    private function getInterfacesDir(): string
    {
        return app_path(config('larepo.interfaces.path'));
    }

    private function getRepositoriesDir(): string
    {
        return app_path(config('larepo.repositories.path'));
    }

    private function getProxiesDir(): string
    {
        $repositoriesDir = $this->getRepositoriesDir();

        return $repositoriesDir . (Str::endsWith($repositoriesDir, '/') ? '' : '/') . 'Proxy';
    }
}
