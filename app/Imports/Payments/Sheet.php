<?php declare(strict_types=1);

namespace App\Imports\Payments;

use Core\Domains\Billing\Kopecks;
use Core\Domains\Enums\Regexp;
use Core\Exceptions\ValidationException;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;

class Sheet implements ToArray, WithCalculatedFormulas
{
    public const string ACCOUNT_NUMBER = 'account_number';
    public const string COST           = 'cost';
    public const string PAID           = 'paid';
    public const string DEBT           = 'debt';

    private int $accountNumberColumnIndex = 1; // по умолчанию колонка B (индекс 1)

    public function __construct(
        private PaymentsImport $parent,
        private readonly int   $sheetIndex,
        private readonly int   $colAccruedIndex,
        private readonly int   $colPaidIndex,
        private readonly int   $colDebtIndex,
        ?int                   $accountNumberColumnIndex = null,
    )
    {
        if ($accountNumberColumnIndex !== null) {
            $this->accountNumberColumnIndex = $accountNumberColumnIndex;
        }
    }

    protected function sheetIndex(): int
    {
        return $this->sheetIndex;
    }

    private function parseNumericValue(mixed $value, string $account): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_string($value)) {
            $value = trim(str_replace(["\u{00A0}", "\u{202F}"], ' ', $value));
            if (preg_match('/^[+-]?[1-9]\d{0,2}(?:,\d{3})+(?:\.\d{1,2})?$/D', $value)) {
                $value = str_replace(',', '', $value);
            } elseif (preg_match('/^[+-]?(?:\d+|\d{1,3}(?: \d{3})+)(?:[.,]\d{1,2})?$/D', $value)) {
                $value = str_replace([' ', ','], ['', '.'], $value);
            } else {
                throw new ValidationException([], "Некорректная сумма для участка {$account}");
            }
        }

        if (!is_numeric($value)) {
            throw new ValidationException([], "Некорректная сумма для участка {$account}");
        }

        $amount = Kopecks::round((float) $value);
        if (abs($amount - (float) $value) > 0.0000001) {
            throw new ValidationException([], "Сумма содержит доли копейки для участка {$account}");
        }

        return $amount;
    }

    public function array(array $array): void
    {
        $processed = [];

        foreach ($array as $row) {
            // Извлекаем номер участка (по умолчанию из колонки B)
            $accountNumber = $row[$this->accountNumberColumnIndex] ?? null;

            // Извлекаем суммы из указанных колонок
            $accrued = $row[$this->colAccruedIndex] ?? null;
            $paid    = $row[$this->colPaidIndex] ?? null;
            $delta   = $row[$this->colDebtIndex] ?? null;

            // Пропускаем строки без номера участка
            if ( ! $accountNumber) {
                continue;
            }

            // Очищаем номер участка от лишних символов
            $accountNumber = str_replace('-', '', (string) $accountNumber) . '/' . ($this->sheetIndex() + 1);

            if ( ! preg_match(Regexp::ACCOUNT_NAME, $accountNumber)) {
                continue;
            }

            $accrued = $this->parseNumericValue($accrued, $accountNumber);
            $paid    = $this->parseNumericValue($paid, $accountNumber);
            $delta   = $this->parseNumericValue($delta, $accountNumber);

            $processed[] = [
                self::ACCOUNT_NUMBER => $accountNumber,
                self::COST           => $accrued,
                self::PAID           => $paid,
                self::DEBT           => $delta,
            ];
        }

        $this->parent->setSheetData($this->sheetIndex(), $processed);
    }
}
