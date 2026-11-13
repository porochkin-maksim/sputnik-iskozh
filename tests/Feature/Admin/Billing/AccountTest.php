<?php declare(strict_types=1);

namespace Tests\Feature\Admin\Billing;

use App\Models\Account\Account;
use App\Models\User;
use Tests\Feature\FeatureTestCase;
use Tests\Feature\WithAdminAccess;

class AccountTest extends FeatureTestCase
{
    use WithAdminAccess;

    private User    $admin;
    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->createAdminUser();
        $this->account = Account::factory()->create();

        \lc::reset();
    }

    public function test_unauthorized_access_returns_redirect(): void
    {
        $response = $this->getJson('/admin/accounts/json/list');

        $response->assertStatus(401);
    }
}
