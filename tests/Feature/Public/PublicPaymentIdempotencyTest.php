<?php declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Models\Account\Account;
use App\Models\Billing\Payment;
use App\Models\User;
use App\Resources\RouteNames;
use Tests\Feature\FeatureTestCase;

class PublicPaymentIdempotencyTest extends FeatureTestCase
{
    public function test_retry_with_idempotency_key_creates_one_payment(): void
    {
        $account = Account::factory()->create();
        $user = User::factory()->create();
        $user->accounts()->attach($account->id);
        $this->actingAs($user);
        \lc::reset();
        $url = route(RouteNames::PROFILE_PAYMENTS_SEND);
        $payload = ['cost' => '500', 'name' => 'Пополнение', 'idempotencyKey' => 'public-1'];

        $this->postJson($url, $payload)->assertOk()->assertJsonPath('success', true);
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1, Payment::query()->count());

        $this->postJson($url, array_replace($payload, ['cost' => '400']))->assertUnprocessable();
        $this->assertSame(1, Payment::query()->count());
        $payment = Payment::query()->sole();
        $this->assertSame(500.0, (float) $payment->cost);
        $this->assertSame($account->id, $payment->account_id);
    }
}
