<?php
/**
 * Router for PHP's built-in web server: a request that runs the plugin like osTicket does.
 *
 * ROOT_PATH comes from the environment, "response" selects what the script sends.
 */

declare(strict_types=1);

define('ROOT_PATH', (string) getenv('TEST_ROOT_PATH'));
require dirname(__DIR__) . '/bootstrap.php';

$_SERVER['SCRIPT_NAME'] = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);

(new PriorityIconsPlugin(1))->bootstrap();

switch ($_GET['response'] ?? 'page') {
    case 'attachment':
        header('Content-Disposition: attachment; filename="page.html"');
        break;

    case 'json':
        header('Content-Type: application/json');
        break;

    case 'large':
        // More than the memory limit of the server process
        $file = tmpfile();
        ftruncate($file, 64 * 1024 * 1024);
        header('Content-Type: application/zip');
        fpassthru($file);
        exit;
}

echo '<html><head></head><body><div id="pjax-container"></div></body></html>';
