<?php
if (!isset($csrfToken, $allSites)) {
    http_response_code(404);
    exit;
}
function panelIcon($name)
{
    return '<i data-lucide="' . h($name) . '" aria-hidden="true"></i>';
}
$health = panelHealth();
$hostStatuses = array();
$attentionCount = 0;
foreach ($allSites as $domain => $site) {
    $hostStatuses[$domain] = localHostEntryStatus($hostsFile, $domain);
    if ($hostStatuses[$domain] !== 'local' || !empty($site['duplicate'])) {
        $attentionCount++;
    }
}
$showEditor = $editingSite || ($error !== '' && ($_POST['action'] ?? '') === 'save_site');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#e9eef2">
    <title>Localhost | Nginx Control Panel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;650;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/control-panel/panel.css">
    <script src="/control-panel-lucide.js" defer></script>
    <script src="/control-panel/panel.js" defer></script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" aria-label="Primary navigation">
        <a class="brand" href="/"><span class="brand-mark">N</span><span>localhost<span class="brand-caption">NGINX CONTROL PANEL</span></span></a>
        <div class="nav-label">WORKSPACE</div>
        <nav>
            <a class="nav-item active" href="/" aria-current="page"><?php echo panelIcon('layout-dashboard'); ?> Overview</a>
            <a class="nav-item" href="#sites"><?php echo panelIcon('globe'); ?> Virtual hosts <span class="nav-count"><?php echo count($allSites); ?></span></a>
            <a class="nav-item" href="/?f=file"><?php echo panelIcon('scroll-text'); ?> Server logs</a>
            <a class="nav-item" href="/?f=ini"><?php echo panelIcon('sliders-horizontal'); ?> PHP configuration</a>
        </nav>
        <div class="nav-label tools-label">UTILITIES</div>
        <nav>
            <a class="nav-item" href="/myadmin/" target="_blank" rel="noopener"><?php echo panelIcon('database'); ?> phpMyAdmin <?php echo panelIcon('arrow-up-right'); ?></a>
            <a class="nav-item" href="/?f=php" target="_blank" rel="noopener"><?php echo panelIcon('code-xml'); ?> PHP information <?php echo panelIcon('arrow-up-right'); ?></a>
        </nav>
        <div class="sidebar-bottom"><span class="local-badge"><?php echo panelIcon('shield-check'); ?> Local access only</span><span class="sidebar-path">C:/nginx</span></div>
    </aside>
    <div class="main-shell">
        <header class="topbar">
            <div class="breadcrumb">Windows <?php echo panelIcon('chevron-right'); ?> <strong>Overview</strong></div>
            <div class="topbar-right"><span class="environment"><span class="status-dot"></span> Nginx Windows</span><span class="avatar" title="Local administrator">N-W</span></div>
        </header>
        <main>
            <div class="page-heading"><div><div class="eyebrow">YOUR LOCAL ENVIRONMENT</div><h1>Server overview</h1><p class="page-subtitle"><?php echo h($_SERVER['SERVER_SOFTWARE'] ?? 'Nginx'); ?> <span>/</span> Windows <span>/</span> PHP <?php echo h($phpVersion); ?></p></div><div class="heading-actions"><button class="button icon-button" id="refresh-status" title="Refresh service status" aria-label="Refresh service status"><?php echo panelIcon('refresh-cw'); ?></button><button class="button primary" data-open-editor><?php echo panelIcon('plus'); ?> New site</button></div></div>
            <?php if (isset($noticeMessages[$notice])): ?><div class="notice success" role="status"><?php echo panelIcon('circle-check'); ?><?php echo h($noticeMessages[$notice]); ?></div><?php endif; ?>
            <?php if ($message !== ''): ?><div class="notice success" role="status"><?php echo panelIcon('circle-check'); ?><?php echo h($message); ?></div><?php endif; ?>
            <?php if (isset($hostStatusMessages[$hostStatus])): ?><div class="notice <?php echo in_array($hostStatus, array('added', 'present'), true) ? 'success' : 'warning'; ?>" role="status"><?php echo h($hostStatusMessages[$hostStatus]); ?></div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="notice error" role="alert"><?php echo panelIcon('circle-alert'); ?><?php echo h($error); ?></div><?php endif; ?>
            <section class="metrics" aria-label="Environment summary">
                <article class="metric"><div class="metric-top"><span>Virtual hosts</span><span class="metric-icon teal"><?php echo panelIcon('globe'); ?></span></div><div class="metric-value"><?php echo count($allSites); ?><span>sites</span></div><div class="metric-foot"><?php echo count($sites); ?> panel managed <span class="tiny-dot"></span> <?php echo count($allSites) - count($sites); ?> configured</div></article>
                <article class="metric"><div class="metric-top"><span>Nginx server</span><span class="metric-icon blue"><?php echo panelIcon('server'); ?></span></div><div class="metric-value service-value" data-health="nginx"><?php echo $health['nginx'] ? 'Listening' : 'Unavailable'; ?></div><div class="metric-foot"><span class="status-dot <?php echo $health['nginx'] ? '' : 'offline'; ?>" data-dot="nginx"></span> TCP 127.0.0.1:80</div></article>
                <article class="metric"><div class="metric-top"><span>PHP backends</span><span class="metric-icon violet"><?php echo panelIcon('braces'); ?></span></div><div class="metric-value"><span id="php-online"><?php echo (int) $health['php9123'] + (int) $health['php9124']; ?></span><span>/ 2 listening</span></div><div class="metric-foot">FastCGI <span class="tiny-dot"></span> Ports 9123 &amp; 9124</div></article>
                <article class="metric"><div class="metric-top"><span>Host mappings</span><span class="metric-icon amber"><?php echo panelIcon('route'); ?></span></div><div class="metric-value"><?php echo $attentionCount; ?><span>need attention</span></div><div class="metric-foot"><?php echo $attentionCount ? 'Hosts entries or duplicate names' : 'All host mappings are local'; ?></div></article>
            </section>
            <div class="content-grid">
                <section class="hosts-section" id="sites">
                    <div class="section-heading"><h2>Virtual hosts <span class="count-badge"><?php echo count($allSites); ?></span></h2><span class="section-meta" id="visible-count"><?php echo count($allSites); ?> hosts</span></div>
                    <div class="host-toolbar"><label class="search-box"><?php echo panelIcon('search'); ?><input type="search" id="host-search" placeholder="Search domain or folder" aria-label="Search virtual hosts"></label><div class="segmented" aria-label="Filter virtual hosts"><button class="selected" data-filter="all" aria-pressed="true">All</button><button data-filter="managed" aria-pressed="false">Managed</button><button data-filter="attention" aria-pressed="false">Attention</button><button data-filter="favorites" aria-pressed="false" title="Favorite hosts" aria-label="Favorite hosts"><?php echo panelIcon('star'); ?></button></div><button class="button icon-button" id="sort-hosts" title="Reverse domain sort" aria-label="Reverse domain sort"><?php echo panelIcon('arrow-down-a-z'); ?></button></div>
                    <div class="host-table"><div class="table-heading"><span>DOMAIN / DOCUMENT ROOT</span><span>RUNTIME</span><span>ACTIONS</span></div><div id="host-rows">
                    <?php foreach ($allSites as $domain => $site): ?>
                        <?php $needsAttention = $hostStatuses[$domain] !== 'local' || !empty($site['duplicate']); ?>
                        <article class="host-row" data-domain="<?php echo h($domain); ?>" data-search="<?php echo h(strtolower($domain . ' ' . $site['root'])); ?>" data-managed="<?php echo $site['managed'] ? '1' : '0'; ?>" data-attention="<?php echo $needsAttention ? '1' : '0'; ?>">
                            <div class="host-identity"><button class="favorite-button" data-favorite="<?php echo h($domain); ?>" title="Favorite <?php echo h($domain); ?>" aria-label="Favorite <?php echo h($domain); ?>" aria-pressed="false"><?php echo panelIcon('star'); ?></button><span class="host-symbol <?php echo $needsAttention ? 'has-warning' : ''; ?>"><?php echo panelIcon($needsAttention ? 'globe-lock' : 'globe'); ?></span><div class="host-text"><a class="host-name" href="http://<?php echo h($domain); ?>/" target="_blank" rel="noopener"><?php echo h($domain); ?></a><div class="host-root" title="<?php echo h($site['root']); ?>"><?php echo h($site['root']); ?></div><div class="host-labels"><span class="mapping <?php echo $needsAttention ? 'mapping-warning' : ''; ?>"><span class="status-dot"></span><?php echo !empty($site['duplicate']) ? 'Duplicate hostname' : ($hostStatuses[$domain] === 'local' ? 'Local mapping' : ($hostStatuses[$domain] === 'other' ? 'Mapping conflict' : 'Mapping missing')); ?></span><span class="source-label"><?php echo $site['managed'] ? 'Managed' : 'Config file'; ?></span></div></div></div>
                            <div class="host-runtime"><span class="runtime-pill"><?php echo !empty($site['php']) ? 'PHP : ' . h($site['port']) : 'Static'; ?></span><?php if (!empty($site['php'])): ?><span class="backend-state" data-backend="php<?php echo h($site['port']); ?>"><?php echo !empty($health['php' . $site['port']]) ? 'Listening' : 'Unavailable'; ?></span><?php endif; ?></div>
                            <div class="host-actions">
                                <?php if ($needsAttention): ?><button class="button icon-button copy-host" data-copy="127.0.0.1 <?php echo h($domain); ?>" title="Copy hosts entry" aria-label="Copy hosts entry for <?php echo h($domain); ?>"><?php echo panelIcon('copy'); ?></button><?php endif; ?>
                                <a class="button icon-button" href="http://<?php echo h($domain); ?>/" target="_blank" rel="noopener" title="Open <?php echo h($domain); ?>" aria-label="Open <?php echo h($domain); ?>"><?php echo panelIcon('arrow-up-right'); ?></a>
                                <?php if ($site['managed']): ?><a class="button icon-button" href="/?edit=<?php echo rawurlencode($domain); ?>" title="Edit <?php echo h($domain); ?>" aria-label="Edit <?php echo h($domain); ?>"><?php echo panelIcon('pencil'); ?></a><form method="post" action="/" class="delete-form" data-domain="<?php echo h($domain); ?>"><input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>"><input type="hidden" name="action" value="delete_site"><input type="hidden" name="domain" value="<?php echo h($domain); ?>"><button class="button icon-button danger-text" title="Remove <?php echo h($domain); ?>" aria-label="Remove <?php echo h($domain); ?>"><?php echo panelIcon('trash-2'); ?></button></form><?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    </div><div class="empty-state" id="empty-state" <?php echo $allSites ? 'hidden' : ''; ?>><?php echo panelIcon('search-x'); ?><h3>No matching hosts</h3><button class="button" id="reset-filters">Reset filters</button></div></div>
                    <div class="table-footer"><span><?php echo panelIcon('folder'); ?> <?php echo h(str_replace('\\', '/', $projectRoot)); ?></span><a href="/?f=file">View server logs <?php echo panelIcon('arrow-right'); ?></a></div>
                </section>
                <aside class="inspector" aria-label="Server details">
                    <section class="service-section"><div class="section-heading"><h2>Service center</h2><span class="status-dot"></span></div><div class="service-row"><span class="service-symbol"><?php echo panelIcon('server'); ?></span><div><strong>Nginx</strong><span>HTTP server &middot; port 80</span></div><span class="service-tag" data-health="nginx"><?php echo $health['nginx'] ? 'Listening' : 'Unavailable'; ?></span></div><div class="service-row"><span class="service-symbol"><?php echo panelIcon('braces'); ?></span><div><strong>PHP <?php echo h($phpVersion); ?></strong><span>FastCGI &middot; port 9123</span></div><span class="service-tag" data-health="php9123"><?php echo $health['php9123'] ? 'Listening' : 'Unavailable'; ?></span></div><div class="service-row"><span class="service-symbol"><?php echo panelIcon('braces'); ?></span><div><strong>PHP 8.0</strong><span>FastCGI &middot; port 9124</span></div><span class="service-tag" data-health="php9124"><?php echo $health['php9124'] ? 'Listening' : 'Unavailable'; ?></span></div><div class="service-commands"><form method="post" action="/"><input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>"><button class="button" name="action" value="test_nginx"><?php echo panelIcon('badge-check'); ?> Test config</button><button class="button" name="action" value="reload_nginx"><?php echo panelIcon('refresh-cw'); ?> Reload</button></form></div><span class="check-time" id="check-time">Checked <?php echo date('H:i:s'); ?></span></section>
                    <section class="runtime-section"><div class="section-heading"><h2>Runtime details</h2><?php echo panelIcon('cpu'); ?></div><dl class="runtime-details"><div><dt>PHP version</dt><dd><?php echo h($phpVersion); ?></dd></div><div><dt>Memory limit</dt><dd><?php echo h($memoryLimit); ?></dd></div><div><dt>Execution limit</dt><dd><?php echo h($maxExecution); ?> sec</dd></div><div><dt>Extensions</dt><dd><?php echo count(get_loaded_extensions()); ?> loaded</dd></div><div class="ini-path"><dt>Active configuration</dt><dd><?php echo h($loadedIni); ?></dd></div></dl><a class="text-link" href="/?f=ini">Manage PHP settings <?php echo panelIcon('arrow-right'); ?></a></section>
                    <section class="quick-section"><div class="section-heading"><h2>Quick access</h2></div><a class="quick-link" href="/?f=file"><span class="quick-symbol blue"><?php echo panelIcon('scroll-text'); ?></span><span>Server logs<small>Access &amp; error logs</small></span><?php echo panelIcon('chevron-right'); ?></a><a class="quick-link" href="/myadmin/" target="_blank" rel="noopener"><span class="quick-symbol teal"><?php echo panelIcon('database'); ?></span><span>Database manager<small>phpMyAdmin</small></span><?php echo panelIcon('arrow-up-right'); ?></a><a class="quick-link" href="/?f=php" target="_blank" rel="noopener"><span class="quick-symbol violet"><?php echo panelIcon('file-code-2'); ?></span><span>PHP information<small>Loaded runtime</small></span><?php echo panelIcon('arrow-up-right'); ?></a></section>
                </aside>
            </div>
            <footer class="page-footer"><span><?php echo panelIcon('lock-keyhole'); ?> Localhost control panel</span><span>127.0.0.1 <span class="tiny-dot"></span> Local development</span></footer>
        </main>
    </div>
