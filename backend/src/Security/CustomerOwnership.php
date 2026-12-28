<?php

declare(strict_types=1);

namespace App\Security;

final class CustomerOwnership
{
    // Actor identifiers must come from a verified server-side security context.
    public function allows(string $actorTenant, string $actorCustomer, string $resourceTenant, string $resourceCustomer): bool
    {
        return $actorTenant !== '' && $actorCustomer !== '' && $actorTenant === $resourceTenant && $actorCustomer === $resourceCustomer;
    }
}
