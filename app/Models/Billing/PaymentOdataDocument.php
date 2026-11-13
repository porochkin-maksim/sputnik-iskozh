<?php declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\AbstractModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ?int    $id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 *
 * @property ?int    $payment_id
 * @property ?int    $transaction_id
 * @property string  $direction
 * @property string  $basis
 * @property ?string $odata_ref_key
 * @property ?string $odata_number
 * @property int     $odata_status
 * @property ?string $odata_error
 * @property float   $cost
 * @property ?Carbon $exported_at
 * @property ?int    $exported_by
 */
class PaymentOdataDocument extends AbstractModel
{
    public const string TABLE = 'payment_odata_documents';

    public const string ID              = 'id';
    public const string PAYMENT_ID      = 'payment_id';
    public const string TRANSACTION_ID  = 'transaction_id';
    public const string DIRECTION       = 'direction';
    public const string BASIS           = 'basis';
    public const string ODATA_REF_KEY   = 'odata_ref_key';
    public const string ODATA_NUMBER    = 'odata_number';
    public const string ODATA_STATUS    = 'odata_status';
    public const string ODATA_ERROR     = 'odata_error';
    public const string COST            = 'cost';
    public const string EXPORTED_AT     = 'exported_at';
    public const string EXPORTED_BY     = 'exported_by';

    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';

    protected $casts = [
        self::COST         => self::CAST_FLOAT,
        self::ODATA_STATUS => self::CAST_INTEGER,
        self::EXPORTED_AT  => self::CAST_DATETIME,
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, self::PAYMENT_ID);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, self::TRANSACTION_ID);
    }
}
