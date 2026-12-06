<?php

namespace Soukar\Larepo\Services;

use Binafy\LaravelStub\Facades\LaravelStub;
use Illuminate\Support\Str;
use Soukar\Larepo\Exceptions\FileAlreadyExistsException;

class ControllerService
{
    public function generate($model, $command)
    {
        $this->generateControllerFile($model);
        $command->info(self::getControllerFullPath($model) . '.php Created Successfully');
    }

    public function generateControllerFile($model)
    {
        $fullPath = self::getControllerFullPath($model) . '.php';
        $name = self::getControllerName($model);

        if (FilesService::checkFile($fullPath)) {
            throw new FileAlreadyExistsException($fullPath);
        }

        FilesService::createDirectoryIfNotExists(self::getControllersDir());

        LaravelStub::from(FilesService::resolveStubPath('Controller.stub'))
            ->to(self::getControllersDir())
            ->name($name)
            ->ext('php')
            ->replaces([
                'REQUESTS_NAMESPACE'    => config('larepo.requests.namespace'),
                'RESOURCES_NAMESPACE'   => config('larepo.resources.namespace'),
                'INTERFACES_NAMESPACE'  => config('larepo.interfaces.namespace'),
                'CONTROLLERS_NAMESPACE' => config('larepo.controllers.namespace'),
                'DTO_NAMESPACE'         => config('larepo.DTO.namespace'),
                'MODELS_NAMESPACE'      => config('larepo.models.namespace', 'App\\Models'),
                'MODEL'                 => $model,
                'CONTROLLER_NAME'       => $name,
                'REPOSITORY_NAME'       => Str::camel($model) . 'Repository',
                'DTO_NAME'              => DTOService::getDtoName($model),
                'ADD_REQUEST'           => RequestService::getRequestName('Add', $model),
                'UPDATE_REQUEST'        => RequestService::getRequestName('Update', $model),
                'RESPONSE_TRAIT'        => config('larepo.responseTrait'),
                'COLLECTION_RESOURCE'   => ResourceService::getResourceName('Collection', $model),
                'INFO_RESOURCE'         => ResourceService::getResourceName('Info', $model),
            ])
            ->generate();
    }

    public static function getControllersDir()
    {
        return app_path(config('larepo.controllers.path'));
    }

    public static function getControllerName($model)
    {
        return Str::studly($model . 'Controller');
    }

    public static function getControllerFullPath($model)
    {
        return self::getControllersDir() . '/' . self::getControllerName($model);
    }
}
