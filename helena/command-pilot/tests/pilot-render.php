<?php
declare(strict_types=1);

require __DIR__ . '/read-model.php';

foreach (['en-US' => 'Executive briefing', 'pt-BR' => 'Resumo executivo', 'es-US' => 'Resumen ejecutivo'] as $locale => $title) {
    $data = $model->read($owner, $locale, $now);
    $data['alerts'][0]['rule'] = '<script>alert(1)</script>';
    ob_start();
    renderPilot($data, $locale);
    $html = ob_get_clean();
    verify(str_contains($html, '<html lang="' . $locale . '">') && str_contains($html, $title), 'Localized render');
    verify(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>'), 'Escaped display text');
    verify(!str_contains($html, '<form') && !str_contains($html, '<button'), 'No action controls');
    verify(str_contains($html, '<time datetime=') && str_contains($html, 'pilot.css'), 'Source timestamps and local CSS');
}
echo "Pilot localized HTML, escaping, timestamps, and read-only interface: PASS\n";
