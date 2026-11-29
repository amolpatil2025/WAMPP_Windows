<?php
declare(strict_types=1);

/**
 * Localhost phpinfo snapshot for one PHP build.
 * The panel calls this over HTTP (FastCGI) or with that version's php.exe.
 */
$remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$cli = PHP_SAPI === 'cli';
if (!$cli && !in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Localhost only');
}

require dirname(__DIR__) . '/includes/phpinfo-snapshot.php';

if (!$cli) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
    $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
}
echo json_encode(phpinfo_snapshot(), $flags);
