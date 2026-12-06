<?php

namespace Soukar\Larepo\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Laravel\Boost\BoostServiceProvider;

class PublishSkillCommand extends Command
{
    /**
     * Skill folder name shipped in resources/boost/skills.
     */
    public const SKILL_NAME = 'larepo-development';

    /**
     * Skills directories (relative to the project root) used by common AI agents.
     *
     * @var array<string, string>
     */
    public const AGENT_PATHS = [
        'ai' => '.ai/skills',
        'agents' => '.agents/skills',
        'antigravity' => '.agents/skills',
        'claude' => '.claude/skills',
        'codex' => '.agents/skills',
        'copilot' => '.github/skills',
        'cursor' => '.cursor/skills',
        'gemini' => '.gemini/skills',
        'junie' => '.junie/skills',
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'larepo:skill
                            {--agent=* : Target agent(s): ai, agents, antigravity, claude, codex, copilot, cursor, gemini, junie}
                            {--path=* : Custom skills directory (absolute, or relative to the project root)}
                            {--force : Overwrite the skill if it already exists}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Publish the Larepo AI agent skill (fallback for projects without Laravel Boost)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $source = self::skillSourcePath();

        if (! File::isDirectory($source)) {
            $this->error("Larepo skill source not found at [{$source}].");

            return self::FAILURE;
        }

        $directories = $this->resolveTargetDirectories();

        if ($directories === null) {
            return self::FAILURE;
        }

        $published = 0;

        foreach ($directories as $directory) {
            $destination = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.self::SKILL_NAME;

            if (File::exists($destination) && ! $this->option('force')) {
                $this->warn("Skill already exists at [{$destination}]. Use --force to overwrite.");

                continue;
            }

            if (File::exists($destination)) {
                File::deleteDirectory($destination);
            }

            File::ensureDirectoryExists(dirname($destination));
            File::copyDirectory($source, $destination);

            $this->info("Larepo skill published to [{$destination}].");
            $published++;
        }

        if ($published === 0) {
            return self::FAILURE;
        }

        if (class_exists(BoostServiceProvider::class)) {
            $this->line('');
            $this->comment('Laravel Boost is installed: `php artisan boost:install` / `boost:update` already loads this skill automatically.');
        }

        return self::SUCCESS;
    }

    public static function skillSourcePath(): string
    {
        return dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'boost'
            .DIRECTORY_SEPARATOR.'skills'.DIRECTORY_SEPARATOR.self::SKILL_NAME;
    }

    /**
     * @return array<int, string>|null
     */
    private function resolveTargetDirectories(): ?array
    {
        $agents = array_filter(array_map(
            fn ($agent) => strtolower(trim((string) $agent)),
            (array) $this->option('agent')
        ));
        $paths = array_filter(array_map('trim', (array) $this->option('path')));

        $unknown = array_diff($agents, array_keys(self::AGENT_PATHS));

        if ($unknown !== []) {
            $this->error('Unknown agent(s): '.implode(', ', $unknown).'. Available: '.implode(', ', array_keys(self::AGENT_PATHS)).'.');

            return null;
        }

        if ($agents === [] && $paths === []) {
            $agents = ['ai'];
        }

        $directories = [];

        foreach ($agents as $agent) {
            $directories[] = base_path(self::AGENT_PATHS[$agent]);
        }

        foreach ($paths as $path) {
            $directories[] = $this->isAbsolutePath($path) ? $path : base_path($path);
        }

        return array_values(array_unique($directories));
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }
}
