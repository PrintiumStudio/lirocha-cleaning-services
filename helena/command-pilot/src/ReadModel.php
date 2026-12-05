<?php
declare(strict_types=1);

namespace Synmeron\Helena\CommandPilot;

require_once __DIR__ . '/../../command/src/BriefingComposer.php';
require_once __DIR__ . '/../../command/src/SnapshotPolicy.php';

use DateTimeImmutable;
use DomainException;
use Synmeron\Helena\Actor;
use Synmeron\Helena\Command\{BriefingComposer, CM, SnapshotPolicy};

final class ReadModel
{
    public function __construct(
        private readonly string $tenant,
        private readonly int $owner,
        private readonly array $snapshot,
        private readonly array $alerts,
    ) {}

    public function read(Actor $actor, string $locale, DateTimeImmutable $clock): array
    {
        if ($actor->role !== 'owner' || $actor->tenant !== $this->tenant || $actor->id !== $this->owner) {
            throw new DomainException('pilot_forbidden');
        }
        CM::one($locale, CM::LOCALES);
        $now = gmdate('Y-m-d\TH:i:s\Z', $clock->getTimestamp());
        $sources = [];
        foreach (CM::DOMAINS as $domain) {
            $source = $this->snapshot['sources'][$domain] ?? null;
            if ($source === null) {
                $sources[$domain] = [
                    'kind' => null, 'status' => 'unavailable', 'period' => [],
                    'captured_at' => null, 'expires_at' => null, 'metrics' => [],
                ];
                continue;
            }
            $source['status'] = SnapshotPolicy::status($source, $now);
            if ($source['status'] === 'unavailable') {
                $source['metrics'] = [];
            }
            $sources[$domain] = $source;
        }

        $alerts = [];
        foreach (array_slice($this->alerts, 0, 20) as $alert) {
            $alerts[] = [
                'rule' => $alert['rule'],
                'domain' => $alert['domain'],
                'severity' => $alert['severity'],
                'priority' => $alert['priority'],
                'current' => $alert['current'] && ($sources[$alert['domain']]['status'] ?? null) === 'current',
                'lifecycle' => $alert['lifecycle'],
            ];
        }
        $briefing = BriefingComposer::compose(['sources' => $sources], $locale, $alerts);
        foreach ($briefing['coverage'] as $domain => &$coverage) {
            $coverage['expires_at'] = $sources[$domain]['expires_at'];
        }
        unset($coverage);

        return ['briefing' => $briefing, 'alerts' => $alerts, 'synthetic' => true];
    }
}
