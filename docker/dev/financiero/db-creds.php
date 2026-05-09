<?php
/**
 * "zxy.inc.php" replacement file for Financiero Docker integration.
 * Retrieves database credentials from the environment.
 */
function funcion_empalme() {
    return [
        base64_encode($_ENV['DB_DATABASE']),
        base64_encode($_ENV['DB_HOST']),
        base64_encode($_ENV['DB_USERNAME']),
        base64_encode($_ENV['DB_PASSWORD'])
    ];
}
