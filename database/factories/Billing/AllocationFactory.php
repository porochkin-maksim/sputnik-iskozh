<?php declare(strict_types=1);

namespace Database\Factories\Billing;

use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Payment;
use App\Models\Billing\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

class AllocationFactory extends Factory
{
    protected $model = Allocation::class;

    public function definition(): array
    {
        return [
            Allocation::PAYMENT_ID            => Payment::factory(),
            Allocation::CLAIM_ID              => Claim::factory(),
            Allocation::CLAIM_NAME            => fake()->word(),
            Allocation::ACCOUNT_ID            => fake()->randomNumber(5),
            Allocation::AMOUNT                => fake()->randomFloat(2, 10, 500),
            Allocation::SERVICE_ID            => Service::factory(),
            Allocation::SOURCE_TRANSACTION_ID => null,
            Allocation::CREATED_BY            => null,
            Allocation::CREATED_AT            => fake()->dateTimeThisYear(),
            Allocation::REVERSED_AT           => null,
            Allocation::REVERSED_BY           => null,
        ];
    }
}
