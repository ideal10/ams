#!/usr/bin/env bash

if [ -n "$POSTGRES_USER" ]; then
pgsql --user=root --password="$POSTGRES_PASSWORD" <<-EOSQL
    GRANT ALL PRIVILEGES ON *.* TO '$POSTGRES_USER'@'%' WITH GRANT OPTION;
    FLUSH PRIVILEGES;
EOSQL
fi
