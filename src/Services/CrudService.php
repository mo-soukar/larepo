<?php

namespace Soukar\Larepo\Services;

use Soukar\Larepo\Exceptions\ModelDoesNtExistsException;

class CrudService
{
    public function generate($model, $isView, $command)
    {
        try {
            $modelsPath = config('larepo.models.path', 'Models');
            if (! FilesService::checkFile(app_path($modelsPath . '/' . $model . '.php'))) {
                throw new ModelDoesNtExistsException();
            }

            $repositoryService = new RepositoryService();
            $repositoryService->generate($model, $command, true);

            $dtoService = new DTOService();
            $dtoService->generate($model, $command, true);

            $requestService = new RequestService();
            $requestService->generate($model, $command);

            $resourceService = new ResourceService();
            $resourceService->generate($model, $command);

            $controllerService = new ControllerService();
            $controllerService->generate($model, $command);

            $routesService = new RoutesGeneratorService((bool) $isView);
            if (! $routesService->routesFileExists()) {
                $command->warn(
                    'Routes file [' . $routesService->getRoutesPath() . '] was not found. '
                    . ($isView ? 'Please create it manually.' : 'Run `php artisan install:api` or register the route manually.')
                );
            } else {
                $routesService->appendCrudRoutes(
                    $model,
                    config('larepo.controllers.namespace') . '\\' . ControllerService::getControllerName($model),
                    []
                );
            }

            $command->info('Crud Generated Successfully');

            return true;
        } catch (\Throwable $throwable) {
            $command->error($throwable->getMessage());

            return false;
        }
    }
}
