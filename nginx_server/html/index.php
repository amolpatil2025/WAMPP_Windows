<?php
$projectRoot = realpath(__DIR__);
$sitesDirectory = 'C:/nginx/conf/sites';
$sitesDataFile = $sitesDirectory . '/sites.json';
$hostsFile = 'C:/Windows/System32/drivers/etc/hosts';
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

if (!in_array($remoteAddress, array('127.0.0.1', '::1', '::ffff:127.0.0.1'), true)) {
    http_response_code(403);
    exit('The local site manager is available only from this computer.');
}

session_start();
if (!isset($_SESSION['site_manager_token'])) {
    $_SESSION['site_manager_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['site_manager_token'];

$panelRoutes = array('file' => 'file.php', 'ini' => 'ini.php', 'php' => 'php.php');
if (isset($_GET['f'])) {
    $route = $_GET['f'];
    if (!is_string($route) || !isset($panelRoutes[$route])) {
        http_response_code(404);
        exit('Control panel page not found.');
    }
    define('CONTROL_PANEL_ROUTED', true);
    require __DIR__ . '/' . $panelRoutes[$route];
    exit;
}

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function readManagedSites($dataFile)
{
    if (!is_file($dataFile)) {
        return array();
    }

    $sites = json_decode(file_get_contents($dataFile), true);
    return is_array($sites) ? $sites : array();
}

function localHostEntryStatus($hostsFile, $domain)
{
    $normalizedDomain = strtolower(rtrim($domain, '.'));
    if ($normalizedDomain === 'localhost' || substr($normalizedDomain, -10) === '.localhost') {
        return 'local';
    }

    $contents = @file_get_contents($hostsFile);
    if ($contents === false) {
        return 'unavailable';
    }

    $hasOtherMapping = false;
    foreach (preg_split('/\R/', $contents) as $line) {
        $line = preg_replace('/#.*$/', '', $line);
        if (!preg_match('/^\s*(\S+)\s+(.+?)\s*$/', $line, $matches)) {
            continue;
        }
        $names = preg_split('/\s+/', trim($matches[2]));
        if (!in_array(strtolower($domain), array_map('strtolower', $names), true)) {
            continue;
        }
        if (in_array(strtolower($matches[1]), array('127.0.0.1', '::1'), true)) {
            return 'local';
        }
        $hasOtherMapping = true;
    }

    return $hasOtherMapping ? 'other' : 'missing';
}

function addLocalHostEntry($hostsFile, $domain)
{
    $status = localHostEntryStatus($hostsFile, $domain);
    if ($status === 'local') {
        return 'present';
    }
    if ($status !== 'missing') {
        return $status === 'other' ? 'conflict' : 'needed';
    }

    $contents = @file_get_contents($hostsFile);
    if ($contents === false) {
        return 'needed';
    }
    $lineEnding = strpos($contents, "\r\n") !== false ? "\r\n" : PHP_EOL;
    $prefix = $contents !== '' && substr($contents, -1) !== "\n" && substr($contents, -1) !== "\r" ? $lineEnding : '';
    $entry = $prefix . '127.0.0.1 ' . $domain . $lineEnding;
    $written = @file_put_contents($hostsFile, $entry, FILE_APPEND | LOCK_EX);

    return $written === strlen($entry) && localHostEntryStatus($hostsFile, $domain) === 'local'
        ? 'added'
        : 'needed';
}

function displaySiteRoot($root, $projectRoot)
{
    $root = str_replace('\\', '/', trim((string) $root));
    $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
    if ($root === '') {
        return 'Root not set';
    }
    if (strtolower($root) === strtolower($projectRoot)) {
        return 'Project root';
    }
    if (stripos($root, $projectRoot . '/') === 0) {
        return substr($root, strlen($projectRoot) + 1);
    }
    return $root;
}

function readConfiguredSites($configFiles, $projectRoot, $managedSites)
{
    $configuredSites = array();
    foreach ($configFiles as $configFile) {
        if (!is_file($configFile)) {
            continue;
        }
        $lines = preg_split('/\R/', file_get_contents($configFile));
        $depth = 0;
        $serverBlock = null;
        $serverBaseDepth = null;

        foreach ($lines as $line) {
            $activeLine = preg_replace('/#.*$/', '', $line);
            if ($serverBlock === null && in_array($depth, array(0, 1), true) && preg_match('/^\s*server\s*\{\s*$/', $activeLine)) {
                $serverBlock = '';
                $serverBaseDepth = $depth;
            }
            if ($serverBlock !== null) {
                $serverBlock .= $line . "\n";
            }

            $depth += substr_count($activeLine, '{') - substr_count($activeLine, '}');
            if ($serverBlock !== null && $depth === $serverBaseDepth) {
                $activeBlock = preg_replace('/^\s*#.*$/m', '', $serverBlock);
                preg_match('/^\s*server_name\s+([^;]+);/mi', $activeBlock, $nameMatch);
                preg_match_all('/^\s*set\s+\$([a-zA-Z0-9_]+)\s+([^;]+);/mi', $activeBlock, $variableMatches, PREG_SET_ORDER);
                preg_match('/^\s*fastcgi_pass\s+127\.0\.0\.1:(\d+)\s*;/mi', $activeBlock, $portMatch);
                $variables = array();
                foreach ($variableMatches as $variableMatch) {
                    $variables[$variableMatch[1]] = trim($variableMatch[2], " \t\n\r\0\x0B\"'");
                }
                $root = '';
                $blockDepth = 0;
                foreach (preg_split('/\R/', $activeBlock) as $blockLine) {
                    $activeBlockLine = preg_replace('/#.*$/', '', $blockLine);
                    if ($blockDepth === 1 && preg_match('/^\s*root\s+([^;]+);/i', $activeBlockLine, $rootMatch)) {
                        $root = trim($rootMatch[1], " \t\n\r\0\x0B\"'");
                    }
                    $blockDepth += substr_count($activeBlockLine, '{') - substr_count($activeBlockLine, '}');
                }

                if (isset($nameMatch[1])) {
                    $names = preg_split('/\s+/', trim($nameMatch[1]));
                    foreach ($variables as $variableName => $variableValue) {
                        $root = str_replace('$' . $variableName, $variableValue, $root);
                    }
                    foreach ($names as $domain) {
                        foreach ($variables as $variableName => $variableValue) {
                            $domain = str_replace('$' . $variableName, $variableValue, $domain);
                        }
                        if ($domain === '' || $domain[0] === '$' || $domain === '_') {
                            continue;
                        }
                        $domain = strtolower($domain);
                        $isDuplicate = isset($configuredSites[$domain]);
                        $configuredSites[$domain] = array(
                            'root' => displaySiteRoot($root, $projectRoot),
                            'php' => isset($portMatch[1]),
                            'port' => $portMatch[1] ?? '',
                            'managed' => false,
                            'duplicate' => $isDuplicate,
                        );
                    }
                }
                $serverBlock = null;
                $serverBaseDepth = null;
            }
        }
    }

    foreach ($managedSites as $domain => $site) {
        $configuredSites[strtolower($domain)] = array(
            'root' => ($site['root'] ?? '') === '' ? 'Project root' : $site['root'],
            'php' => !empty($site['php']),
            'port' => $site['port'] ?? '',
            'managed' => true,
            'duplicate' => !empty($configuredSites[strtolower($domain)]['duplicate']),
        );
    }

    ksort($configuredSites, SORT_NATURAL | SORT_FLAG_CASE);
    return $configuredSites;
}

function restoreFile($path, $contents)
{
    if ($contents === false) {
        if (is_file($path)) {
            unlink($path);
        }
        return;
    }

    file_put_contents($path, $contents, LOCK_EX);
}

function runNginxCommand($arguments, &$output)
{
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (!function_exists('exec') || in_array('exec', $disabled, true)) {
        $output = array('PHP exec() is disabled; Nginx could not be checked or reloaded.');
        return false;
    }

    $command = '"C:/nginx/nginx.exe" -p "C:/nginx/" -c "conf/nginx.conf" ' . $arguments . ' 2>&1';
    exec($command, $output, $status);
    return $status === 0;
}

function makeSiteConfig($domain, $documentRoot, $usesPhp, $phpPort)
{
    $documentRoot = str_replace('\\', '/', $documentRoot);
    $config = "server {\n";
    $config .= "    listen 80;\n";
    $config .= '    server_name ' . $domain . ";\n";
    $config .= "    index index.php index.html index.htm;\n";
    $config .= '    root "' . $documentRoot . "\";\n";
    $config .= '    error_log C:/nginx/logs/' . $domain . ".error.log;\n";
    $config .= '    access_log C:/nginx/logs/' . $domain . ".access.log;\n\n";
    $config .= "    location / {\n";
    $config .= $usesPhp
        ? "        try_files \$uri \$uri/ /index.php\$is_args\$args;\n"
        : "        try_files \$uri \$uri/ =404;\n";
    $config .= "    }\n";

    if ($usesPhp) {
        $config .= "\n    location ~ \\.php$ {\n";
        $config .= "        try_files \$uri =404;\n";
        $config .= "        include fastcgi_params;\n";
        $config .= "        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;\n";
        $config .= "        fastcgi_param SCRIPT_NAME \$fastcgi_script_name;\n";
        $config .= "        fastcgi_index index.php;\n";
        $config .= '        fastcgi_pass 127.0.0.1:' . $phpPort . ";\n";
        $config .= "    }\n";
    }

    return $config . "}\n";
}

function siteConfigPath($sitesDirectory, $domain)
{
    return $sitesDirectory . '/' . $domain . '.conf';
}

function panelHealth()
{
    $results = array();
    foreach (array('nginx' => 80, 'php9123' => 9123, 'php9124' => 9124) as $key => $port) {
        $socket = @fsockopen('127.0.0.1', $port, $errorNumber, $errorMessage, 0.15);
        $results[$key] = $socket !== false;
        if ($socket !== false) {
            fclose($socket);
        }
    }
    return $results;
}

if (isset($_GET['health'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(panelHealth());
    exit;
}

$sites = readManagedSites($sitesDataFile);
$siteConfigFiles = array_merge(array('C:/nginx/conf/nginx.conf'), glob($sitesDirectory . '/*.conf') ?: array());
$allSites = readConfiguredSites($siteConfigFiles, $projectRoot, $sites);
$message = '';
$error = '';
$notice = $_GET['notice'] ?? '';
$skipDirectoryNames = array('.git', '.svn', 'cache', 'logs', 'node_modules', 'storage', 'temp', 'tmp', 'vendor');
$directoryOptions = array();
$directoryQueue = array(array($projectRoot, '', 0));

while ($directoryQueue) {
    $current = array_shift($directoryQueue);
    $currentPath = $current[0];
    $relativePath = $current[1];
    $depth = $current[2];
    $hasIndex = false;

    foreach (array('index.php', 'index.html', 'index.htm') as $indexFile) {
        if (is_file($currentPath . DIRECTORY_SEPARATOR . $indexFile)) {
            $hasIndex = true;
            break;
        }
    }
    if ($hasIndex) {
        $directoryOptions[$relativePath] = $relativePath === '' ? 'Project root' : $relativePath;
    }

    if ($depth >= 3) {
        continue;
    }
    $entries = @scandir($currentPath);
    if ($entries === false) {
        continue;
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || strpos($entry, '.') === 0 || in_array(strtolower($entry), $skipDirectoryNames, true)) {
            continue;
        }
        $childPath = $currentPath . DIRECTORY_SEPARATOR . $entry;
        if (!is_dir($childPath) || is_link($childPath)) {
            continue;
        }
        $childRelativePath = $relativePath === '' ? $entry : $relativePath . '/' . $entry;
        $directoryQueue[] = array($childPath, $childRelativePath, $depth + 1);
    }
}

foreach ($sites as $site) {
    $relativePath = $site['root'] ?? null;
    if (is_string($relativePath) && !array_key_exists($relativePath, $directoryOptions)) {
        $candidate = realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($candidate !== false && strpos(strtolower($candidate), strtolower($projectRoot . DIRECTORY_SEPARATOR)) === 0) {
            $directoryOptions[$relativePath] = $relativePath === '' ? 'Project root' : $relativePath;
        }
    }
}
asort($directoryOptions, SORT_NATURAL | SORT_FLAG_CASE);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals($csrfToken, $_POST['csrf_token'])) {
        $error = 'This form expired. Reload the page and try again.';
    } elseif (in_array($_POST['action'] ?? '', array('test_nginx', 'reload_nginx'), true)) {
        $commandOutput = array();
        if (!runNginxCommand('-t', $commandOutput)) {
            $error = 'Configuration check failed: ' . implode(' ', $commandOutput);
        } elseif ($_POST['action'] === 'reload_nginx') {
            $reloadOutput = array();
            if (runNginxCommand('-s reload', $reloadOutput)) {
                $message = 'Nginx configuration checked and reloaded successfully.';
            } else {
                $error = 'Nginx reload failed: ' . implode(' ', $reloadOutput);
            }
        } else {
            $message = 'Nginx configuration syntax is valid.';
        }
    } elseif (!is_dir($sitesDirectory) && !mkdir($sitesDirectory, 0775, true)) {
        $error = 'Could not create the Nginx managed-sites directory.';
    } elseif (($_POST['action'] ?? '') === 'save_site') {
        $originalDomain = strtolower(trim((string) ($_POST['original_domain'] ?? '')));
        $domain = strtolower(trim((string) ($_POST['domain'] ?? '')));
        $relativeRoot = str_replace('\\', '/', trim((string) ($_POST['document_root'] ?? '')));
        $usesPhp = ($_POST['uses_php'] ?? '') === '1';
        $phpPort = (string) ($_POST['php_port'] ?? '9123');
        $isEditing = $originalDomain !== '';

        if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $domain)) {
            $error = 'Enter a domain such as mysite.local.';
        } elseif (!empty($allSites[$domain]['duplicate'])) {
            $error = 'This hostname appears in multiple Nginx server blocks. Resolve that duplicate before saving it here.';
        } elseif (isset($allSites[$domain]) && !isset($sites[$domain])) {
            $error = 'That hostname already exists in nginx.conf. Choose another domain or update its existing server block.';
        } elseif ($isEditing && !isset($sites[$originalDomain])) {
            $error = 'The site selected for editing no longer exists.';
        } elseif (isset($sites[$domain]) && $domain !== $originalDomain) {
            $error = 'That domain is already managed here.';
        } elseif (!array_key_exists($relativeRoot, $directoryOptions)) {
            $error = 'Choose a discovered folder under the Project directory.';
        } elseif (!in_array($phpPort, array('9123', '9124'), true)) {
            $error = 'Choose one of the configured PHP FastCGI backends.';
        } else {
            $documentRoot = realpath($projectRoot . ($relativeRoot === '' ? '' : DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeRoot)));
            $projectPrefix = rtrim(strtolower($projectRoot), '\\/') . DIRECTORY_SEPARATOR;
            if ($documentRoot === false || ($relativeRoot !== '' && strpos(strtolower($documentRoot), $projectPrefix) !== 0)) {
                $error = 'The selected folder is no longer available under Project.';
            } else {
                $newConfigPath = siteConfigPath($sitesDirectory, $domain);
                $oldConfigPath = $isEditing ? siteConfigPath($sitesDirectory, $originalDomain) : '';
                $previousNewConfig = is_file($newConfigPath) ? file_get_contents($newConfigPath) : false;
                $previousOldConfig = $isEditing && $oldConfigPath !== $newConfigPath && is_file($oldConfigPath)
                    ? file_get_contents($oldConfigPath)
                    : false;
                $previousData = is_file($sitesDataFile) ? file_get_contents($sitesDataFile) : false;
                $config = makeSiteConfig($domain, $documentRoot, $usesPhp, $phpPort);

                if (file_put_contents($newConfigPath, $config, LOCK_EX) === false) {
                    $error = 'Could not write the site configuration. Check C:/nginx/conf/sites permissions.';
                } else {
                    if ($isEditing && $oldConfigPath !== $newConfigPath && is_file($oldConfigPath)) {
                        unlink($oldConfigPath);
                    }
                    $nginxOutput = array();
                    if (!runNginxCommand('-t', $nginxOutput)) {
                        restoreFile($newConfigPath, $previousNewConfig);
                        if ($oldConfigPath !== '' && $oldConfigPath !== $newConfigPath) {
                            restoreFile($oldConfigPath, $previousOldConfig);
                        }
                        $error = 'Nginx rejected the site configuration: ' . implode(' ', $nginxOutput);
                    } else {
                        $updatedSites = $sites;
                        if ($isEditing && $originalDomain !== $domain) {
                            unset($updatedSites[$originalDomain]);
                        }
                        $updatedSites[$domain] = array(
                            'root' => $relativeRoot,
                            'php' => $usesPhp,
                            'port' => $phpPort,
                        );
                        $json = json_encode($updatedSites, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                        if ($json === false || file_put_contents($sitesDataFile, $json . PHP_EOL, LOCK_EX) === false) {
                            restoreFile($newConfigPath, $previousNewConfig);
                            if ($oldConfigPath !== '' && $oldConfigPath !== $newConfigPath) {
                                restoreFile($oldConfigPath, $previousOldConfig);
                            }
                            restoreFile($sitesDataFile, $previousData);
                            $error = 'Could not save the site list; the Nginx config change was rolled back.';
                        } else {
                            $reloadOutput = array();
                            if (!runNginxCommand('-s reload', $reloadOutput)) {
                                restoreFile($newConfigPath, $previousNewConfig);
                                if ($oldConfigPath !== '' && $oldConfigPath !== $newConfigPath) {
                                    restoreFile($oldConfigPath, $previousOldConfig);
                                }
                                restoreFile($sitesDataFile, $previousData);
                                $error = 'Nginx could not reload; the site change was rolled back: ' . implode(' ', $reloadOutput);
                            } else {
                                $hostStatus = addLocalHostEntry($hostsFile, $domain);
                                header('Location: /?notice=' . ($isEditing ? 'updated' : 'created') . '&host_status=' . rawurlencode($hostStatus));
                                exit;
                            }
                        }
                    }
                }
            }
        }
    } elseif (($_POST['action'] ?? '') === 'delete_site') {
        $domain = strtolower(trim((string) ($_POST['domain'] ?? '')));
        if (!isset($sites[$domain])) {
            $error = 'The selected site no longer exists.';
        } else {
            $configPath = siteConfigPath($sitesDirectory, $domain);
            $previousConfig = is_file($configPath) ? file_get_contents($configPath) : false;
            $previousData = is_file($sitesDataFile) ? file_get_contents($sitesDataFile) : false;
            $updatedSites = $sites;
            unset($updatedSites[$domain]);
            if (is_file($configPath)) {
                unlink($configPath);
            }
            $nginxOutput = array();
            $json = json_encode($updatedSites, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (!runNginxCommand('-t', $nginxOutput)) {
                restoreFile($configPath, $previousConfig);
                $error = 'Nginx rejected the updated configuration: ' . implode(' ', $nginxOutput);
            } elseif ($json === false || file_put_contents($sitesDataFile, $json . PHP_EOL, LOCK_EX) === false) {
                restoreFile($configPath, $previousConfig);
                restoreFile($sitesDataFile, $previousData);
                $error = 'Could not update the site list; the delete was rolled back.';
            } else {
                $reloadOutput = array();
                if (!runNginxCommand('-s reload', $reloadOutput)) {
                    restoreFile($configPath, $previousConfig);
                    restoreFile($sitesDataFile, $previousData);
                    $error = 'Nginx could not reload; the delete was rolled back: ' . implode(' ', $reloadOutput);
                } else {
                    header('Location: /?notice=deleted');
                    exit;
                }
            }
        }
    }
}

