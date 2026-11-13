<?php declare(strict_types=1);

namespace App\Services\OData;

use Core\Contracts\ODataGatewayInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

readonly class ODataApi implements ODataGatewayInterface
{
    public function __construct(
        private ODataConfig $config,
    )
    {
    }

    /**
     * @throws ConnectionException
     * @throws RequestException
     */
    public function postDocument(string $entitySet, array $data): array
    {
        $response = Http::timeout(15)
            ->withBasicAuth($this->config->getUserName(), $this->config->getPassword())
            ->withHeaders([
                'Content-Type'     => 'application/json; charset=utf-8',
                'Accept'           => 'application/json',
                'OData-Version'    => '3.0',
                'OData-MaxVersion' => '3.0',
                'Prefer'           => 'return=representation',
            ])
            ->post($this->buildUrl($entitySet), $data);

        $response->throw();

        return $response->json();
    }

    /**
     * @throws ConnectionException
     * @throws RequestException
     */
    public function patchDocument(string $entitySet, string $guid, array $data): array
    {
        $response = Http::timeout(15)
            ->withBasicAuth($this->config->getUserName(), $this->config->getPassword())
            ->withHeaders([
                'Content-Type'     => 'application/json; charset=utf-8',
                'Accept'           => 'application/json',
                'OData-Version'    => '3.0',
                'OData-MaxVersion' => '3.0',
            ])
            ->patch($this->buildUrl($entitySet) . "(guid'{$guid}')", $data);

        $response->throw();

        return $response->json();
    }

    /**
     * @throws ConnectionException
     * @throws RequestException
     */
    public function deleteDocument(string $entitySet, string $guid): array
    {
        $response = Http::timeout(15)
            ->withBasicAuth($this->config->getUserName(), $this->config->getPassword())
            ->withHeaders([
                'Content-Type'     => 'application/json; charset=utf-8',
                'Accept'           => 'application/json',
                'OData-Version'    => '3.0',
                'OData-MaxVersion' => '3.0',
            ])
            ->delete($this->buildUrl($entitySet) . "(guid'{$guid}')");

        // документа уже нет в 1С — цель удаления достигнута
        if ($response->notFound()) {
            return [];
        }

        $response->throw();

        return $response->json() ?? [];
    }

    /**
     * @throws ConnectionException
     * @throws RequestException
     */
    public function list(string $entitySet, array $query = []): array
    {
        $response = Http::timeout(15)
            ->withBasicAuth($this->config->getUserName(), $this->config->getPassword())
            ->withHeaders([
                'Content-Type'     => 'application/json; charset=utf-8',
                'Accept'           => 'application/json',
                'OData-Version'    => '3.0',
                'OData-MaxVersion' => '3.0',
            ])
            ->get($this->buildUrl($entitySet), $query);

        $response->throw();

        return $response->json() ?? [];
    }

    /**
     * @throws ConnectionException
     * @throws RequestException
     */
    public function metadata(): string
    {
        $response = Http::timeout(60)
            ->withBasicAuth($this->config->getUserName(), $this->config->getPassword())
            ->withHeaders([
                'Accept'           => 'application/xml',
                'OData-Version'    => '3.0',
                'OData-MaxVersion' => '3.0',
            ])
            ->get($this->buildUrl('$metadata'));

        $response->throw();

        return $response->body();
    }

    private function buildUrl(string $entitySet): string
    {
        return rtrim($this->config->getUrl(), '/') . '/' . $entitySet;
    }
}
