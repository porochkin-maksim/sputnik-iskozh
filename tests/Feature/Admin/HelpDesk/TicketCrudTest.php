<?php declare(strict_types=1);

namespace Tests\Feature\Admin\HelpDesk;

use App\Models\HelpDesk\Ticket;
use App\Models\HelpDesk\TicketCategory;
use App\Models\HelpDesk\TicketService;
use App\Models\User;
use App\Models\Account\Account;
use Core\Domains\HelpDesk\Enums\TicketTypeEnum;
use Tests\Feature\FeatureTestCase;
use Tests\Feature\WithAdminAccess;

class TicketCrudTest extends FeatureTestCase
{
    use WithAdminAccess;

    private User           $admin;
    private Ticket         $ticket;
    private TicketCategory $category;
    private TicketService  $service;
    private Account        $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = TicketCategory::factory()->create([
            'type' => TicketTypeEnum::QUESTION,
        ]);

        $this->service = TicketService::factory()->create([
            'category_id' => $this->category->id,
            'code'        => 'repair',
        ]);

        $this->admin = $this->createAdminUser();

        $this->account = Account::factory()->create();

        $this->ticket = Ticket::factory()->create([
            'category_id' => $this->category->id,
            'service_id'  => $this->service->id,
            'user_id'     => $this->admin->id,
            'account_id'  => $this->account->id,
        ]);
    }

    public function test_unauthorized_access_returns_redirect(): void
    {
        $response = $this->get('/admin/help-desk/tickets/ajax/list');

        $response->assertStatus(302);
    }
}
