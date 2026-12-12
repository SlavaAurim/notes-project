#!/bin/sh
set -eu

php /app/bin/install.php --non-interactive

exec "$@"