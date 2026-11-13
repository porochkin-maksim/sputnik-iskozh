<?php declare(strict_types=1);

namespace Tests\Feature\Infra;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Очистка удаляет устаревшие файлы логов во всех папках типов и не трогает остальное.
 */
class ClearLogsFilesCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/logs-cleanup-' . uniqid();
        File::makeDirectory($this->directory . '/schedule', 0777, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_removes_only_outdated_log_files_in_all_subdirectories(): void
    {
        $oldInRoot   = $this->file('laravel.log', daysAgo: 30);
        $oldInFolder = $this->file('schedule/run-2026-01-01.log', daysAgo: 8);
        $fresh       = $this->file('schedule/run-today.log', daysAgo: 6);
        $notLog      = $this->file('.gitignore', daysAgo: 30);

        $this->artisan('storage:logs:clear-unused-files', ['--path' => $this->directory, '--days' => 7, '--force' => true])
            ->assertSuccessful()
        ;

        $this->assertFileDoesNotExist($oldInRoot);
        $this->assertFileDoesNotExist($oldInFolder);
        $this->assertFileExists($fresh);
        $this->assertFileExists($notLog);
    }

    public function test_dry_run_removes_nothing(): void
    {
        $old = $this->file('schedule/run-2026-01-01.log', daysAgo: 30);

        $this->artisan('storage:logs:clear-unused-files', ['--path' => $this->directory, '--dry-run' => true])
            ->assertSuccessful()
        ;

        $this->assertFileExists($old);
    }

    private function file(string $name, int $daysAgo): string
    {
        $path = $this->directory . '/' . $name;

        File::put($path, 'x');
        touch($path, now()->subDays($daysAgo)->getTimestamp());

        return $path;
    }
}
