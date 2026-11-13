<?php declare(strict_types=1);

namespace Core\Domains\Option\Models\Comparators;

use Core\Domains\Infra\Comparator\DTO\AbstractComparatorDTO;
use Core\Domains\Option\Models\DataDTO\OdataExportFrom;
use Core\Domains\Option\OptionEntity;

class OdataExportFromComparator extends AbstractComparatorDTO
{
    public const string TITLE_DATE = 'Выгружать в 1С с даты';

    protected const array KEYS_TO_TITLES = [
        'date' => self::TITLE_DATE,
    ];

    public function __construct(OptionEntity $entity)
    {
        $this->initProperties($entity, $entity->getId());
        $this->expandedProperties = [];
    }
}
