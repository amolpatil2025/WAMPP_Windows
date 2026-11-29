<?php
declare(strict_types=1);

if (!defined('CONTROL_PANEL_ROUTED')) {
    header('Location: /?' . http_build_query(array_merge($_GET, array('f' => 'ini'))), true, 307);
    exit;
}

/* ini.php - Local-only php.ini viewer/editor */

if (!in_array((string)($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Access denied. Localhost only.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (!isset($_SESSION['site_manager_token'])) {
    $_SESSION['site_manager_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['site_manager_token'];

function iniUiEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function iniUiRead(string $path): string
{
    $content = @file_get_contents($path);
    return $content === false ? '' : $content;
}

function iniUiBackupName(string $path): string
{
    return $path . '.backup-' . date('Ymd-His');
}

function iniUiRestartServices(): array
{
    $vbsPath = 'C:/nginx/restart-services.vbs';

    if (!is_file($vbsPath) || !is_readable($vbsPath)) {
        return [false, 'Restart script not found or unreadable: ' . $vbsPath];
    }

    if (!function_exists('exec')) {
        return [false, 'PHP exec() is unavailable.'];
    }

    $disabled = array_filter(array_map('trim', explode(',', (string)ini_get('disable_functions'))));
    if (in_array('exec', $disabled, true)) {
        return [false, 'PHP exec() is disabled in php.ini.'];
    }

    $windowsPath = str_replace('/', '\\', $vbsPath);
    $command = 'start "" /B wscript.exe ' . escapeshellarg($windowsPath) . ' >nul 2>&1';
    $output = [];
    $exitCode = 0;
    exec($command, $output, $exitCode);

    if ($exitCode !== 0) {
        return [false, 'Could not launch restart script. Exit code: ' . $exitCode];
    }

    return [true, 'Restart initiated. Nginx and PHP FastCGI will return shortly.'];
}

$iniPath = php_ini_loaded_file();
$message = '';
$messageType = 'success';
$restartStarted = false;
$activeTab = (string)($_GET['tab'] ?? 'settings');
if (!in_array($activeTab, ['settings', 'editor', 'backups'], true)) $activeTab = 'settings';

if ($iniPath === false || $iniPath === '') {
    http_response_code(500);
    exit('PHP did not report a loaded php.ini file.');
}

$iniPath = str_replace('\\', '/', $iniPath);
$iniDirectory = dirname($iniPath);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        exit('This form expired. Reload the page and try again.');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'restart_services') {
        [$restartStarted, $restartMessage] = iniUiRestartServices();
        $message = $restartMessage;
        $messageType = $restartStarted ? 'success' : 'error';
    }

    if ($action === 'save') {
        $activeTab = 'editor';
        $newContent = (string)($_POST['ini_content'] ?? '');
        $newContent = str_replace(["\r\n", "\r"], "\n", $newContent);

        if (!is_file($iniPath)) {
            $message = 'The loaded php.ini file does not exist.';
            $messageType = 'error';
        } elseif (!is_readable($iniPath) || !is_writable($iniPath)) {
            $message = 'PHP cannot edit php.ini. Run PHP with suitable Windows permissions or edit the file as Administrator.';
            $messageType = 'error';
        } elseif (trim($newContent) === '') {
            $message = 'Refusing to save an empty php.ini file.';
            $messageType = 'error';
        } else {
            $backup = iniUiBackupName($iniPath);
            $before = iniUiRead($iniPath);

            if (!@copy($iniPath, $backup)) {
                $message = 'Could not create a backup. Changes were not saved.';
                $messageType = 'error';
            } else {
                $temp = $iniPath . '.tmp-' . bin2hex(random_bytes(4));
                $written = @file_put_contents($temp, $newContent, LOCK_EX);

                if ($written === false || $written !== strlen($newContent)) {
                    @unlink($temp);
                    $message = 'Could not write the temporary configuration file.';
                    $messageType = 'error';
                } else {
                    $replaced = @rename($temp, $iniPath);
                    if (!$replaced) {
                        $replaced = @file_put_contents($iniPath, $newContent, LOCK_EX) !== false;
                        @unlink($temp);
                    }

                    if ($replaced) {
                        clearstatcache(true, $iniPath);
                        $message = 'php.ini saved. Backup: ' . basename($backup) . '. Restart PHP FastCGI on port 9124 to apply the changes.';
                    } else {
                        @file_put_contents($iniPath, $before, LOCK_EX);
                        $message = 'Save failed. The previous content was restored.';
                        $messageType = 'error';
                    }
                }
            }
        }
    }

    if ($action === 'restore') {
        $activeTab = 'backups';
        $backupName = basename((string)($_POST['backup'] ?? ''));
        $backupPath = $iniDirectory . DIRECTORY_SEPARATOR . $backupName;
        $prefix = basename($iniPath) . '.backup-';

        if (strpos($backupName, $prefix) !== 0 || !is_file($backupPath)) {
            $message = 'Invalid backup selected.';
            $messageType = 'error';
        } elseif (!is_writable($iniPath)) {
            $message = 'php.ini is not writable.';
            $messageType = 'error';
        } else {
            @copy($iniPath, iniUiBackupName($iniPath));
            if (@copy($backupPath, $iniPath)) {
                clearstatcache(true, $iniPath);
                $message = 'Backup restored. Restart PHP FastCGI to apply it.';
            } else {
                $message = 'Could not restore the backup.';
                $messageType = 'error';
            }
        }
    }
}

$iniContent = iniUiRead($iniPath);
$allSettings = ini_get_all(null, true);
if (!is_array($allSettings)) $allSettings = [];
ksort($allSettings, SORT_NATURAL | SORT_FLAG_CASE);
$backups = glob($iniPath . '.backup-*') ?: [];
usort($backups, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));

$important = [
    'display_errors', 'display_startup_errors', 'error_reporting', 'log_errors', 'error_log',
    'memory_limit', 'max_execution_time', 'max_input_time', 'post_max_size',
    'upload_max_filesize', 'max_file_uploads', 'date.timezone', 'extension_dir'
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>PHP Configuration Manager</title>
    <style>
        :root{--blue:#2563eb;--dark:#0f172a;--red:#dc2626;--green:#15803d;--amber:#b45309;--bg:#f1f5f9;--border:#e2e8f0;--muted:#64748b}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--dark);font:14px Arial,sans-serif}.header{background:var(--dark);color:#fff;padding:20px}.wrap{max-width:1500px;margin:auto}.head{display:flex;justify-content:space-between;gap:15px;align-items:center;flex-wrap:wrap}.head h1{margin:0 0 5px}.head p{margin:0;color:#cbd5e1}.main{padding:22px 14px}.card{background:#fff;border:1px solid var(--border);border-radius:12px;box-shadow:0 3px 12px #0f172a0d;margin-bottom:18px;overflow:hidden}.pad{padding:18px}.tabs,.actions{display:flex;gap:8px;flex-wrap:wrap}.btn{border:0;border-radius:7px;padding:10px 14px;font-weight:700;cursor:pointer;text-decoration:none;background:#e2e8f0;color:#1e293b}.btn.blue,.tab.active{background:var(--blue);color:#fff}.btn.red{background:var(--red);color:#fff}.btn.green{background:var(--green);color:#fff}.meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:12px}.box{padding:14px;border:1px solid var(--border);border-radius:9px}.label{color:var(--muted);font-size:12px;margin-bottom:6px}.value{font-weight:700;overflow-wrap:anywhere}.alert{padding:13px 16px;border-radius:8px;margin-bottom:17px;font-weight:700}.alert.success{background:#dcfce7;color:#166534}.alert.error{background:#fee2e2;color:#991b1b}.alert.warning{background:#fef3c7;color:#92400e}.notice{background:#fef3c7;color:#92400e;border:1px solid #fcd34d;padding:13px;border-radius:8px;margin-bottom:15px}.toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}.search{min-width:320px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:7px}.editor{width:100%;min-height:650px;resize:vertical;background:#111827;color:#d1fae5;border:0;border-radius:8px;padding:16px;font:13px/1.55 Consolas,monospace;tab-size:4;white-space:pre}.tablewrap{overflow:auto;max-height:700px}table{width:100%;border-collapse:collapse}th,td{padding:11px 13px;border-bottom:1px solid var(--border);text-align:left;vertical-align:top}th{position:sticky;top:0;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase}.name{font:700 13px Consolas,monospace}.current{color:#166534;font-weight:700}.global{color:#1e40af}.empty{text-align:center;color:var(--muted);padding:35px}@media(max-width:700px){.search{min-width:100%;width:100%}.main{padding:12px 7px}}
    </style>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="/control-panel/panel.css">
    <style>
        body.companion-page{--blue:#147d70;--dark:#24343b;--bg:#e9eef2;--border:#c8d1d8;--muted:#52646d;background:#e9eef2;color:#24343b;font:14px/1.6 'Manrope',sans-serif;letter-spacing:0}
        .companion-page .companion-nav{display:flex;gap:8px;flex-wrap:wrap;padding:12px 16px;border-bottom:1px solid #c8d1d8}
        .companion-page .companion-nav a{padding:6px 12px;border-radius:6px;color:#24343b;text-decoration:none;font-weight:700}
        .companion-page .companion-nav a[aria-current="page"]{background:#147d70;color:#fff}
        .companion-page .header{background:#e9eef2;color:#24343b;padding:16px}
        .companion-page .head h1{font-size:24px;line-height:1.3;overflow-wrap:anywhere}
        .companion-page .head p{color:#52646d}
        .companion-page .card{background:#e9eef2;border-radius:8px;box-shadow:6px 6px 14px #c8d1d8,-6px -6px 14px #fff}
        .companion-page .box{background:transparent;border-radius:6px;box-shadow:none;min-width:0}
        .companion-page .btn{font-family:inherit;line-height:1.4;background:#e9eef2;color:#24343b;border-radius:6px;box-shadow:3px 3px 7px #c8d1d8,-3px -3px 7px #fff}
        .companion-page .btn.blue,.companion-page .btn.green,.companion-page .tab.active{background:#147d70;color:#fff}
        .companion-page .btn.red{background:#b42332;color:#fff}
        .companion-page .search,.companion-page .editor{background:#e9eef2;color:#24343b;border:1px solid #c8d1d8;box-shadow:inset 3px 3px 7px #c8d1d8,inset -3px -3px 7px #fff;border-radius:6px}
        .companion-page .search{min-width:0;width:320px;max-width:100%;font-family:inherit}
        .companion-page table{width:100%;font:inherit;color:#24343b}
        .companion-page th{background:#dce5e9;color:#24343b}
        .companion-page td{border-color:#c8d1d8}
        .companion-page tbody tr:hover{background:#f5f8fa}
        .companion-page .name,.companion-page .current{color:#126b60}
        .companion-page .global,.companion-page .label{color:#52646d}
        .companion-page :is(a,button,input,textarea):focus-visible{outline:2px solid #147d70;outline-offset:3px}
        @media(max-width:600px){.companion-page .head>div{min-width:0;max-width:100%}.companion-page .actions{align-items:center}.companion-page .meta{grid-template-columns:minmax(0,1fr)}}
    </style>
</head>
<body class="companion-page">
<nav class="companion-nav" aria-label="Control panel"><a href="/">Dashboard</a><a href="/?f=file">Logs</a><a href="/?f=ini" aria-current="page">PHP settings</a></nav>
<header class="header"><div class="wrap head"><div><h1>PHP Configuration Manager</h1><p>View, edit, save, restore, and restart the local PHP/Nginx environment</p></div><div class="actions"><a class="btn" href="/">Dashboard</a><a class="btn blue" href="/?f=php" target="_blank" rel="noopener">PHP Info</a><form method="post" action="/?f=ini" onsubmit="return confirm('Restart Nginx and PHP FastCGI now? Local sites will be unavailable briefly.');"><input type="hidden" name="csrf_token" value="<?= iniUiEscape($csrfToken) ?>"><input type="hidden" name="action" value="restart_services"><button class="btn red" type="submit">Restart Nginx + PHP</button></form></div></div></header>
<main class="wrap main">
    <?php if ($message !== ''): ?><div class="alert <?= iniUiEscape($messageType) ?>"><?= iniUiEscape($message) ?></div><?php endif; ?>
    <section class="card"><div class="pad"><div class="meta"><div class="box"><div class="label">PHP version</div><div class="value"><?= iniUiEscape(PHP_VERSION) ?></div></div><div class="box"><div class="label">Loaded configuration</div><div class="value"><?= iniUiEscape($iniPath) ?></div></div><div class="box"><div class="label">File status</div><div class="value"><?= is_writable($iniPath) ? 'Writable' : 'Read only' ?></div></div><div class="box"><div class="label">Last modified</div><div class="value"><?= is_file($iniPath) ? iniUiEscape(date('d M Y, h:i:s A', (int)filemtime($iniPath))) : 'Unknown' ?></div></div></div></div></section>
    <div class="tabs"><a class="btn tab <?= $activeTab==='settings'?'active':'' ?>" href="/?f=ini&amp;tab=settings">Runtime Settings</a><a class="btn tab <?= $activeTab==='editor'?'active':'' ?>" href="/?f=ini&amp;tab=editor">Edit php.ini</a><a class="btn tab <?= $activeTab==='backups'?'active':'' ?>" href="/?f=ini&amp;tab=backups">Backups (<?= count($backups) ?>)</a></div><br>

    <?php if ($activeTab === 'settings'): ?>
        <section class="card"><div class="pad"><div class="toolbar"><div><h2 style="margin:0 0 4px">Current Runtime Configuration</h2><div class="label">Runtime values may differ from file values until PHP FastCGI is restarted.</div></div><input id="settingSearch" class="search" placeholder="Search configuration directives..."></div></div><div class="tablewrap"><table><thead><tr><th>Directive</th><th>Current/local value</th><th>Global value</th><th>Access</th></tr></thead><tbody id="settingRows">
                    <?php foreach ($allSettings as $name => $details): $local=(string)($details['local_value']??''); $global=(string)($details['global_value']??''); ?><tr data-search="<?= iniUiEscape(strtolower($name.' '.$local.' '.$global)) ?>"><td class="name"><?= iniUiEscape($name) ?></td><td class="current"><?= iniUiEscape($local === '' ? '(empty/off)' : $local) ?></td><td class="global"><?= iniUiEscape($global === '' ? '(empty/off)' : $global) ?></td><td><?= (int)($details['access']??0) ?></td></tr><?php endforeach; ?>
                    </tbody></table></div></section>
    <?php endif; ?>

    <?php if ($activeTab === 'editor'): ?>
        <section class="card"><div class="pad"><h2 style="margin-top:0">Edit php.ini</h2><div class="notice"><strong>Development use only.</strong> Saving creates a timestamped backup automatically. A PHP FastCGI restart is required before most changes become active. Incorrect configuration can stop PHP from starting.</div><form method="post" onsubmit="return confirm('Save changes to php.ini and create a backup?');"><input type="hidden" name="csrf_token" value="<?= iniUiEscape($csrfToken) ?>"><input type="hidden" name="action" value="save"><textarea class="editor" name="ini_content" spellcheck="false" required><?= iniUiEscape($iniContent) ?></textarea><div class="actions" style="margin-top:13px"><button class="btn green" type="submit">Save php.ini</button><a class="btn" href="/?f=ini&amp;tab=editor">Discard Changes</a></div></form></div></section>
    <?php endif; ?>

    <?php if ($activeTab === 'backups'): ?>
        <section class="card"><div class="pad"><h2 style="margin-top:0">php.ini Backups</h2><div class="notice">Restoring a backup also preserves the current configuration as a new backup. Restart PHP FastCGI after restoration.</div></div><?php if (!$backups): ?><div class="empty">No backups have been created yet.</div><?php else: ?><div class="tablewrap"><table><thead><tr><th>Backup</th><th>Size</th><th>Created</th><th>Action</th></tr></thead><tbody><?php foreach($backups as $backup): ?><tr><td class="name"><?= iniUiEscape(basename($backup)) ?></td><td><?= number_format((int)filesize($backup)) ?> bytes</td><td><?= iniUiEscape(date('d M Y, h:i:s A',(int)filemtime($backup))) ?></td><td><form method="post" onsubmit="return confirm('Restore this backup?');"><input type="hidden" name="csrf_token" value="<?= iniUiEscape($csrfToken) ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="backup" value="<?= iniUiEscape(basename($backup)) ?>"><button class="btn red" type="submit">Restore</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <?php endif; ?>
</main>
<script>
    const search=document.getElementById('settingSearch');if(search){search.addEventListener('input',function(){const q=this.value.toLowerCase().trim();document.querySelectorAll('#settingRows tr').forEach(row=>row.style.display=(row.dataset.search||'').includes(q)?'':'none');});}
    const editor=document.querySelector('.editor');if(editor){editor.addEventListener('keydown',function(event){if(event.key==='Tab'){event.preventDefault();const start=this.selectionStart,end=this.selectionEnd;this.value=this.value.substring(0,start)+'    '+this.value.substring(end);this.selectionStart=this.selectionEnd=start+4;}});}
</script>

<?php if ($restartStarted): ?>
    <script>
        (function () {
            const box = document.createElement('div');
            box.className = 'alert warning';
            box.style.cssText = 'position:fixed;right:20px;bottom:20px;z-index:9999;max-width:430px';
            box.textContent = 'Restarting Nginx and PHP. Waiting for services...';
            document.body.appendChild(box);
            let attempts = 0;
            async function check() {
                attempts++;
                try {
                    const response = await fetch('/?f=ini&restart_check=' + Date.now(), {cache: 'no-store'});
                    if (response.ok) {
                        box.className = 'alert success';
                        box.textContent = 'Services restarted successfully. Reloading...';
                        setTimeout(() => window.location.href = '/?f=ini', 800);
                        return;
                    }
                } catch (error) {}
                if (attempts >= 30) {
                    box.className = 'alert error';
                    box.textContent = 'Services did not respond. Check C:\\nginx\\run.bat and restart-services.vbs.';
                    return;
                }
                setTimeout(check, 1000);
            }
            setTimeout(check, 2500);
        })();
    </script>
<?php endif; ?>
</body>
</html>
