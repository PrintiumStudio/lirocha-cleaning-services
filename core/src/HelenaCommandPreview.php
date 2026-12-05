<?php
declare(strict_types=1);

namespace LiRocha\Core;

final class HelenaCommandPreview {
    public static function read(Auth $auth, array $tenant, string $authorization, array $query, string $body): array
    {
        $actor = $auth->actor($authorization);
        if (!$actor) {
            return [401, ['error' => 'Authentication required']];
        }
        if ($actor['role'] !== 'owner') {
            return [403, ['error' => 'Access denied']];
        }
        if ($query !== [] || $body !== '') {
            return [400, ['error' => 'Unexpected request input']];
        }

        $organization = $tenant['organization_id'];
        $sample = 1 + hexdec(substr(hash('sha256', $organization), 0, 2));
        return [200, [
            'organization_id' => $organization,
            'synthetic' => true,
            'summary' => ['leads' => $sample, 'jobs' => intdiv($sample, 2)],
            'alerts' => ['Inventory source is unavailable in this pilot.'],
            'sources' => [
                ['name' => 'Sales and operations', 'status' => 'current',
                    'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 900)],
                ['name' => 'Inventory', 'status' => 'unavailable', 'expires_at' => null],
            ],
        ]];
    }
}
