<?php declare(strict_types=1);

namespace Tests\Feature\Admin\Billing;

use App\Models\Billing\Period;
use App\Models\User;
use Tests\Feature\FeatureTestCase;
use Tests\Feature\WithAdminAccess;

class PeriodTest extends FeatureTestCase
{
    use WithAdminAccess;

    private User $admin;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createAdminUser();
        $this->period = Period::factory()->create();

        \lc::reset();
    }

    public function test_unauthorized_access_returns_redirect(): void
    {
        $response = $this->getJson('/admin/periods/json/list');

        $response->assertStatus(401);
    }
}
