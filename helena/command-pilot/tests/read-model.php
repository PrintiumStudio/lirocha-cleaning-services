<?php
declare(strict_types=1);

require __DIR__ . '/../lab/index.php';

use Synmeron\Helena\Actor;

function verify(bool $condition, string $case): void
{
    if (!$condition) {
        throw new RuntimeException($case);
    }
}

$now = new DateTimeImmutable('2026-12-05T15:00:00Z');
[$model, $owner] = pilotFixture($now);
foreach ([
    new Actor($owner->tenant, $owner->id, 'staff'),
    new Actor($owner->tenant, $owner->id, 'viewer'),
    new Actor($owner->tenant, $owner->id + 1, 'owner'),
    new Actor('22222222-2222-4222-a222-222222222222', $owner->id, 'owner'),
] as $denied) {
    try {
        $model->read($denied, 'en-US', $now);
        throw new RuntimeException('Unexpected fixture disclosure');
    } catch (DomainException $e) {
        verify($e->getMessage() === 'pilot_forbidden', 'Domain denial reason');
    }
}
foreach (['en-US', 'pt-BR', 'es-US'] as $locale) {
    $data = $model->read($owner, $locale, $now);
    $brief = $data['briefing'];
    verify($data['synthetic'] && !$brief['actual_revenue'] && !$brief['forecast'], 'Synthetic output flags');
    verify($brief['locale'] === $locale && count($brief['coverage']) === 7, 'Locale and domain coverage');
    verify($brief['coverage']['sales']['status'] === 'current', 'Current sales data');
    verify($brief['coverage']['booking']['status'] === 'partial', 'Partial operation data');
    verify($brief['coverage']['inventory']['status'] === 'stale', 'Stale inventory data');
    verify($brief['coverage']['finance']['status'] === 'unavailable' && $brief['metrics']['finance'] === [], 'Absence is not zero');
    verify(count($data['alerts']) === 1 && !$data['alerts'][0]['current'], 'Partial source alert');
    verify($brief['priority_alerts'] === $data['alerts'], 'Existing briefing alert contract');
}
$expired = $model->read($owner, 'en-US', $now->modify('+13 minutes'));
verify($expired['briefing']['coverage']['sales']['status'] === 'stale', 'Exactly at validity boundary');
verify($model->read($owner, 'en-US', $now)['briefing']['coverage']['sales']['status'] === 'current', 'Read leaves snapshot immutable');
echo "Pilot role, owner and tenant isolation, source validity, briefing, and immutable reads: PASS\n";
