<?php

namespace Soukar\Larepo;

use Illuminate\Support\ServiceProvider;
use Soukar\Larepo\Console\Commands\MakeCrudCommand;
use Soukar\Larepo\Console\Commands\MakeDTOCommand;
use Soukar\Larepo\Console\Commands\MakeRepositoryCommand;
use Soukar\Larepo\Console\Commands\PublishSkillCommand;

class LarepoServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/Config/larepo.php',
            'larepo'
        );
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeRepositoryCommand::class,
                MakeDTOCommand::class,
                MakeCrudCommand::class,
                PublishSkillCommand::class,
            ]);

            $this->publishes([
                __DIR__ . '/Config/larepo.php' => config_path('larepo.php'),
            ], 'larepo');

            $this->publishes([
                __DIR__ . '/Services/Stubs' => base_path('stubs/larepo'),
            ], 'larepo-stubs');
        }
    }
}
