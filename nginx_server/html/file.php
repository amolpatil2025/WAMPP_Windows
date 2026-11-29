<?php
declare(strict_types=1);

if (!defined('CONTROL_PANEL_ROUTED')) {
    header('Location: /?' . http_build_query(array_merge($_GET, array('f' => 'file'))), true, 307);
    exit;
}

if (defined('NGLV_FILE_LOADED')) {
    return;
}
define('NGLV_FILE_LOADED', true);

$logDir = 'C:/nginx/logs';
$allowedLineCounts = [100, 500, 1000, 2000, 5000];
$message = '';
$messageType = 'success';

// Restrict this utility to the local computer.
$clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (!in_array($clientIp, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Access denied. This page is available only from localhost.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (!isset($_SESSION['site_manager_token'])) {
    $_SESSION['site_manager_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['site_manager_token'];

function nglvEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function nglvGetLogPath(string $logDir, string $fileName): ?string
{
    $fileName = basename($fileName);
    if ($fileName === '' || !preg_match('/^[a-zA-Z0-9._-]+\.log$/', $fileName)) {
        return null;
    }
    $path = rtrim($logDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;
    return is_file($path) ? $path : null;
}

function nglvFormatBytes(int $bytes): string
{
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 2) . ' KB';
    return number_format($bytes) . ' bytes';
}

function nglvReadLastLines(string $path, int $maxLines): array
{
    if (!is_readable($path) || filesize($path) === 0) return [];
    try {
        $file = new SplFileObject($path, 'r');
        $file->seek(PHP_INT_MAX);
        $last = $file->key();
        $file->seek(max(0, $last - $maxLines));
        $lines = [];
        while (!$file->eof()) {
            $line = rtrim((string)$file->current(), "\r\n");
            if ($line !== '') $lines[] = $line;
            $file->next();
        }
        return $lines;
    } catch (Throwable $ex) {
        return [];
    }
}

function nglvDetectFileType(string $name): string
{
    $name = strtolower($name);
    if (strpos($name, 'access') !== false) return 'access';
    if (strpos($name, 'error') !== false) return 'error';
    if (strpos($name, 'warn') !== false) return 'warning';
    return 'other';
}

function nglvStatusLevel(int $status): string
{
    if ($status >= 500) return 'error';
    if ($status >= 400) return 'warning';
    if ($status >= 300) return 'redirect';
    if ($status >= 200) return 'success';
    return 'unknown';
}

function nglvDetectLevel(string $line): string
{
    $text = strtolower($line);
    if (preg_match('/\[(emerg|alert|crit)\]|fatal error|php fatal/', $text)) return 'critical';
    if (preg_match('/\[error\]|php error|exception/', $text)) return 'error';
    if (preg_match('/\[warn\]|warning/', $text)) return 'warning';
    if (preg_match('/\[notice\]|notice/', $text)) return 'notice';
    if (preg_match('/\[info\]|info/', $text)) return 'info';
    return 'unknown';
}

function nglvParseAccess(string $line): array
{
    $r = ['type'=>'access','level'=>'unknown','datetime'=>'','ip'=>'','method'=>'','url'=>'','protocol'=>'','status'=>0,'bytes'=>0,'referer'=>'','agent'=>'','message'=>$line,'raw'=>$line];
    $p = '/^(\S+)\s+\S+\s+\S+\s+\[([^\]]+)\]\s+"(\S+)\s+([^\"]*?)\s+(HTTP\/[^\"]+)"\s+(\d{3})\s+(\d+|-)\s+"([^\"]*)"\s+"([^\"]*)"/';
    if (preg_match($p, $line, $m)) {
        $status = (int)$m[6];
        $r = ['type'=>'access','level'=>nglvStatusLevel($status),'datetime'=>$m[2],'ip'=>$m[1],'method'=>$m[3],'url'=>$m[4],'protocol'=>$m[5],'status'=>$status,'bytes'=>$m[7] === '-' ? 0 : (int)$m[7],'referer'=>$m[8],'agent'=>$m[9],'message'=>$m[3].' '.$m[4],'raw'=>$line];
    }
    return $r;
}

function nglvParseError(string $line): array
{
    $r = ['type'=>'error','level'=>nglvDetectLevel($line),'datetime'=>'','process'=>'','client'=>'','server'=>'','request'=>'','upstream'=>'','host'=>'','message'=>$line,'raw'=>$line];
    $p = '/^(\d{4}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2})\s+\[([^\]]+)\]\s+([^:]+):\s*(.*)$/';
    if (!preg_match($p, $line, $m)) return $r;
    $details = $m[4];
    $r['datetime'] = $m[1];
    $r['level'] = strtolower(trim($m[2]));
    $r['process'] = trim($m[3]);
    $r['message'] = trim(explode(', client:', $details)[0]);
    foreach (['client'=>'/client:\s*([^,]+)/','server'=>'/server:\s*([^,]+)/','request'=>'/request:\s*"([^"]+)"/','upstream'=>'/upstream:\s*"([^"]+)"/','host'=>'/host:\s*"([^"]+)"/'] as $key=>$pattern) {
        if (preg_match($pattern, $details, $v)) $r[$key] = trim($v[1]);
    }
    return $r;
}

function nglvParseLines(array $lines, string $name): array
{
    $records = [];
    $access = nglvDetectFileType($name) === 'access';
    foreach ($lines as $line) $records[] = $access ? nglvParseAccess($line) : nglvParseError($line);
    return array_reverse($records);
}

function nglvBadge(string $level): string
{
    $level = strtolower($level);
    if (in_array($level, ['critical','crit','emerg','alert'], true)) return 'critical';
    if ($level === 'error') return 'error';
    if (in_array($level, ['warning','warn'], true)) return 'warning';
    if ($level === 'success') return 'success';
    if ($level === 'redirect') return 'redirect';
    if ($level === 'info') return 'info';
    return 'unknown';
}

if (!is_dir($logDir)) exit('Log directory not found: ' . nglvEscape($logDir));

// Clear actions use POST, not query-string links.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        exit('This form expired. Reload the page and try again.');
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'clear_one') {
        $name = basename((string)($_POST['file'] ?? ''));
        $path = nglvGetLogPath($logDir, $name);
        if ($path === null) { $message = 'Invalid log file.'; $messageType = 'error'; }
        elseif (!is_writable($path) || file_put_contents($path, '', LOCK_EX) === false) { $message = 'Unable to clear log. Check Windows permissions.'; $messageType = 'error'; }
        else { clearstatcache(true, $path); $message = $name . ' cleared successfully.'; }
    }
    if ($action === 'clear_all') {
        $ok = 0; $failed = 0;
        foreach (glob($logDir . '/*.log') ?: [] as $path) {
            if (is_writable($path) && file_put_contents($path, '', LOCK_EX) !== false) { clearstatcache(true, $path); $ok++; } else $failed++;
        }
        $message = "$ok log file(s) cleared" . ($failed ? "; $failed failed." : '.');
        if ($failed) $messageType = 'warning';
    }
}

$mode = strtolower((string)($_GET['view'] ?? ''));
if ($mode === 'advance') $mode = 'advanced';
$name = basename((string)($_GET['file'] ?? ''));
// Compatibility with old URL: ?view=filename.log
if ($name === '' && $mode !== '' && !in_array($mode, ['raw','advanced'], true)) { $name = basename($mode); $mode = 'raw'; }
$maxLines = (int)($_GET['lines'] ?? 500);
if (!in_array($maxLines, $allowedLineCounts, true)) $maxLines = 500;

$files = glob($logDir . '/*.log') ?: [];
usort(
    $files,
    static function (string $firstFile, string $secondFile): int {
        $firstModified = filemtime($firstFile);
        $secondModified = filemtime($secondFile);

        if ($firstModified === $secondModified) {
            return strcasecmp(
                basename($firstFile),
                basename($secondFile)
            );
        }

        // Latest modified or newly added log appears first.
        return $secondModified <=> $firstModified;
    }
);
$totalSize = array_sum(array_map(fn($f) => (int)filesize($f), $files));
$path = $name !== '' ? nglvGetLogPath($logDir, $name) : null;
$lines = $path ? nglvReadLastLines($path, $maxLines) : [];
$type = $name !== '' ? nglvDetectFileType($name) : 'other';
$records = ($mode === 'advanced' && $path) ? nglvParseLines($lines, $name) : [];
$stats = ['total'=>count($records),'critical'=>0,'error'=>0,'warning'=>0,'success'=>0,'redirect'=>0,'other'=>0];
foreach ($records as $r) { $b = nglvBadge($r['level']); isset($stats[$b]) ? $stats[$b]++ : $stats['other']++; }
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Nginx Log Viewer</title>
    <style>
        :root{--blue:#2563eb;--red:#dc2626;--bg:#f1f5f9;--card:#fff;--text:#0f172a;--muted:#64748b;--border:#e2e8f0}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:14px Arial,sans-serif}.header{background:#0f172a;color:#fff;padding:20px 28px}.head,.container{max-width:1550px;margin:auto}.head{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.head h1{margin:0 0 4px}.head p{margin:0;color:#cbd5e1}.container{padding:22px 15px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin-bottom:18px}.stat,.card{background:var(--card);border:1px solid var(--border);border-radius:12px;box-shadow:0 3px 12px #0f172a0d}.stat{padding:17px;border-left:5px solid #94a3b8}.stat.critical{border-color:#7f1d1d}.stat.error{border-color:#dc2626}.stat.warning{border-color:#f59e0b}.stat.success{border-color:#16a34a}.label,.meta{color:var(--muted);font-size:13px}.number{font-size:23px;font-weight:700;margin-top:7px;overflow-wrap:anywhere}.card{overflow:hidden;margin-bottom:20px}.card-head{padding:16px 18px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.card-head h2{margin:0 0 4px}.toolbar,.actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.toolbar form,.actions form{margin:0}.btn{border:0;border-radius:7px;padding:9px 13px;font-weight:700;cursor:pointer;background:#e2e8f0;color:#1e293b}.btn.blue{background:var(--blue);color:#fff}.btn.red{background:var(--red);color:#fff}.btn.dark{background:#475569;color:#fff}.small{padding:7px 10px}.input,select{height:39px;border:1px solid #cbd5e1;border-radius:7px;padding:7px 11px;background:#fff}.input{min-width:280px}.alert{padding:13px 16px;margin-bottom:18px;border-radius:8px;font-weight:700}.alert.success{background:#dcfce7;color:#166534}.alert.error{background:#fee2e2;color:#991b1b}.alert.warning{background:#fef3c7;color:#92400e}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse}th,td{padding:12px 14px;text-align:left;border-bottom:1px solid var(--border);vertical-align:top}th{background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;white-space:nowrap}tbody tr:hover>td{background:#f8fafc}.filename,.url{font-family:Consolas,monospace;font-weight:700}.url{color:#1d4ed8;max-width:480px;overflow-wrap:anywhere}.pill{display:inline-block;border-radius:999px;padding:4px 9px;font-size:11px;font-weight:700;text-transform:uppercase}.pill.access,.pill.info{background:#dbeafe;color:#1e40af}.pill.error{background:#fee2e2;color:#991b1b}.pill.warning{background:#fef3c7;color:#92400e}.pill.critical{background:#7f1d1d;color:#fff}.pill.success{background:#dcfce7;color:#166534}.pill.redirect{background:#f3e8ff;color:#6b21a8}.pill.unknown,.pill.other{background:#e2e8f0;color:#334155}.content{padding:18px}.raw{margin:0;background:#111827;color:#d1fae5;padding:18px;max-height:650px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;font:13px/1.65 Consolas,monospace}.empty{text-align:center;color:var(--muted);padding:40px}.details{display:none}.details.open{display:table-row}.details td{background:#111827!important;color:#d1fae5;padding:17px;font:13px/1.55 Consolas,monospace;white-space:pre-wrap;overflow-wrap:anywhere}.message{min-width:300px;max-width:650px;overflow-wrap:anywhere}@media(max-width:700px){.input{min-width:100%;width:100%}.header{padding:17px}.container{padding:14px 8px}}
    </style>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="/control-panel/panel.css">
    <style>
        body.companion-page{--blue:#147d70;--bg:#e9eef2;--card:#e9eef2;--text:#24343b;--muted:#52646d;--border:#c8d1d8;background:#e9eef2;color:#24343b;font:14px/1.6 'Manrope',sans-serif;letter-spacing:0}
        .companion-page .companion-nav{display:flex;gap:8px;flex-wrap:wrap;padding:12px 16px;border-bottom:1px solid #c8d1d8}
        .companion-page .companion-nav a{padding:6px 12px;border-radius:6px;color:#24343b;text-decoration:none;font-weight:700}
        .companion-page .companion-nav a[aria-current="page"]{background:#147d70;color:#fff}
        .companion-page .header{background:#e9eef2;color:#24343b;padding:16px}
        .companion-page .head h1{font-size:24px;line-height:1.3;overflow-wrap:anywhere}
        .companion-page .head p{color:#52646d}
        .companion-page .card,.companion-page .stat{background:#e9eef2;border-radius:8px;box-shadow:6px 6px 14px #c8d1d8,-6px -6px 14px #fff}
        .companion-page .stat{min-width:0}
        .companion-page .btn{font-family:inherit;line-height:1.4;background:#e9eef2;color:#24343b;border-radius:6px;box-shadow:3px 3px 7px #c8d1d8,-3px -3px 7px #fff}
        .companion-page .btn.blue{background:#147d70;color:#fff}
        .companion-page .btn.red{background:#b42332;color:#fff}
        .companion-page .btn.dark{background:#52646d;color:#fff}
        .companion-page .input,.companion-page select,.companion-page .raw{background:#e9eef2;color:#24343b;border:1px solid #c8d1d8;box-shadow:inset 3px 3px 7px #c8d1d8,inset -3px -3px 7px #fff;border-radius:6px}
        .companion-page .input{min-width:0;width:280px;max-width:100%;font-family:inherit}
        .companion-page select{max-width:100%;font-family:inherit}
        .companion-page table{width:100%;font:inherit;color:#24343b}
        .companion-page th{background:#dce5e9;color:#24343b}
        .companion-page td,.companion-page .card-head{border-color:#c8d1d8}
        .companion-page tbody tr:hover{background:#f5f8fa}
        .companion-page .filename{color:#126b60}
        .companion-page .label,.companion-page .meta{color:#52646d}
        .companion-page .pill{border-radius:6px}
        .companion-page .details td{background:#dce5e9;color:#24343b}
        .companion-page :is(a,button,input,select):focus-visible{outline:2px solid #147d70;outline-offset:3px}
        @media(max-width:600px){.companion-page .head>div,.companion-page .toolbar{min-width:0;max-width:100%}.companion-page .grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    </style>
</head>
<body class="companion-page">
<nav class="companion-nav" aria-label="Control panel"><a href="/">Dashboard</a><a href="/?f=file" aria-current="page">Logs</a><a href="/?f=ini">PHP settings</a></nav>
<header class="header"><div class="head"><div><h1>Nginx Log Viewer</h1><p><?= nglvEscape($logDir) ?></p></div><div class="toolbar"><a class="btn" href="/">Dashboard</a><a class="btn blue" href="/?f=file">Log Files</a></div></div></header>
<main class="container">
    <?php if ($message !== ''): ?><div class="alert <?= nglvEscape($messageType) ?>"><?= nglvEscape($message) ?></div><?php endif; ?>
    <div class="grid"><div class="stat"><div class="label">Log files</div><div class="number"><?= count($files) ?></div></div><div class="stat"><div class="label">Combined size</div><div class="number"><?= nglvEscape(nglvFormatBytes($totalSize)) ?></div></div><div class="stat"><div class="label">Selected log</div><div class="number" style="font-size:16px"><?= $name ? nglvEscape($name) : 'None' ?></div></div><div class="stat"><div class="label">View</div><div class="number"><?= $mode ? nglvEscape(ucfirst($mode)) : 'List' ?></div></div></div>

    <?php if ($mode === '' || $mode === 'raw'): ?>
        <section class="card"><div class="card-head"><h2>Available Log Files</h2><div class="toolbar"><input id="fileSearch" class="input" placeholder="Search log files..."><form method="post" onsubmit="return confirm('Clear all log files?')"><input type="hidden" name="csrf_token" value="<?= nglvEscape($csrfToken) ?>"><input type="hidden" name="action" value="clear_all"><button class="btn red">Clear All</button></form></div></div>
            <?php if (!$files): ?><div class="empty">No log files found.</div><?php else: ?><div class="table-wrap"><table><thead><tr><th>File</th><th>Type</th><th>Size</th><th>Modified</th><th>Actions</th></tr></thead><tbody id="fileRows">
                    <?php foreach ($files as $f): $fn=basename($f); $ft=nglvDetectFileType($fn); ?>
                    <tr data-name="<?= nglvEscape(strtolower($fn)) ?>"><td class="filename"><?= nglvEscape($fn) ?></td><td><span class="pill <?= nglvEscape($ft) ?>"><?= nglvEscape($ft) ?></span></td><td><?= nglvEscape(nglvFormatBytes((int)filesize($f))) ?></td><td><?= nglvEscape(date('d M Y, h:i:s A',(int)filemtime($f))) ?></td><td><div class="actions">
                                <form method="get" action="/"><input type="hidden" name="f" value="file"><input type="hidden" name="view" value="advanced"><input type="hidden" name="file" value="<?= nglvEscape($fn) ?>"><input type="hidden" name="lines" value="<?= $maxLines ?>"><button class="btn blue small">Advanced</button></form>
                                <form method="get" action="/"><input type="hidden" name="f" value="file"><input type="hidden" name="view" value="raw"><input type="hidden" name="file" value="<?= nglvEscape($fn) ?>"><input type="hidden" name="lines" value="<?= $maxLines ?>"><button class="btn dark small">Raw</button></form>
                                <form method="post" onsubmit="return confirm('Clear this log?')"><input type="hidden" name="csrf_token" value="<?= nglvEscape($csrfToken) ?>"><input type="hidden" name="action" value="clear_one"><input type="hidden" name="file" value="<?= nglvEscape($fn) ?>"><button class="btn red small">Clear</button></form>
                            </div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <?php endif; ?>

    <?php if ($mode === 'raw'): ?>
        <section class="card"><div class="card-head"><div><h2><?= nglvEscape($name ?: 'Raw Viewer') ?></h2><div class="meta">Last <?= $maxLines ?> lines</div></div><div class="toolbar">
                    <form method="get" action="/"><input type="hidden" name="f" value="file"><input type="hidden" name="view" value="raw"><input type="hidden" name="file" value="<?= nglvEscape($name) ?>"><select name="lines" onchange="this.form.submit()"><?php foreach($allowedLineCounts as $n): ?><option value="<?= $n ?>" <?= $n===$maxLines?'selected':'' ?>>Last <?= $n ?></option><?php endforeach; ?></select></form>
                    <form method="get" action="/"><input type="hidden" name="f" value="file"><input type="hidden" name="view" value="advanced"><input type="hidden" name="file" value="<?= nglvEscape($name) ?>"><input type="hidden" name="lines" value="<?= $maxLines ?>"><button class="btn blue">Advanced View</button></form></div></div>
            <?php if (!$path): ?><div class="empty">Invalid or missing log file.</div><?php elseif (!$lines): ?><div class="empty">This log is empty.</div><?php else: ?><pre class="raw"><?= nglvEscape(implode(PHP_EOL,$lines)) ?></pre><?php endif; ?></section>
    <?php endif; ?>

    <?php if ($mode === 'advanced'): ?>
        <section class="card"><div class="card-head"><div><h2>Advanced Log Viewer</h2><div class="meta"><?= nglvEscape($name) ?> | <?= nglvEscape(ucfirst($type)) ?> log</div></div><div class="toolbar">
                    <form method="get" action="/"><input type="hidden" name="f" value="file"><input type="hidden" name="view" value="advanced"><input type="hidden" name="file" value="<?= nglvEscape($name) ?>"><select name="lines" onchange="this.form.submit()"><?php foreach($allowedLineCounts as $n): ?><option value="<?= $n ?>" <?= $n===$maxLines?'selected':'' ?>>Last <?= $n ?></option><?php endforeach; ?></select></form>
                    <form method="get" action="/"><input type="hidden" name="f" value="file"><input type="hidden" name="view" value="raw"><input type="hidden" name="file" value="<?= nglvEscape($name) ?>"><input type="hidden" name="lines" value="<?= $maxLines ?>"><button class="btn dark">Raw View</button></form><a class="btn" href="/?f=file">Back</a></div></div>
            <?php if (!$path): ?><div class="empty">Invalid or missing log file.</div><?php else: ?>
                <div class="content"><div class="grid"><div class="stat"><div class="label">Total</div><div class="number"><?= $stats['total'] ?></div></div><div class="stat critical"><div class="label">Critical</div><div class="number"><?= $stats['critical'] ?></div></div><div class="stat error"><div class="label">Errors</div><div class="number"><?= $stats['error'] ?></div></div><div class="stat warning"><div class="label">Warnings</div><div class="number"><?= $stats['warning'] ?></div></div><div class="stat success"><div class="label">Success</div><div class="number"><?= $stats['success'] ?></div></div></div>
                    <div class="toolbar"><input id="recordSearch" class="input" placeholder="Search URL, IP, status, message..."><select id="level"><option value="">All levels</option><option>critical</option><option>error</option><option>warning</option><option>success</option><option>redirect</option><option>info</option><option>unknown</option></select><?php if($type==='access'): ?><select id="method"><option value="">All methods</option><option>GET</option><option>POST</option><option>PUT</option><option>PATCH</option><option>DELETE</option></select><?php endif; ?><span id="count" class="meta"></span></div></div>
                <?php if (!$records): ?><div class="empty">This log is empty.</div><?php else: ?>Modified<div class="table-wrap"><table><thead><tr><th>#</th><th>Date/Time</th><th>Level</th><?php if($type==='access'): ?><th>IP</th><th>Method</th><th>URL</th><th>Status</th><th>Size</th><?php else: ?><th>Client</th><th>Server</th><th>Message</th><?php endif; ?><th>Details</th></tr></thead><tbody id="records">
                        <?php foreach($records as $i=>$r): $detail='d'.$i; $search=strtolower(implode(' ',array_map('strval',$r))); ?>
                            <tr class="record" data-search="<?= nglvEscape($search) ?>" data-level="<?= nglvEscape(nglvBadge($r['level'])) ?>" data-method="<?= nglvEscape(strtolower((string)($r['method']??''))) ?>" data-detail="<?= $detail ?>"><td><?= $i+1 ?></td><td><?= nglvEscape($r['datetime']?:'-') ?></td><td><span class="pill <?= nglvEscape(nglvBadge($r['level'])) ?>"><?= nglvEscape($r['level']) ?></span></td>
                                <?php if($type==='access'): ?><td><?= nglvEscape($r['ip']?:'-') ?></td><td><span class="pill info"><?= nglvEscape($r['method']?:'-') ?></span></td><td class="url"><?= nglvEscape($r['url']?:'-') ?></td><td><span class="pill <?= nglvEscape(nglvBadge($r['level'])) ?>"><?= (int)$r['status'] ?></span></td><td><?= nglvEscape(nglvFormatBytes((int)$r['bytes'])) ?></td><?php else: ?><td><?= nglvEscape($r['client']?:'-') ?></td><td><?= nglvEscape($r['server']?:'-') ?></td><td class="message"><?= nglvEscape($r['message']) ?></td><?php endif; ?>
                                <td><button class="btn dark small" type="button" onclick="toggle('<?= $detail ?>',this)">Expand</button></td></tr><tr id="<?= $detail ?>" class="details"><td colspan="<?= $type==='access'?9:7 ?>"><?= nglvEscape($r['raw']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><?php endif; ?></section>
    <?php endif; ?>
</main>
<script>
    const fs=document.getElementById('fileSearch');if(fs)fs.addEventListener('input',()=>document.querySelectorAll('#fileRows tr').forEach(r=>r.style.display=(r.dataset.name||'').includes(fs.value.toLowerCase())?'':'none'));
    function toggle(id,b){const r=document.getElementById(id);r.classList.toggle('open');b.textContent=r.classList.contains('open')?'Collapse':'Expand'}
    const rs=document.getElementById('recordSearch'),lv=document.getElementById('level'),mt=document.getElementById('method'),ct=document.getElementById('count');function filter(){let n=0;document.querySelectorAll('#records .record').forEach(r=>{const ok=(!rs||!rs.value||r.dataset.search.includes(rs.value.toLowerCase()))&&(!lv||!lv.value||r.dataset.level===lv.value.toLowerCase())&&(!mt||!mt.value||r.dataset.method===mt.value.toLowerCase());r.style.display=ok?'':'none';const d=document.getElementById(r.dataset.detail);if(!ok&&d)d.classList.remove('open');if(ok)n++});if(ct)ct.textContent=n+' record(s) displayed'}[rs,lv,mt].forEach(x=>{if(x)x.addEventListener(x===rs?'input':'change',filter)});filter();
</script>
</body>
</html>
