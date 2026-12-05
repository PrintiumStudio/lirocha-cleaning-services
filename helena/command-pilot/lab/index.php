<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ReadModel.php';

use Synmeron\Helena\Actor;
use Synmeron\Helena\CommandPilot\ReadModel;

function pilotFixture(DateTimeImmutable $now): array
{
    $tenant = '11111111-1111-4111-a111-111111111111';
    $stamp = static fn (int $minutes): string => gmdate('Y-m-d\TH:i:s\Z', $now->getTimestamp() + 60 * $minutes);
    $source = static fn (string $kind, string $status, int $offset, array $metrics): array => [
        'kind' => $kind, 'status' => $status, 'period' => ['as_of' => $stamp($offset)],
        'captured_at' => $stamp($offset), 'expires_at' => $stamp($offset + 15), 'metrics' => $metrics,
    ];
    $model = new ReadModel($tenant, 1, ['sources' => [
        'sales' => $source('synthetic_helena_ledger', 'current', -2, ['opportunities' => 12, 'qualified' => 8]),
        'booking' => $source('synthetic_helena_ledger', 'partial', -2, ['requests' => 5]),
        'inventory' => $source('synthetic_core_contract_fixture', 'current', -25, ['low_stock_count' => 2]),
    ]], [
        ['rule' => 'source_partial', 'domain' => 'booking', 'severity' => 'info',
            'priority' => 1, 'current' => false, 'lifecycle' => 'open'],
    ]);
    return [$model, new Actor($tenant, 1, 'owner')];
}

function renderPilot(array $data, string $locale): void
{
    $labels = [
        'en-US' => ['Command Center', 'Synthetic lab', 'Source coverage', 'Captured', 'Valid until', 'Alerts', 'Executive briefing', 'No alerts', 'Current', 'Partial', 'Stale', 'Unavailable', 'Source'],
        'pt-BR' => ['Central de comando', 'Laboratório com dados sintéticos', 'Cobertura das fontes', 'Captura', 'Válido até', 'Alertas', 'Resumo executivo', 'Sem alertas', 'Atual', 'Parcial', 'Desatualizada', 'Indisponível', 'Fonte'],
        'es-US' => ['Centro de mando', 'Laboratorio con datos sintéticos', 'Cobertura de fuentes', 'Captura', 'Válido hasta', 'Alertas', 'Resumen ejecutivo', 'Sin alertas', 'Actual', 'Parcial', 'Desactualizada', 'No disponible', 'Fuente'],
    ];
    $domains = [
        'en-US' => ['Sales', 'Operations', 'Finance', 'Quality', 'Inventory', 'Training', 'Enterprise'],
        'pt-BR' => ['Vendas', 'Operações', 'Finanças', 'Qualidade', 'Estoque', 'Treinamento', 'Empresarial'],
        'es-US' => ['Ventas', 'Operaciones', 'Finanzas', 'Calidad', 'Inventario', 'Formación', 'Empresarial'],
    ];
    $terms = [
        'en-US' => ['Synthetic HELENA ledger', 'Synthetic Core fixture', 'Source is partial', 'Opportunities', 'Qualified', 'Requests', 'Low-stock items'],
        'pt-BR' => ['Registro sintético da HELENA', 'Dados de teste sintéticos do Core', 'Fonte com dados parciais', 'Oportunidades', 'Qualificadas', 'Solicitações', 'Itens com estoque baixo'],
        'es-US' => ['Registro sintético de HELENA', 'Datos de prueba sintéticos de Core', 'Fuente con datos parciales', 'Oportunidades', 'Calificadas', 'Solicitudes', 'Artículos con poco inventario'],
    ];
    $t = $labels[$locale];
    $names = array_combine(\Synmeron\Helena\Command\CM::DOMAINS, $domains[$locale]);
    $status = array_combine(['current', 'partial', 'stale', 'unavailable'], array_slice($t, 8, 4));
    $words = array_combine(['synthetic_helena_ledger', 'synthetic_core_contract_fixture', 'source_partial', 'opportunities', 'qualified', 'requests', 'low_stock_count'], $terms[$locale]);
    $brief = $data['briefing'];
    $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<!doctype html>
<html lang="<?= $e($locale) ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $e($t[0]) ?></title><link rel="stylesheet" href="pilot.css"></head>
<body><main>
<header><p><?= $e($t[1]) ?></p><h1><?= $e($t[0]) ?></h1>
<nav aria-label="Language"><a hreflang="en-US" lang="en-US" href="?lang=en-US">English</a> <a hreflang="pt-BR" lang="pt-BR" href="?lang=pt-BR">Português</a> <a hreflang="es-US" lang="es-US" href="?lang=es-US">Español</a></nav></header>
<section><h2><?= $e($t[2]) ?></h2><ul class="coverage">
<?php foreach ($brief['coverage'] as $domain => $source): ?>
<li><h3><?= $e($names[$domain]) ?></h3><p><?= $e($status[$source['status']]) ?></p>
<?php if ($source['captured_at'] !== null): ?>
<dl><dt><?= $e($t[12]) ?></dt><dd><?= $e($words[$source['kind']]) ?></dd>
<dt><?= $e($t[3]) ?></dt><dd><time datetime="<?= $e($source['captured_at']) ?>"><?= $e($source['captured_at']) ?></time></dd>
<dt><?= $e($t[4]) ?></dt><dd><time datetime="<?= $e($source['expires_at']) ?>"><?= $e($source['expires_at']) ?></time></dd></dl>
<?php endif; ?></li>
<?php endforeach; ?>
</ul></section>
<section><h2><?= $e($t[5]) ?></h2>
<?php if ($data['alerts'] === []): ?><p><?= $e($t[7]) ?></p><?php else: ?><ul>
<?php foreach ($data['alerts'] as $alert): ?><li><?= $e($names[$alert['domain']]) ?> · <?= $e($words[$alert['rule']] ?? $alert['rule']) ?></li><?php endforeach; ?>
</ul><?php endif; ?></section>
<section><h2><?= $e($t[6]) ?></h2>
<?php foreach ($brief['metrics'] as $domain => $metrics): ?>
<?php if ($metrics === []): continue; endif; ?>
<h3><?= $e($names[$domain]) ?> · <?= $e($status[$brief['coverage'][$domain]['status']]) ?></h3><dl>
<?php foreach ($metrics as $metric => $value): ?><dt><?= $e($words[$metric] ?? $metric) ?></dt><dd><?= $e($value ?? '—') ?></dd><?php endforeach; ?></dl>
<?php endforeach; ?>
</section></main></body></html>
    <?php
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['SERVER_ADDR'] ?? $_SERVER['SERVER_NAME'] ?? '', ['127.0.0.1', '::1'], true)
        || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        http_response_code(404);
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        exit;
    }
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/html; charset=utf-8');
    $locale = $_GET['lang'] ?? 'en-US';
    if (!in_array($locale, \Synmeron\Helena\Command\CM::LOCALES, true)) {
        http_response_code(400);
        exit;
    }
    $now = new DateTimeImmutable();
    [$model, $actor] = pilotFixture($now);
    renderPilot($model->read($actor, $locale, $now), $locale);
}
