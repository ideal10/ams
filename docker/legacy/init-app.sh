#!/bin/bash
set -e

cat <<EOF > /var/www/html/zxy.inc.php
<?php function funcion_empalme(){return [
base64_encode("${MYSQL_DATABASE:-}"),
base64_encode("${MYSQL_HOST:-}"),
base64_encode("${MYSQL_USER:-}"),
base64_encode("${MYSQL_PASSWORD:-}")
];}
EOF

exec "$@"
