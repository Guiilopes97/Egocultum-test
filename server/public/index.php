<?php

declare(strict_types=1);

/**
 * Front controller / router do servidor embutido do PHP:
 *
 *   php -S 0.0.0.0:8080 -t public/app public/index.php
 *
 * - /api/*            → API JSON
 * - ficheiro existente → servido tal como está (build do React em public/app)
 * - resto             → index.html do React (SPA)
 */

use App\Bootstrap;

require __DIR__ . '/../vendor/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (str_starts_with($path, '/api/') || $path === '/api') {
    $body = null;
    $raw = file_get_contents('php://input', length: 1_048_577);
    if (is_string($raw) && strlen($raw) > 1_048_576) {
        (new App\Http\Response(413, ['error' => 'payload_too_large', 'message' => 'O ficheiro é demasiado grande (máximo 1 MB).']))->send();

        return true;
    }
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        $body = is_array($decoded) ? $decoded : [];
    }

    Bootstrap::api()
        ->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_GET, $body)
        ->send();

    return true;
}

$appDir = __DIR__ . '/app';
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file($appDir . $path)) {
    return false; // o servidor embutido serve o ficheiro estático
}

$index = $appDir . '/index.html';
if (is_file($index)) {
    header('Content-Type: text/html; charset=utf-8');
    readfile($index);

    return true;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "O cliente ainda não foi compilado. Em desenvolvimento use o Vite (client/) em http://localhost:5173.\n";

return true;
