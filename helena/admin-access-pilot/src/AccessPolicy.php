<?php
declare(strict_types=1);

namespace Synmeron\Helena\AdminAccessPilot;

require_once __DIR__ . '/../../src/Contracts.php';

use DateTimeImmutable;
use DomainException;
use Synmeron\Helena\Actor;

final class AccessPolicy
{
    public static function authorize(?array $identity, Actor $owner, DateTimeImmutable $now): Actor
    {
        if ($identity === null) {
            throw new DomainException('unauthenticated');
        }
        $issued = $identity['issued_at'] ?? null;
        $expires = $identity['expires_at'] ?? null;
        $time = $now->getTimestamp();
        if (!is_int($issued) || !is_int($expires) || $issued < 0 || $issued > $time
            || $expires <= $time || $expires - $issued > 900) {
            throw new DomainException('unauthenticated');
        }
        if (($identity['tenant'] ?? null) !== $owner->tenant
            || ($identity['actor_id'] ?? null) !== $owner->id
            || ($identity['role'] ?? null) !== 'owner' || $owner->role !== 'owner') {
            throw new DomainException('forbidden');
        }
        return new Actor($owner->tenant, $owner->id, 'owner');
    }
}
