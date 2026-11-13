<?php declare(strict_types=1);

namespace Tests\Feature\Admin\System;

use App\Models\Access\Role;
use App\Models\Access\RoleToPermissions;
use App\Models\User;
use App\Resources\RouteNames;
use Core\Domains\Access\PermissionEnum;
use Illuminate\Support\Facades\File;
use Tests\Feature\FeatureTestCase;

/**
 * Журнал логов в админке: все типы логов можно просмотреть, удалять может только суперадмин.
 */
class LogsTest extends FeatureTestCase
{
    private string $storagePath;
    private string $originalStoragePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalStoragePath = storage_path();
        $this->storagePath         = sys_get_temp_dir() . '/logs-ui-' . uniqid();

        File::makeDirectory($this->storagePath . '/logs', 0777, true);
        $this->app->useStoragePath($this->storagePath);

        \lc::reset();
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->originalStoragePath);
        File::deleteDirectory($this->storagePath);

        parent::tearDown();
    }

    public function test_index_lists_files_of_every_type(): void
    {
        $this->log('errors/errors-2026-11-13.log', '{}');
        $this->log('queue/queue-2026-11-13.log', 'x');
        $this->log('schedule/run-2026-11-13.log', 'x');
        $this->log('laravel.log', 'x');
        File::put($this->storagePath . '/logs/.gitignore', '*');

        $this->actingAs($this->user(PermissionEnum::cases()))
            ->get(route(RouteNames::ADMIN_LOGS))
            ->assertOk()
            ->assertSee('errors-2026-11-13.log')
            ->assertSee('queue-2026-11-13.log')
            ->assertSee('run-2026-11-13.log')
            ->assertSee('laravel.log')
            ->assertDontSee('.gitignore')
        ;
    }

    public function test_json_log_is_shown_as_entries_with_details(): void
    {
        $this->log('errors/errors-2026-11-13.log', implode("\n", [
            json_encode(['message' => 'первая ошибка', 'level_name' => 'ERROR', 'datetime' => '2026-11-13T10:00:00+03:00', 'context' => ['file' => 'A.php']]),
            json_encode(['message' => 'вторая ошибка', 'level_name' => 'ERROR', 'datetime' => '2026-11-13T11:00:00+03:00', 'context' => ['file' => 'B.php']]),
        ]));

        $admin = $this->user(PermissionEnum::cases());

        $this->actingAs($admin)
            ->get(route(RouteNames::ADMIN_LOGS_SHOW, ['type' => 'errors', 'filename' => 'errors-2026-11-13.log']))
            ->assertOk()
            ->assertSee('первая ошибка')
            ->assertSee('вторая ошибка')
        ;

        $this->actingAs($admin)
            ->get(route(RouteNames::ADMIN_LOGS_DETAILS, ['type' => 'errors', 'filename' => 'errors-2026-11-13.log', 'index' => 1]))
            ->assertOk()
            ->assertSee('вторая ошибка')
            ->assertSee('B.php')
            ->assertDontSee('первая ошибка')
        ;
    }

    public function test_text_log_is_shown_as_text_from_the_end(): void
    {
        $this->log('schedule/run-2026-11-13.log', "НАЧАЛО-ФАЙЛА\n" . str_repeat("строка планировщика\n", 20000) . "КОНЕЦ-ФАЙЛА\n");

        $this->actingAs($this->user(PermissionEnum::cases()))
            ->get(route(RouteNames::ADMIN_LOGS_SHOW, ['type' => 'schedule', 'filename' => 'run-2026-11-13.log']))
            ->assertOk()
            ->assertSee('КОНЕЦ-ФАЙЛА')
            ->assertDontSee('НАЧАЛО-ФАЙЛА')
        ;
    }

    public function test_file_in_logs_root_is_available_as_other_type(): void
    {
        $this->log('laravel.log', 'запись старого лога');

        $this->actingAs($this->user(PermissionEnum::cases()))
            ->get(route(RouteNames::ADMIN_LOGS_SHOW, ['type' => 'other', 'filename' => 'laravel.log']))
            ->assertOk()
            ->assertSee('запись старого лога')
        ;
    }

    public function test_files_outside_logs_are_not_reachable(): void
    {
        File::put($this->storagePath . '/secret.log', 'секрет');
        $this->log('errors/errors-2026-11-13.log', '{}');

        $admin = $this->user(PermissionEnum::cases());

        foreach ([['errors', '..'], ['..', 'secret.log'], ['errors', 'missing.log'], ['unknown', 'x.log'], ['other', '.gitignore']] as [$type, $name]) {
            $this->actingAs($admin)
                ->get('/admin/logs/' . $type . '/' . $name)
                ->assertNotFound()
            ;
        }
    }

    public function test_superadmin_deletes_one_file(): void
    {
        $kept    = $this->log('errors/errors-2026-11-12.log', '{}');
        $deleted = $this->log('errors/errors-2026-11-13.log', '{}');

        $this->actingAs($this->user(PermissionEnum::cases()))
            ->delete(route(RouteNames::ADMIN_LOGS_DESTROY, ['type' => 'errors', 'filename' => 'errors-2026-11-13.log']))
            ->assertRedirect(route(RouteNames::ADMIN_LOGS))
        ;

        $this->assertFileDoesNotExist($deleted);
        $this->assertFileExists($kept);
    }

    public function test_superadmin_deletes_all_files_of_type(): void
    {
        $errorsA = $this->log('errors/errors-2026-11-12.log', '{}');
        $errorsB = $this->log('errors/errors-2026-11-13.log', '{}');
        $queue   = $this->log('queue/queue-2026-11-13.log', 'x');

        $this->actingAs($this->user(PermissionEnum::cases()))
            ->delete(route(RouteNames::ADMIN_LOGS_DESTROY_TYPE, ['type' => 'errors']))
            ->assertRedirect(route(RouteNames::ADMIN_LOGS))
        ;

        $this->assertFileDoesNotExist($errorsA);
        $this->assertFileDoesNotExist($errorsB);
        $this->assertFileExists($queue);
    }

    public function test_regular_admin_can_view_but_not_delete(): void
    {
        $file  = $this->log('errors/errors-2026-11-13.log', '{}');
        $admin = $this->user([PermissionEnum::ADMIN_ACCESS]);

        $this->actingAs($admin)
            ->get(route(RouteNames::ADMIN_LOGS))
            ->assertOk()
            ->assertSee('errors-2026-11-13.log')
            ->assertDontSee('Удалить')
        ;

        $this->actingAs($admin)
            ->delete(route(RouteNames::ADMIN_LOGS_DESTROY, ['type' => 'errors', 'filename' => 'errors-2026-11-13.log']))
            ->assertForbidden()
        ;
        $this->actingAs($admin)
            ->delete(route(RouteNames::ADMIN_LOGS_DESTROY_TYPE, ['type' => 'errors']))
            ->assertForbidden()
        ;

        $this->assertFileExists($file);
    }

    private function log(string $relativePath, string $content): string
    {
        $path = $this->storagePath . '/logs/' . $relativePath;

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $content);

        return $path;
    }

    /**
     * @param PermissionEnum[] $permissions
     */
    private function user(array $permissions): User
    {
        $role = Role::factory()->create();

        foreach ($permissions as $permission) {
            RoleToPermissions::create([
                RoleToPermissions::ROLE       => $role->id,
                RoleToPermissions::PERMISSION => $permission->value,
            ]);
        }

        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        \lc::reset();

        return $user;
    }
}
