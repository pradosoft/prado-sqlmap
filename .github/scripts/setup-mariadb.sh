#!/usr/bin/env bash
set -euo pipefail

CONTAINER="$1"

# The image creates the prado_unitest database and the prado_unitest user from
# its MARIADB_* environment. The schema loads with the client of the container.
docker exec "$CONTAINER" mariadb -uroot -proot -e "ALTER DATABASE prado_unitest CHARACTER SET latin1;"
docker exec -i "$CONTAINER" mariadb -uroot -proot prado_unitest < ./tests/unit/Data/SqlMap/scripts/mysql/DataBase.sql
docker exec "$CONTAINER" mariadb -uroot -proot -e "SELECT VERSION(); SELECT COUNT(*) FROM prado_unitest.Accounts;"
