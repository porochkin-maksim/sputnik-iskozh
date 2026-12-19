<?php declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\AbstractModel;
use App\Models\User;
use Carbon\Carbon;
use Core\Domains\Billing\Export\BillingExportBatchStatusEnum;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ?int                          $id
 * @property ?Carbon                       $created_at
 * @property ?Carbon                       $updated_at
 *
 * @property string                        $organization_key
 * @property string                        $month
 * @property int                           $version
 * @property BillingExportBatchStatusEnum  $status
 * @property string                        $checksum
 * @property ?string                       $external_id
 * @property int                           $attempts
 * @property ?string                       $error
 * @property ?Carbon                       $exported_at
 * @property ?int                          $exported_by
 */
class BillingExportBatch extends AbstractModel
{
    public const string TABLE = 'billing_export_batches';

    public const string ID               = 'id';
    public const string ORGANIZATION_KEY = 'organization_key';
    public const string MONTH            = 'month';
    public const string VERSION          = 'version';
    public const string STATUS           = 'status';
    public const string CHECKSUM         = 'checksum';
    public const string EXTERNAL_ID      = 'external_id';
    public const string ATTEMPTS         = 'attempts';
    public const string ERROR            = 'error';
    public const string EXPORTED_AT      = 'exported_at';
    public const string EXPORTED_BY      = 'exported_by';

    public const string ITEMS    = 'items';
    public const string EXPORTER = 'exporter';

    protected $casts = [
        self::VERSION     => self::CAST_INTEGER,
        self::STATUS      => BillingExportBatchStatusEnum::class,
        self::ATTEMPTS    => self::CAST_INTEGER,
        self::EXPORTED_AT => self::CAST_DATETIME,
    ];

    public function items(): HasMany
    {
        return $this->hasMany(BillingExportBatchItem::class, BillingExportBatchItem::BATCH_ID);
    }

    public function exporter(): BelongsTo
    {
        return $this->belongsTo(User::class, self::EXPORTED_BY);
    }
}
