<?php
declare(strict_types=1);

require __DIR__ . '/access-policy.php';

$token = bin2hex(random_bytes(32));
$issued = (string) ($now->getTimestamp() - 1);
checkAccess(adminPilotIdentity(str_repeat('a', 64), $token, $issued, $now) === null, 'Wrong cookie rejected');
$identity = adminPilotIdentity($token, $token, $issued, $now);
checkAccess($identity !== null, 'Fixture cookie restored');
foreach (['en-US' => 'Executive briefing', 'pt-BR' => 'Resumo executivo', 'es-US' => 'Resumen ejecutivo'] as $locale => $title) {
    [$status, $body] = adminPilotResponse('GET', '/', $locale, $identity, $now);
    checkAccess($status === 200 && str_contains($body, $title), 'Localized, authorized view');
    checkAccess(!str_contains($body, '<form') && !str_contains($body, '<button'), 'No write controls');
}
foreach ([
    ['GET', '/', 'en-US', null, 401],
    ['GET', '/pilot.css', 'en-US', null, 401],
    ['GET', '/', 'en-US', array_replace($identity, ['actor_id' => -1]), 403],
    ['GET', '/', 'en-US', array_replace($identity, ['expires_at' => $now->getTimestamp()]), 401],
    ['GET', '/', ['en-US'], $identity, 400],
    ['GET', '/unknown', 'en-US', $identity, 404],
    ['POST', '/', 'en-US', $identity, 405],
] as [$method, $path, $locale, $principal, $expected]) {
    [$status, $body] = adminPilotResponse($method, $path, $locale, $principal, $now);
    checkAccess($status === $expected && $body === '', 'Fail closed without disclosing content');
}
[$status, $body, $type] = adminPilotResponse('GET', '/pilot.css', 'en-US', $identity, $now);
checkAccess($status === 200 && $body !== '' && $type === 'text/css', 'Authorized stylesheet');
echo "HAI-11 synthetic session flow and read-only HAI-10 rendering: PASS\n";
