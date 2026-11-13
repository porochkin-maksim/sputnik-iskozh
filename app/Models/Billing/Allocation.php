<?php declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\AbstractModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Allocation extends AbstractModel
{
    use HasFactory;

    public const string TABLE = 'billing_allocations';

    public const string ID                    = 'id';
    public const string ACCOUNT_ID            = 'account_id';
    public const string PAYMENT_ID            = 'payment_id';
    public const string CLAIM_ID              = 'claim_id';
    public const string CLAIM_NAME            = 'claim_name';
    public const string AMOUNT                = 'amount';
    public const string SERVICE_ID            = 'service_id';
    public const string SOURCE_TRANSACTION_ID = 'source_transaction_id';
    public const string CREATED_BY            = 'created_by';
    public const string CREATED_AT            = 'created_at';
    public const string REVERSED_AT           = 'reversed_at';
    public const string REVERSED_BY           = 'reversed_by';

    public const string ACCOUNT  = 'account';
    public const string PAYMENT  = 'payment';
    public const string CLAIM    = 'claim';
    public const string CREATOR  = 'creator';
    public const string REVERSER = 'reverser';

    protected $casts = [
        self::AMOUNT      => self::CAST_FLOAT,
        self::SERVICE_ID  => self::CAST_INTEGER,
        self::REVERSED_AT => self::CAST_DATETIME,
    ];

    public const null UPDATED_AT = null;

    public function account(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Account\Account::class, self::ACCOUNT_ID);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, self::PAYMENT_ID);
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class, self::CLAIM_ID);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, self::CREATED_BY);
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, self::REVERSED_BY);
    }
}
