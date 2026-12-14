<?php

declare(strict_types=1);

namespace App\Domain;

final class Patient
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $phone,
        public readonly string $email,
        public readonly string $dateOfBirth,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'dateOfBirth' => $this->dateOfBirth,
        ];
    }
}
