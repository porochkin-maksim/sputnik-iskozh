<?php declare(strict_types=1);

namespace App\Services\OData;

readonly class ODataConfig
{
    public function __construct(
        private ?string $url = null,
        private ?string $userName = null,
        private ?string $password = null,
    )
    {
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getUserName(): ?string
    {
        return $this->userName;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function isFilled(): bool
    {
        return $this->url && $this->userName && $this->password;
    }
}
