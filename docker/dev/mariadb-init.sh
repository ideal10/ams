#!/usr/bin/env bash

if [ -n "$MARIADB_USER" ]; then
mariadb --user=root --password="$MARIADB_ROOT_PASSWORD" <<-EOSQL
    GRANT ALL PRIVILEGES ON *.* TO '$MARIADB_USER'@'%' WITH GRANT OPTION;
    FLUSH PRIVILEGES;
EOSQL
fi
