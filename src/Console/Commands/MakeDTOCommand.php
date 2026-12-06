<?php

namespace Soukar\Larepo\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Soukar\Larepo\Services\DTOService;

class MakeDTOCommand extends Command implements PromptsForMissingInput
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'larepo:dto {model}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a new Data Transfer Object (DTO) class';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $model = $this->argument('model');
        $dtoService = new DTOService();

        try {
            $dtoService->generate($model, $this, true);

            return self::SUCCESS;
        } catch (\Throwable $throwable) {
            $this->error($throwable->getMessage());

            return self::FAILURE;
        }
    }

    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'model' => ['Which model?', 'E.g. User'],
        ];
    }
}
