<?php declare(strict_types=1);

namespace App\Services\OData;

use Core\Contracts\ODataGatewayInterface;
use Illuminate\Support\Facades\Storage;
use Throwable;

readonly class ODataReferenceService
{
    private const string CACHE_FILE   = 'odata-references.json';
    private const string BASIS_ENTITY = 'Catalog_ОснованияФинансирования';
    private const string CONTRACT_ENTITY = 'Catalog_ДоговорыКонтрагентов';
    private const string ARTICLE_ENTITY = 'Catalog_СтатьиДвиженияДенежныхСредств';
    private const string OPERATIONS_ENUM = 'ВидыОперацийПоступлениеДенежныхСредств';

    public function __construct(
        private ODataGatewayInterface $api,
    )
    {
    }

    /**
     * Справочники из кэша (storage/app/odata-references.json). Без запроса к 1С.
     *
     * @return array{updated_at: string, основания: list<array{value: string, label: string}>, договоры: list<array{value: string, label: string}>, статьи: list<array{value: string, label: string}>, операции: list<array{value: string, label: string}>}
     */
    public function references(): array
    {
        if (Storage::disk('local')->exists(self::CACHE_FILE)) {
            $data = json_decode((string) Storage::disk('local')->get(self::CACHE_FILE), true);

            if (is_array($data) && isset($data['основания'], $data['договоры'], $data['статьи'], $data['операции'])) {
                return $data;
            }
        }

        return $this->refresh();
    }

    /**
     * Принудительно перечитать справочники из 1С и перезаписать кэш.
     *
     * @return array{updated_at: string, основания: list<array{value: string, label: string}>, договоры: list<array{value: string, label: string}>, статьи: list<array{value: string, label: string}>, операции: list<array{value: string, label: string}>}
     */
    public function refresh(): array
    {
        $data = [
            'updated_at' => now()->toIso8601String(),
            'основания'  => $this->fetchCatalog(self::BASIS_ENTITY),
            'договоры'   => $this->fetchCatalog(self::CONTRACT_ENTITY),
            'статьи'     => $this->fetchCatalog(self::ARTICLE_ENTITY),
            'операции'   => $this->fetchOperations(),
        ];

        Storage::disk('local')->put(self::CACHE_FILE, json_encode($data, JSON_UNESCAPED_UNICODE));

        return $data;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function fetchOperations(): array
    {
        try {
            $metadata = $this->api->metadata();

            if ( ! preg_match('/<EnumType Name="' . preg_quote(self::OPERATIONS_ENUM, '/') . '"[^>]*>(.*?)<\/EnumType>/s', $metadata, $matches)) {
                return [];
            }

            if ( ! preg_match_all('/<Member Name="([^"]+)"/', $matches[1], $members)) {
                return [];
            }

            $result = [];
            foreach ($members[1] as $name) {
                $result[] = [
                    'value' => $name,
                    'label' => $name,
                ];
            }

            return $result;
        }
        catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function fetchCatalog(string $entitySet): array
    {
        try {
            // $filter по DeletionMark в 1CFresh не работает (возвращает пусто) — фильтруем локально
            $response = $this->api->list($entitySet, [
                '$top' => '200',
            ]);

            $result = [];
            foreach ($response['value'] ?? [] as $item) {
                if ( ! empty($item['DeletionMark'])) {
                    continue;
                }

                $refKey = $item['Ref_Key'] ?? null;
                $label  = $item['Description'] ?? null;

                if (is_string($refKey) && $refKey !== '' && is_string($label)) {
                    $result[] = [
                        'value' => $refKey,
                        'label' => $label,
                    ];
                }
            }

            return $result;
        }
        catch (Throwable) {
            return [];
        }
    }
}
