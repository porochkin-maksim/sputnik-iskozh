<?php declare(strict_types=1);

namespace App\Services\OData;

use Illuminate\Support\Facades\Storage;

readonly class ODataConfigService
{
    private const string CONFIG_FILE = 'odata-config.json';

    public function all(): array
    {
        if (Storage::disk('local')->exists(self::CONFIG_FILE)) {
            $data = json_decode((string) Storage::disk('local')->get(self::CONFIG_FILE), true);

            if (is_array($data)) {
                return $data;
            }
        }

        $data = $this->emptyConfig();
        Storage::disk('local')->put(self::CONFIG_FILE, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $data;
    }

    public function snapshot(): array
    {
        $disk = Storage::disk('local');
        $data = $disk->exists(self::CONFIG_FILE) ? json_decode((string) $disk->get(self::CONFIG_FILE), true) : [];

        return array_intersect_key((array) $data, array_flip(['organization_key', 'account_key', 'contragent_key']));
    }

    public function organizationKey(): ?string
    {
        return $this->all()['organization_key'] ?? null;
    }

    public function accountKey(): ?string
    {
        return $this->all()['account_key'] ?? null;
    }

    public function contragentKey(): ?string
    {
        return $this->all()['contragent_key'] ?? null;
    }

    /**
     * @return array{operation: ?string, basis_key: ?string}
     */
    public function proceeds(): array
    {
        return $this->all()['proceeds'] ?? ['operation' => null, 'basis_key' => null];
    }

    private function emptyConfig(): array
    {
        return [
            'organization_key' => null,
            'account_key'      => null,
            'contragent_key'   => null,
            'proceeds'         => [
                'operation' => null,
                'basis_key' => null,
            ],
        ];
    }
}