$sites = readManagedSites($sitesDataFile);
$editingDomain = strtolower((string) ($_GET['edit'] ?? ''));
$editingSite = isset($sites[$editingDomain]) ? $sites[$editingDomain] : null;
$formDomain = $editingSite ? $editingDomain : '';
$formRoot = $editingSite['root'] ?? '';
$formUsesPhp = $editingSite ? !empty($editingSite['php']) : true;
$formPhpPort = $editingSite['port'] ?? '9123';
if ($error !== '' && ($_POST['action'] ?? '') === 'save_site') {
    $formDomain = (string) ($_POST['domain'] ?? '');
    $formRoot = (string) ($_POST['document_root'] ?? '');
    $formUsesPhp = ($_POST['uses_php'] ?? '') === '1';
    $formPhpPort = (string) ($_POST['php_port'] ?? '9123');
    $editingDomain = (string) ($_POST['original_domain'] ?? '');
    $editingSite = $sites[$editingDomain] ?? null;
}
$phpVersion = PHP_VERSION;
$loadedIni = php_ini_loaded_file();
$memoryLimit = ini_get('memory_limit');
$maxExecution = ini_get('max_execution_time');
$noticeMessages = array(
    'created' => 'Site created and Nginx reloaded.',
    'updated' => 'Site updated and Nginx reloaded.',
    'deleted' => 'Site removed and Nginx reloaded.',
);
$hostStatus = $_GET['host_status'] ?? '';
$hostStatusMessages = array(
    'added' => 'The Windows hosts file was updated for this domain.',
    'present' => 'The Windows hosts file already maps this domain to this computer.',
    'needed' => 'Could not update the Windows hosts file. Add the entry shown in the host list as administrator.',
    'conflict' => 'This domain already maps to another address. Correct its hosts-file entry manually.',
);
require __DIR__ . '/control-panel/dashboard.php';
exit;
