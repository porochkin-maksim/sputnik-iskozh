<?php declare(strict_types=1);

namespace Tests\Feature\Admin\Account;

use App\Models\User;
use App\Resources\RouteNames;
use Core\Domains\Account\Events\ImportAccountsSaveRequested;
use Illuminate\Support\Facades\Event;
use Tests\Feature\FeatureTestCase;
use Tests\Feature\WithAdminAccess;

/**
 * Пока предыдущий импорт не завершён, второй запустить нельзя.
 */
class AccountsImportLockTest extends FeatureTestCase
{
    use WithAdminAccess;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdminUser();

        \lc::reset();
    }

    public function test_second_save_is_rejected_while_import_is_running(): void
    {
        Event::fake([ImportAccountsSaveRequested::class]);

        $url = route(RouteNames::ADMIN_ACCOUNT_IMPORT_SAVE);

        $this->actingAs($this->admin)->postJson($url, ['accounts' => []])->assertOk();
        $this->actingAs($this->admin)->postJson($url, ['accounts' => []])->assertStatus(423);

        Event::assertDispatchedTimes(ImportAccountsSaveRequested::class, 1);
    }
}
