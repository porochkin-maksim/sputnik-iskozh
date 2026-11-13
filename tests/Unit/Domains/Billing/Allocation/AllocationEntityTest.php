<?php declare(strict_types=1);

namespace Tests\Unit\Domains\Billing\Allocation;

use Carbon\Carbon;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Exceptions\ValidationException;
use Tests\TestCase;

class AllocationEntityTest extends TestCase
{
    public function test_reverse_sets_reversed_at_and_reversed_by(): void
    {
        $allocation = (new AllocationEntity())
            ->setAmount(100.0);

        $at = Carbon::parse('2026-01-15 10:00:00');
        $result = $allocation->reverse(42, $at);

        $this->assertSame(42, $result->getReversedBy());
        $this->assertSame($at, $result->getReversedAt());
        $this->assertTrue($result->isReversed());
    }

    public function test_reverse_throws_when_already_reversed(): void
    {
        $allocation = (new AllocationEntity())
            ->setAmount(100.0)
            ->setReversedAt(Carbon::now());

        $this->expectException(ValidationException::class);

        $allocation->reverse(1, Carbon::now());
    }

    public function test_is_reversed_returns_false_initially(): void
    {
        $allocation = new AllocationEntity();

        $this->assertFalse($allocation->isReversed());
    }
}