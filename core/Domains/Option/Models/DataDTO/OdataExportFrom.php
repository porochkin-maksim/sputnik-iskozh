<?php declare(strict_types=1);

namespace Core\Domains\Option\Models\DataDTO;

class OdataExportFrom implements DataDTOInterface
{
    private ?string $date = null;

    public function getDate(): ?string
    {
        return $this->date;
    }

    public function setDate(?string $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function jsonSerialize(): array
    {
        return [
            'date' => $this->getDate(),
        ];
    }
}