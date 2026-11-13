<?php declare(strict_types=1);

namespace Tests\Feature\Admin\Billing;

use App\Models\Billing\Period;
use App\Models\Billing\Service;
use App\Models\User;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Tests\Feature\FeatureTestCase;
use Tests\Feature\WithAdminAccess;

class ServiceTest extends FeatureTestCase
{
    use WithAdminAccess;

    private User    $admin;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->createAdminUser();
        $this->service = Service::factory()->create();

        \lc::reset();
    }

    public function test_unauthorized_access_returns_redirect(): void
    {
        $response = $this->getJson('/admin/services/json/list');

        $response->assertStatus(401);
    }
}
