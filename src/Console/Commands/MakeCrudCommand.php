<?php

namespace Soukar\Larepo\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Soukar\Larepo\Services\CrudService;

class MakeCrudCommand extends Command implements PromptsForMissingInput
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'larepo:crud {model} {--view}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a full CRUD stack (Repository, Proxy, Interface, DTO, Requests, Resources, Controller, and Routes) for a model';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $model = $this->argument('model');
        $crudService = new CrudService();

        $succeeded = $crudService->generate(
            $model,
            $this->option('view'),
            $this
        );

        return $succeeded ? self::SUCCESS : self::FAILURE;
    }

    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'model' => [
                'Which model?',
                'E.g. User',
            ],
        ];
    }
}
