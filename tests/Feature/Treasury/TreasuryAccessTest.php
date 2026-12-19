<?php declare(strict_types=1);

namespace Tests\Feature\Treasury;

use App\Models\Access\Role;
use App\Models\Access\RoleToPermissions;
use App\Models\User;
use App\Resources\RouteNames;
use Core\Domains\Access\PermissionEnum;
use Tests\Feature\FeatureTestCase;

class TreasuryAccessTest extends FeatureTestCase
{
    public function test_guest_cannot_access_treasury(): void
    {
        $this->getJson(route(RouteNames::TREASURY_INDEX))->assertUnauthorized();
        $this->postJson(route(RouteNames::TREASURY_SEARCH), ['query' => '1'])->assertUnauthorized();
        $this->postJson(route(RouteNames::TREASURY_PAY), [])->assertUnauthorized();
    }

    public function test_user_without_permission_gets_forbidden(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->getJson(route(RouteNames::TREASURY_INDEX))->assertForbidden();
        $this->actingAs($user)->postJson(route(RouteNames::TREASURY_SEARCH), ['query' => '1'])->assertForbidden();
        $this->actingAs($user)->postJson(route(RouteNames::TREASURY_PAY), [])->assertForbidden();
    }

    public function test_user_with_permission_can_search(): void
    {
        $user = $this->makeUser(PermissionEnum::TREASURY_ACCESS);

        $this->actingAs($user)
            ->postJson(route(RouteNames::TREASURY_SEARCH), ['query' => '1'])
            ->assertOk()
            ->assertJsonStructure(['accounts']);
    }

    private function makeUser(PermissionEnum ...$permissions): User
    {
        $role = Role::factory()->create(['name' => 'treasury']);

        foreach ($permissions as $permission) {
            RoleToPermissions::create([
                RoleToPermissions::ROLE       => $role->id,
                RoleToPermissions::PERMISSION => $permission->value,
            ]);
        }

        $user = User::factory()->create(['id' => 2]);
        $user->roles()->attach($role->id);

        \lc::reset();

        return $user;
    }
}
