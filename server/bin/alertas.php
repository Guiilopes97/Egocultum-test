<?php

declare(strict_types=1);

/**
 * Comando de verificação: lê um ficheiro no formato da resposta da Open-Meteo
 * e imprime os alertas que as regras geram.
 *
 *   php bin/alertas.php ../exemplo.json
 *   php bin/alertas.php ../exemplo.json --json
 */

use App\Alerts\Alert;
use App\Alerts\AlertEngine;

require __DIR__ . '/../vendor/autoload.php';

$args = array_slice($argv, 1);
$asJson = in_array('--json', $args, true);
$files = array_values(array_filter($args, fn (string $a) => !str_starts_with($a, '--')));

if (count($files) !== 1) {
    fwrite(STDERR, "Uso: php bin/alertas.php <ficheiro.json> [--json]\n");
    exit(2);
}

$path = $files[0];
if (!is_file($path) || !is_readable($path)) {
    fwrite(STDERR, "Não consegui ler o ficheiro: {$path}\n");
    exit(1);
}

try {
    $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    fwrite(STDERR, "JSON inválido em {$path}: {$e->getMessage()}\n");
    exit(1);
}

$daily = is_array($data) && is_array($data['daily'] ?? null) ? $data['daily'] : [];
$alerts = (new AlertEngine())->evaluate($daily);

if ($asJson) {
    echo json_encode(array_map(fn (Alert $a) => $a->toArray(), $alerts), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

$days = is_array($daily['time'] ?? null) ? count($daily['time']) : 0;
echo sprintf("%s — %d dias de previsão, %d alerta(s)\n\n", basename($path), $days, count($alerts));

if ($alerts === []) {
    echo "Sem alertas.\n";
    exit(0);
}

foreach ($alerts as $alert) {
    $when = $alert->start === $alert->end ? $alert->start : "{$alert->start} a {$alert->end}";
    echo sprintf("  %-23s  %s\n", $when, $alert->message());
}
