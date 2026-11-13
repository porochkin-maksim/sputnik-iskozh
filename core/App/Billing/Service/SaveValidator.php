<?php declare(strict_types=1);

namespace Core\App\Billing\Service;

use Carbon\Carbon;
use Core\Domains\Billing\Period\PeriodService;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Exceptions\ValidationException;

readonly class SaveValidator
{
    public function __construct(
        private PeriodService $periodService,
    )
    {
    }

    public function validate(
        ?int $periodId,
        ?ServiceTypeEnum $type,
        ?string $name,
        ?float $cost,
        ?Carbon $periodFrom = null,
        ?Carbon $periodTo = null,
        ?string $odataOperation = null,
        ?string $odataBasisKey = null,
        ?string $odataContractKey = null,
        ?string $odataArticleKey = null,
    ): void
    {
        $errors = [];

        if ($periodId === null || $this->periodService->getById($periodId) === null) {
            $errors['period_id'][] = 'Указанный период не существует';
        }

        if ($type === null) {
            $errors['type'][] = 'Укажите тип услуги';
        }

        if ($name === null || trim($name) === '') {
            $errors['name'][] = 'Укажите название услуги';
        }

        if ($cost === null) {
            $errors['cost'][] = 'Укажите стоимость';
        } elseif ($cost < 0) {
            $errors['cost'][] = 'Стоимость не может быть отрицательной';
        }

        if ($periodFrom !== null && $periodTo !== null && $periodFrom->greaterThan($periodTo)) {
            $errors['period_from'][] = 'Дата начала периода не может быть позже даты окончания';
        }

        if ($odataOperation !== null && mb_strlen($odataOperation) > 32) {
            $errors['odata_operation'][] = 'Операция слишком длинная (максимум 32 символа)';
        }

        foreach (['odata_basis_key' => $odataBasisKey, 'odata_contract_key' => $odataContractKey, 'odata_article_key' => $odataArticleKey] as $field => $value) {
            if ($value !== null && mb_strlen($value) > 36) {
                $errors[$field][] = 'Ключ 1С слишком длинный (максимум 36 символов)';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }
}
