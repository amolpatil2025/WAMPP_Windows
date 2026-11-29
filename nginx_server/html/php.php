<?php

if (!defined('CONTROL_PANEL_ROUTED')) {
	header('Location: /?' . http_build_query(array_merge($_GET, array('f' => 'php'))), true, 307);
	exit;
}

phpinfo();