</div>
<dialog id="site-editor" <?php echo $showEditor ? 'data-open="true"' : ''; ?> aria-labelledby="editor-title">
    <div class="dialog-heading"><div><div class="eyebrow">VIRTUAL HOST</div><h2 id="editor-title"><?php echo $editingSite ? 'Edit site' : 'Create a new site'; ?></h2></div><button class="button icon-button" data-close-editor aria-label="Close site editor" title="Close"><?php echo panelIcon('x'); ?></button></div>
    <?php if ($error !== '' && ($_POST['action'] ?? '') === 'save_site'): ?><div class="notice error" role="alert"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" action="/" id="site-form"><input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>"><input type="hidden" name="action" value="save_site"><input type="hidden" name="original_domain" value="<?php echo h($editingSite ? $editingDomain : ''); ?>">
        <div class="field"><label for="domain">Domain name</label><input id="domain" name="domain" type="text" required maxlength="253" placeholder="myproject.local" value="<?php echo h($formDomain); ?>" autocomplete="off" spellcheck="false"></div>
        <div class="field"><label for="folder-search">Find a folder</label><input id="folder-search" type="search" placeholder="Filter document roots" autocomplete="off"></div>
        <div class="field"><label for="document_root">Document root</label><select id="document_root" name="document_root" required><?php foreach ($directoryOptions as $relativePath => $label): ?><option value="<?php echo h($relativePath); ?>" <?php echo $formRoot === $relativePath ? 'selected' : ''; ?>><?php echo h($label); ?></option><?php endforeach; ?></select></div>
        <label class="toggle-line"><span><?php echo panelIcon('braces'); ?> PHP FastCGI</span><input type="checkbox" name="uses_php" value="1" <?php echo $formUsesPhp ? 'checked' : ''; ?>></label>
        <div class="field" id="php-port-field"><label for="php_port">PHP backend</label><select id="php_port" name="php_port"><option value="9123" <?php echo $formPhpPort === '9123' ? 'selected' : ''; ?>>PHP <?php echo h($phpVersion); ?> / port 9123</option><option value="9124" <?php echo $formPhpPort === '9124' ? 'selected' : ''; ?>>PHP 8.0 / port 9124</option></select></div>
        <div class="mapping-preview"><span>Windows hosts entry</span><code id="mapping-preview">127.0.0.1 <?php echo h($formDomain ?: 'myproject.local'); ?></code><span>Administrator access may be required.</span></div>
        <div class="dialog-actions"><button class="button" type="button" data-close-editor>Cancel</button><button class="button primary" type="submit"><?php echo panelIcon('check'); ?><?php echo $editingSite ? 'Save changes' : 'Create site'; ?></button></div>
    </form>
</dialog>
<dialog id="delete-dialog" aria-labelledby="delete-title"><div class="dialog-heading"><h2 id="delete-title">Remove virtual host?</h2><button class="button icon-button" data-close-delete aria-label="Cancel removal" title="Close"><?php echo panelIcon('x'); ?></button></div><p id="delete-domain"></p><p class="delete-note">The Nginx configuration will be removed. Project files and Windows hosts entries will not be deleted.</p><div class="dialog-actions"><button class="button" data-close-delete>Cancel</button><button class="button danger" id="confirm-delete"><?php echo panelIcon('trash-2'); ?> Remove host</button></div></dialog>
<div class="toast" id="toast" role="status" hidden></div>
<noscript><style>#site-editor{display:block;position:static;margin:24px auto} [data-open-editor],#refresh-status,.host-toolbar,.favorite-button{display:none}</style></noscript>
</body>
</html>