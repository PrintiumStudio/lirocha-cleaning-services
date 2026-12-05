<?php
declare(strict_types=1);

require_once __DIR__ . '/../lab/index.php';

use Synmeron\Helena\AdminAccessPilot\AccessPolicy;

function checkAccess(bool $condition, string $case): void
{
    if (!$condition) {
        throw new RuntimeException($case);
    }
}

$now = new DateTimeImmutable('2026-12-05T15:00:00Z');
[, $owner] = pilotFixture($now);
$valid = [
    'tenant' => $owner->tenant, 'actor_id' => $owner->id, 'role' => 'owner',
    'issued_at' => $now->getTimestamp() - 10, 'expires_at' => $now->getTimestamp() + 800,
];
checkAccess(AccessPolicy::authorize($valid, $owner, $now) == $owner, 'Bound owner');
foreach ([
    [null, 'unauthenticated'],
    [array_replace($valid, ['expires_at' => $now->getTimestamp()]), 'unauthenticated'],
    [array_replace($valid, ['issued_at' => $now->getTimestamp() + 1]), 'unauthenticated'],
    [array_replace($valid, ['expires_at' => $now->getTimestamp() + 901]), 'unauthenticated'],
    [array_replace($valid, ['issued_at' => (string) $valid['issued_at']]), 'unauthenticated'],
    [array_replace($valid, ['role' => 'staff']), 'forbidden'],
    [array_replace($valid, ['role' => 'viewer']), 'forbidden'],
    [array_replace($valid, ['actor_id' => $owner->id + 1]), 'forbidden'],
    [array_replace($valid, ['tenant' => '22222222-2222-4222-a222-222222222222']), 'forbidden'],
] as [$identity, $reason]) {
    try {
        AccessPolicy::authorize($identity, $owner, $now);
        throw new RuntimeException('Unexpected access');
    } catch (DomainException $exception) {
        checkAccess($exception->getMessage() === $reason, 'Expected rejection reason');
    }
}
echo "HAI-11 identity, expiry, role, owner and tenant binding: PASS\n";
