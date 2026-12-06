<?php

namespace Soukar\Larepo\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RoutesGeneratorService
{
    protected $routesPath;

    public function __construct(private $isWeb = false)
    {
        $this->routesPath = base_path('routes/' . ($this->isWeb ? 'web' : 'api') . '.php');
    }

    public function getRoutesPath(): string
    {
        return $this->routesPath;
    }

    public function routesFileExists(): bool
    {
        return File::exists($this->routesPath);
    }

    public function appendCrudRoutes($model, $controller, $options = [])
    {
        if (! $this->routesFileExists()) {
            return false;
        }

        $routeCode = $this->generateRouteCode(
            $model,
            $controller,
            $options
        );

        return $this->appendToRoutesFile($routeCode);
    }

    protected function generateRouteCode($model, $controller, $options)
    {
        $modelPlural = Str::plural(Str::kebab($model));
        $controllerClass = ltrim($controller, '\\');

        $prefix = isset($options['prefix']) && $options['prefix'] !== ''
            ? "prefix('{$options['prefix']}')->"
            : '';

        $middlewares = isset($options['middleware'])
            ? array_values((array) $options['middleware'])
            : [];

        $middleware = count($middlewares) > 0
            ? "->middleware(['" . implode("', '", $middlewares) . "'])"
            : '';

        $except = isset($options['except'])
            ? "->except(['" . implode("', '", (array) $options['except']) . "'])"
            : '';

        $only = isset($options['only'])
            ? "->only(['" . implode("', '", (array) $options['only']) . "'])"
            : '';

        $method = $this->isWeb ? 'resource' : 'apiResource';

        return "\nRoute::{$prefix}{$method}('{$modelPlural}', \\{$controllerClass}::class){$middleware}{$except}{$only};";
    }

    protected function appendToRoutesFile($content)
    {
        $routesContent = File::get($this->routesPath);

        if (str_contains($routesContent, trim($content))) {
            return false;
        }

        if (str_contains($routesContent, '?>')) {
            $routesContent = str_replace(
                '?>',
                $content . "\n?>",
                $routesContent
            );
        } else {
            $routesContent .= $content;
        }

        File::put($this->routesPath, $routesContent);

        return true;
    }
}
