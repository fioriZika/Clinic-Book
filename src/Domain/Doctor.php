<?php

declare(strict_types=1);

namespace App\Domain;

final class Doctor
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $specialty,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'specialty' => $this->specialty,
        ];
    }
}
