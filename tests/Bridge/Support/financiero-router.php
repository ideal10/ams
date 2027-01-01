<?php

use AMS\Embed;

/**
 * Serves `/api/<name>` from `api/<name>.php`, and signing in and out through
 * the front controller, as Financiero's web server does (`docker/Caddyfile`,
 * `.htaccess`), which PHP's own server does not know. `/bridge-test/*` is only
 * of the suite: what the open session holds, as a page of Financiero reads it.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#^/api/([a-z0-9-]+)$#', $path, $match) === 1 && is_file("{$_SERVER['DOCUMENT_ROOT']}/api/{$match[1]}.php")) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = "/api/{$match[1]}.php";

    require "{$_SERVER['DOCUMENT_ROOT']}/api/{$match[1]}.php";

    return true;
}

// Capitals do not matter: the sign-in form posts to Auth/Login/loginUser.
if (preg_match('#^/(identity|auth)/#i', $path) === 1) {
    $_GET['url'] = ltrim($path, '/');
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';

    require "{$_SERVER['DOCUMENT_ROOT']}/index.php";

    return true;
}

if (str_starts_with($path, '/bridge-test/')) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/principal.php';

    require "{$_SERVER['DOCUMENT_ROOT']}/comun.inc";

    header('Content-Type: application/json');
    echo json_encode($path === '/bridge-test/embed' ? ['url' => Embed::get('/office')] : $_SESSION, JSON_THROW_ON_ERROR);

    return true;
}

header('Location: /', response_code: 302);
