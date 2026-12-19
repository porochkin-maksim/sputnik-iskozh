<?php declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\AbstractModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ?int    $id
 * @property ?Carbon $created_at
 *
 * @property int     $batch_id
 * @property ?int    $event_id
 * @property string  $event_key
 * @property string  $kind
 * @property float   $amount
 * @property ?Carbon $accounting_date
 * @property array   $analytics
 */
class BillingExportBatchItem extends AbstractModel
{
    public const string TABLE = 'billing_export_batch_items';

    public const string ID              = 'id';
    public const string BATCH_ID        = 'batch_id';
    public const string EVENT_ID        = 'event_id';
    public const string EVENT_KEY       = 'event_key';
    public const string KIND            = 'kind';
    public const string AMOUNT          = 'amount';
    public const string ACCOUNTING_DATE = 'accounting_date';
    public const string ANALYTICS       = 'analytics';

    public const string BATCH = 'batch';

    protected $casts = [
        self::AMOUNT          => self::CAST_FLOAT,
        self::ACCOUNTING_DATE => self::CAST_DATE,
        self::ANALYTICS       => self::CAST_JSON,
    ];

    public const null UPDATED_AT = null;

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BillingExportBatch::class, self::BATCH_ID);
    }
}
