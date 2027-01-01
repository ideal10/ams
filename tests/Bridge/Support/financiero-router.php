<?php

/**
 * Serves `/api/<name>` from `api/<name>.php`, as Financiero's web server does
 * (`docker/Caddyfile`, `.htaccess`), which PHP's own server does not know.
 */
if (preg_match('#^/api/([a-z0-9-]+)$#', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), $match) === 1 && is_file("{$_SERVER['DOCUMENT_ROOT']}/api/{$match[1]}.php")) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = "/api/{$match[1]}.php";

    require "{$_SERVER['DOCUMENT_ROOT']}/api/{$match[1]}.php";

    return true;
}

header('Location: /', response_code: 302);
