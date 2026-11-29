<?php
declare(strict_types=1);

require dirname(__DIR__) . '/htdocs/panel/includes/bootstrap.php';

if (!function_exists('regenerate_nginx_stack')) {
    fwrite(STDERR, "Nginx helper is not loaded.\n");
    exit(1);
}

$result = regenerate_nginx_stack(true);
$line = (string)($result['message'] ?? 'done');
if (!empty($result['detail'])) {
    $line .= "\n" . $result['detail'];
}
fwrite(!empty($result['ok']) ? STDOUT : STDERR, $line . PHP_EOL);
exit(!empty($result['ok']) ? 0 : 1);
