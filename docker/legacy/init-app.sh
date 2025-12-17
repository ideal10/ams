#!/bin/bash
set -e

cat <<EOF > /var/www/html/zxy.inc.php
<?php function funcion_empalme(){return [
base64_encode("${DB_DATABASE:-}"),
base64_encode("${DB_HOST:-}"),
base64_encode("${DB_USERNAME:-}"),
base64_encode("${DB_PASSWORD:-}")];}
EOF

if [ ! -d /var/www/html/PHPExcel ]; then
    curl -sLS https://github.com/PHPOffice/PHPExcel/archive/refs/tags/1.8.2.zip -o /tmp/PHPExcel-1.8.2.zip \
    && unzip /tmp/PHPExcel-1.8.2.zip -d /tmp \
    && mv /tmp/PHPExcel-1.8.2 /var/www/html/PHPExcel
fi

exec "$@"
