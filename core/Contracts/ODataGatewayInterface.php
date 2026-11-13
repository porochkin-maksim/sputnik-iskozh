<?php declare(strict_types=1);

namespace Core\Contracts;

use Throwable;

interface ODataGatewayInterface
{
    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws Throwable
     */
    public function postDocument(string $entitySet, array $data): array;

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws Throwable
     */
    public function patchDocument(string $entitySet, string $guid, array $data): array;

    /**
     * @return array<string, mixed>
     *
     * @throws Throwable
     */
    public function deleteDocument(string $entitySet, string $guid): array;

    /**
     * @param array<string, string> $query параметры OData ($filter, $top, ...)
     *
     * @return array<string, mixed>
     *
     * @throws Throwable
     */
    public function list(string $entitySet, array $query = []): array;

    /**
     * $metadata сервиса (XML) для парсинга перечислений.
     *
     * @return string
     *
     * @throws Throwable
     */
    public function metadata(): string;
}
