<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/AccessPolicy.php';
require_once __DIR__ . '/../../command-pilot/lab/index.php';

use Synmeron\Helena\AdminAccessPilot\AccessPolicy;
use Synmeron\Helena\Command\CM;

function adminPilotResponse(
    string $method,
    string $path,
    mixed $locale,
    ?array $serverIdentity,
    DateTimeImmutable $now,
): array {
    if ($path !== '/' && $path !== '/pilot.css') {
        return [404, '', 'text/plain'];
    }
    if ($method !== 'GET') {
        return [405, '', 'text/plain'];
    }
    [$model, $owner] = pilotFixture($now);
    try {
        $actor = AccessPolicy::authorize($serverIdentity, $owner, $now);
    } catch (DomainException $exception) {
        return [$exception->getMessage() === 'unauthenticated' ? 401 : 403, '', 'text/plain'];
    }
    if (!in_array($locale, CM::LOCALES, true)) {
        return [400, '', 'text/plain'];
    }
    if ($path === '/pilot.css') {
        return [200, file_get_contents(__DIR__ . '/../../command-pilot/lab/pilot.css'), 'text/css'];
    }
    $data = $model->read($actor, $locale, $now);
    ob_start();
    try {
        renderPilot($data, $locale);
        return [200, (string) ob_get_contents(), 'text/html'];
    } finally {
        ob_end_clean();
    }
}

function adminPilotIdentity(mixed $cookie, mixed $token, mixed $issued, DateTimeImmutable $now): ?array
{
    if (!is_string($cookie) || !is_string($token) || !preg_match('/^[0-9a-f]{64}$/D', $cookie)
        || !preg_match('/^[0-9a-f]{64}$/D', $token) || !hash_equals($token, $cookie)
        || !is_string($issued) || !preg_match('/^[0-9]{10}$/D', $issued)) {
        return null;
    }
    [, $owner] = pilotFixture($now);
    return [
        'tenant' => $owner->tenant, 'actor_id' => $owner->id, 'role' => $owner->role,
        'issued_at' => (int) $issued, 'expires_at' => (int) $issued + 900,
    ];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__
    || PHP_SAPI === 'cli-server' && realpath($_SERVER['DOCUMENT_ROOT'] ?? '') === __DIR__) {
    if (PHP_SAPI !== 'cli-server'
        || !in_array($_SERVER['SERVER_ADDR'] ?? $_SERVER['SERVER_NAME'] ?? '', ['127.0.0.1', '::1'], true)
        || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        http_response_code(404);
        exit;
    }
    $now = new DateTimeImmutable();
    $identity = adminPilotIdentity(
        $_COOKIE['helena_admin_fixture'] ?? null,
        getenv('HELENA_HAI11_SESSION_TOKEN'),
        getenv('HELENA_HAI11_SESSION_ISSUED'),
        $now,
    );
    [$status, $body, $type] = adminPilotResponse(
        $_SERVER['REQUEST_METHOD'] ?? '',
        parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '',
        $_GET['lang'] ?? 'en-US',
        $identity,
        $now,
    );
    http_response_code($status);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    header("Content-Type: $type; charset=utf-8");
    if ($status === 405) {
        header('Allow: GET');
    }
    echo $body;
}
