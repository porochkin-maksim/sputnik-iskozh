<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Billing\BillingExportBatch;
use App\Models\Billing\BillingExportBatchItem;
use App\Models\User;
use Core\Domains\Billing\Export\BillingExportBatchStatusEnum;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\FeatureTestCase;

class BillingExportBatchSchemaTest extends FeatureTestCase
{
    public function test_batch_defaults_are_stored(): void
    {
        $batch = $this->makeBatch();
        $batch->refresh();

        $this->assertSame(BillingExportBatchStatusEnum::NONE, $batch->status);
        $this->assertSame(0, $batch->attempts);
        $this->assertSame('2026-12', $batch->month);
        $this->assertSame(1, $batch->version);
    }

    public function test_batch_version_is_unique_per_organization_and_month(): void
    {
        $this->makeBatch();

        $this->expectException(QueryException::class);

        $this->makeBatch();
    }

    public function test_item_event_key_is_unique_within_batch(): void
    {
        $batch   = $this->makeBatch();
        $eventId = $this->makeEvent();
        $key     = 'allocation:' . Str::uuid();

        $this->makeItem($batch, $eventId, $key);

        $this->expectException(QueryException::class);

        $this->makeItem($batch, $eventId, $key);
    }

    public function test_deleting_batch_deletes_items(): void
    {
        $batch = $this->makeBatch();
        $item  = $this->makeItem($batch, $this->makeEvent(), 'allocation:' . Str::uuid());

        $batch->delete();

        $this->assertDatabaseMissing('billing_export_batch_items', ['id' => $item->id]);
    }

    public function test_deleting_event_keeps_item_snapshot(): void
    {
        $batch   = $this->makeBatch();
        $eventId = $this->makeEvent();
        $key     = 'allocation:' . Str::uuid();
        $item    = $this->makeItem($batch, $eventId, $key);

        DB::table('billing_events')->where('id', $eventId)->delete();

        $this->assertDatabaseHas('billing_export_batch_items', [
            'id'        => $item->id,
            'event_id'  => null,
            'event_key' => $key,
        ]);
    }

    public function test_deleting_user_keeps_batch_without_exporter(): void
    {
        $user  = User::factory()->create();
        $batch = $this->makeBatch([BillingExportBatch::EXPORTED_BY => $user->id]);

        $user->forceDelete();

        $this->assertDatabaseHas('billing_export_batches', [
            'id'          => $batch->id,
            'exported_by' => null,
        ]);
    }

    public function test_item_keeps_negative_amount_and_analytics(): void
    {
        $batch = $this->makeBatch();
        $item  = $this->makeItem($batch, $this->makeEvent(), 'reversal:' . Str::uuid(), [
            BillingExportBatchItem::AMOUNT    => -100.0,
            BillingExportBatchItem::ANALYTICS => ['service_id' => 7],
        ]);

        $item->refresh();

        $this->assertSame(-100.0, $item->amount);
        $this->assertSame(['service_id' => 7], $item->analytics);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeBatch(array $attributes = []): BillingExportBatch
    {
        return BillingExportBatch::create(array_merge([
            BillingExportBatch::ORGANIZATION_KEY => '00000000-0000-0000-0000-000000000001',
            BillingExportBatch::MONTH            => '2026-12',
            BillingExportBatch::VERSION          => 1,
            BillingExportBatch::CHECKSUM         => str_repeat('a', 64),
        ], $attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeItem(
        BillingExportBatch $batch,
        int                $eventId,
        string             $eventKey,
        array              $attributes = [],
    ): BillingExportBatchItem
    {
        return BillingExportBatchItem::create(array_merge([
            BillingExportBatchItem::BATCH_ID        => $batch->id,
            BillingExportBatchItem::EVENT_ID        => $eventId,
            BillingExportBatchItem::EVENT_KEY       => $eventKey,
            BillingExportBatchItem::KIND            => 'allocation',
            BillingExportBatchItem::AMOUNT          => 100.0,
            BillingExportBatchItem::ACCOUNTING_DATE => '2026-12-19',
            BillingExportBatchItem::ANALYTICS       => [],
        ], $attributes));
    }

    private function makeEvent(): int
    {
        return DB::table('billing_events')->insertGetId([
            'event_key'       => 'allocation:' . Str::uuid(),
            'kind'            => 'allocation',
            'account_id'      => 1,
            'payment_id'      => 1,
            'amount'          => 100.0,
            'analytics'       => json_encode([], JSON_THROW_ON_ERROR),
            'accounting_date' => '2026-12-19',
        ]);
    }
}
