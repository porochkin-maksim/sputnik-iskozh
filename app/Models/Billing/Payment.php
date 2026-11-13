<?php declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\AbstractModel;
use App\Models\Account\Account;
use App\Models\Files\FileModel;
use Carbon\Carbon;
use Core\Domains\Files\FileTypeEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ?int     $id
 * @property ?Carbon  $created_at
 * @property ?Carbon  $updated_at
 *
 * @property ?int     $invoice_id
 * @property ?int     $account_id
 * @property ?float   $cost
 * @property ?boolean $moderated
 * @property ?boolean $verified
 * @property ?string  $comment
 * @property ?string  $name
 * @property ?array   $data
 * @property ?string  $account_number
 * @property ?Carbon  $paid_at
 */
class Payment extends AbstractModel
{
    use HasFactory;

    public const string TABLE = 'payments';

    public const string ID         = 'id';
    public const string INVOICE_ID = 'invoice_id';
    public const string ACCOUNT_ID = 'account_id';
    public const string COST       = 'cost';
    public const string MODERATED  = 'moderated';
    public const string VERIFIED   = 'verified';
    public const string COMMENT    = 'comment';
    public const string NAME       = 'name';
    public const string DATA       = 'data';
    public const string PAID_AT    = 'paid_at';
    public const string IS_LOCKED  = 'is_locked';

    public const string CREATED_AT = 'created_at';

    public const string ACCOUNT = 'account';
    public const string INVOICE = 'invoice';
    public const string FILES   = 'files';

    protected $casts = [
        self::COST      => self::CAST_FLOAT,
        self::MODERATED => self::CAST_BOOLEAN,
        self::VERIFIED  => self::CAST_BOOLEAN,
        self::DATA      => self::CAST_JSON,
        self::PAID_AT   => self::CAST_DATE,
        self::IS_LOCKED => self::CAST_BOOLEAN,
    ];

    public const string TITLE_INVOICE_ID = 'Счёт';
    public const string TITLE_ACCOUNT_ID = 'Участок';
    public const string TITLE_COST       = 'Стоимость';
    public const string TITLE_MODERATED  = 'Модерирован';
    public const string TITLE_VERIFIED   = 'Подтверждён';
    public const string TITLE_COMMENT    = 'Комментарий';
    public const string TITLE_NAME       = 'Название';

    public const array PROPERTIES_TO_TITLES = [
        self::INVOICE_ID => self::TITLE_INVOICE_ID,
        self::ACCOUNT_ID => self::TITLE_ACCOUNT_ID,
        self::COST       => self::TITLE_COST,
        self::MODERATED  => self::TITLE_MODERATED,
        self::VERIFIED   => self::TITLE_VERIFIED,
        self::NAME       => self::TITLE_NAME,
        self::COMMENT    => self::TITLE_COMMENT,
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, self::INVOICE_ID);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, self::ACCOUNT_ID);
    }

    public function files(): HasMany
    {
        return $this->hasMany(FileModel::class, FileModel::RELATED_ID)
            ->where(FileModel::TYPE, FileTypeEnum::PAYMENT->value)
            ->orderBy(FileModel::ORDER)
        ;
    }
}
