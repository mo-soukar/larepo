<?php

namespace Soukar\Larepo\Services;

use Binafy\LaravelStub\Facades\LaravelStub;
use Illuminate\Support\Str;
use Soukar\Larepo\Exceptions\FileAlreadyExistsException;

class DTOService
{
    public function generate(string $model, $command, bool $throw = false): void
    {
        try {
            if (Str::endsWith($model, 'DTO')) {
                $model = Str::replaceLast('DTO', '', $model);
            }

            $this->generateDTO($model);
            $command->info(self::getFullDtoPath($model) . '.php created Successfully');
        } catch (\Throwable $exception) {
            if ($throw) {
                throw $exception;
            }
            $command->error($exception->getMessage());
        }
    }

    public function generateDTO(string $modelName): bool
    {
        $cleanModelName = Str::endsWith($modelName, 'DTO')
            ? Str::replaceLast('DTO', '', $modelName)
            : $modelName;

        $fullPath = self::getFullDtoPath($cleanModelName) . '.php';
        if (FilesService::checkFile($fullPath)) {
            throw new FileAlreadyExistsException($fullPath);
        }

        FilesService::createDirectoryIfNotExists(self::getDTODir());

        LaravelStub::from(FilesService::resolveStubPath('DTO.stub'))
            ->to(self::getDTODir())
            ->name(self::getDtoName($cleanModelName))
            ->ext('php')
            ->replaces([
                'MODEL'         => $cleanModelName,
                'DTO_NAMESPACE' => config('larepo.DTO.namespace'),
            ])
            ->generate();

        return true;
    }

    public static function getDTODir()
    {
        return app_path(config('larepo.DTO.path'));
    }

    public static function getDtoName($model): string
    {
        if (Str::endsWith($model, 'DTO')) {
            $model = Str::replaceLast('DTO', '', $model);
        }

        return $model . 'DTO';
    }

    public static function getFullDtoPath($model): string
    {
        return self::getDTODir() . '/' . self::getDtoName($model);
    }
}
