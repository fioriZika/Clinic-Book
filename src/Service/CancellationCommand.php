<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Role;

final class CancellationCommand
{
    public function __construct(
        public readonly int $appointmentId,
        public readonly int $actorUserId,
        public readonly Role $actorRole,
    ) {
    }
}
