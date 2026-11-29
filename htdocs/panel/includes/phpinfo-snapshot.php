<?php
declare(strict_types=1);

/** Live runtime facts for the PHP process that loads this file. Same source as phpinfo(). */
function phpinfo_access_label(int $access): string
{
    // 1 user, 2 per-dir, 4 system, 7 all. This PHP build does not expose the PHP_INI_* constants.
    if ($access === 7) {
        return 'All';
    }
    $parts = [];
    if ($access & 1) {
        $parts[] = 'User';
    }
    if ($access & 2) {
        $parts[] = 'Per-dir';
    }
    if ($access & 4) {
        $parts[] = 'System';
    }
    return $parts !== [] ? implode(', ', $parts) : 'None';
}

function phpinfo_snapshot(): array
{
    $raw = ini_get_all();
    if (!is_array($raw)) {
        $raw = [];
    }
    ksort($raw, SORT_NATURAL | SORT_FLAG_CASE);

    $settings = [];
    foreach ($raw as $name => $row) {
        if (!is_array($row)) {
            continue;
        }
        $local = (string)($row['local_value'] ?? '');
        $global = (string)($row['global_value'] ?? '');
        $settings[] = [
            'name' => (string)$name,
            'local' => $local,
            'global' => $global,
            'differs' => $local !== $global,
            'access' => phpinfo_access_label((int)($row['access'] ?? 0)),
        ];
    }

    $extensions = get_loaded_extensions();
    sort($extensions, SORT_NATURAL | SORT_FLAG_CASE);

    $ini = php_ini_loaded_file();
    $pick = static function (string $key): string {
        $value = ini_get($key);
        return $value === false ? '' : (string)$value;
    };

    return [
        'version' => PHP_VERSION,
        'sapi' => PHP_SAPI,
        'zend' => zend_version(),
        'ini' => str_replace('\\', '/', $ini === false ? '' : $ini),
        'extension_dir' => str_replace('\\', '/', $pick('extension_dir')),
        'server' => (string)($_SERVER['SERVER_SOFTWARE'] ?? ''),
        'memory_limit' => $pick('memory_limit'),
        'max_execution_time' => $pick('max_execution_time'),
        'post_max_size' => $pick('post_max_size'),
        'upload_max_filesize' => $pick('upload_max_filesize'),
        'max_file_uploads' => $pick('max_file_uploads'),
        'timezone' => $pick('date.timezone'),
        'display_errors' => $pick('display_errors'),
        'error_reporting' => $pick('error_reporting'),
        'extensions' => array_values($extensions),
        'settings' => $settings,
    ];
}
