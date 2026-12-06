<?php

namespace Soukar\Larepo\Tests\Feature;

use Illuminate\Support\Facades\File;
use Soukar\Larepo\Console\Commands\PublishSkillCommand;
use Soukar\Larepo\Tests\TestCase;

class PublishSkillCommandTest extends TestCase
{
    private array $cleanup = ['.ai', '.agents', '.claude', '.cursor', '.junie', 'custom-skills'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanupPaths();
    }

    protected function tearDown(): void
    {
        $this->cleanupPaths();
        parent::tearDown();
    }

    private function cleanupPaths(): void
    {
        foreach ($this->cleanup as $path) {
            File::deleteDirectory(base_path($path));
        }
    }

    public function test_boost_resources_exist_with_valid_frontmatter(): void
    {
        $skill = PublishSkillCommand::skillSourcePath().'/SKILL.md';

        $this->assertFileExists($skill);
        $this->assertFileExists(dirname(__DIR__, 2).'/resources/boost/guidelines/core.blade.php');

        $contents = File::get($skill);
        $this->assertMatchesRegularExpression('/\A---\R/', $contents);
        $this->assertStringContainsString('name: '.PublishSkillCommand::SKILL_NAME, $contents);
        $this->assertMatchesRegularExpression('/^description: .{20,}$/m', $contents);
    }

    public function test_publishes_to_default_ai_directory(): void
    {
        $this->artisan('larepo:skill')->assertExitCode(0);

        $this->assertFileExists(base_path('.ai/skills/larepo-development/SKILL.md'));
    }

    public function test_publishes_to_multiple_agents_and_custom_path(): void
    {
        $this->artisan('larepo:skill', [
            '--agent' => ['claude', 'cursor', 'junie', 'codex'],
            '--path' => ['custom-skills'],
        ])->assertExitCode(0);

        $this->assertFileExists(base_path('.claude/skills/larepo-development/SKILL.md'));
        $this->assertFileExists(base_path('.cursor/skills/larepo-development/SKILL.md'));
        $this->assertFileExists(base_path('.junie/skills/larepo-development/SKILL.md'));
        $this->assertFileExists(base_path('.agents/skills/larepo-development/SKILL.md'));
        $this->assertFileExists(base_path('custom-skills/larepo-development/SKILL.md'));
        $this->assertFileDoesNotExist(base_path('.ai/skills/larepo-development/SKILL.md'));
    }

    public function test_does_not_overwrite_without_force(): void
    {
        $target = base_path('.ai/skills/larepo-development/SKILL.md');
        File::ensureDirectoryExists(dirname($target));
        File::put($target, 'LOCAL EDIT');

        $this->artisan('larepo:skill')
            ->expectsOutputToContain('--force')
            ->assertExitCode(1);
        $this->assertSame('LOCAL EDIT', File::get($target));

        $this->artisan('larepo:skill', ['--force' => true])->assertExitCode(0);
        $this->assertStringContainsString('name: larepo-development', File::get($target));
    }

    public function test_rejects_unknown_agent(): void
    {
        $this->artisan('larepo:skill', ['--agent' => ['unknown']])
            ->expectsOutputToContain('Unknown agent')
            ->assertExitCode(1);
    }
}
