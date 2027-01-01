#!/usr/bin/env bash
# A Bagisto for the end-to-end tests, on a Linux host with Docker. The container uses the host network.
#
#   shop.sh up          start it with demo products and install the package (about 2 minutes)
#   shop.sh deploy      copy the package into it again
#   shop.sh artisan ... run a command
#   shop.sh down        remove the container and its data
#
# Settings: SDK (folder of a checkout of turmitehq/turmite-php), SHOP_NAME (default tm-bagisto), SHOP_PORT (default 18530), BAGISTO (default 2.5.3).
# Bagisto gets SHOP_PORT, and MySQL gets the next port.
set -euo pipefail

NAME=${SHOP_NAME:-tm-bagisto}
PORT=${SHOP_PORT:-18530}
VERSION=${BAGISTO:-2.5.3}
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
SITE=http://localhost:$PORT
APP=/var/www/bagisto

www() { docker exec -u www-data -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -w "$APP" "$NAME" "$@"; }
copy() {
	docker exec "$NAME" sh -c "rm -rf $APP/packages/turmite/$2 && mkdir -p $APP/packages/turmite/$2"
	tar -C "$1" --exclude=./vendor --exclude=./node_modules --exclude=./.git --exclude=./tests/e2e -cf - . | docker exec -i "$NAME" tar -C "$APP/packages/turmite/$2" -xf -
	docker exec "$NAME" chown -R www-data:www-data "$APP/packages/turmite"
}
refresh() {
	www php artisan migrate --force
	www php artisan optimize:clear >/dev/null
	docker exec "$NAME" supervisorctl restart php-fpm queue >/dev/null
}

case ${1:-} in
up)
	: "${SDK:?Set SDK to the folder of a checkout of turmitehq/turmite-php}"
	"$0" down
	docker run -d --label fleet=1 --name "$NAME" --network host -e APP_URL="$SITE" -e APP_TIMEZONE=UTC -e DB_PORT=$((PORT + 1)) \
		-e BROADCAST_CONNECTION=log -e SCHEDULER_AUTOSTART=false --entrypoint bash "webkul/bagisto:$VERSION" -c \
		"sed -i 's/listen 80 default_server;/listen 127.0.0.1:$PORT default_server;/; /listen \[::\]:80/d' /etc/nginx/conf.d/bagisto.conf
		printf '[mysqld]\nport=$((PORT + 1))\nbind-address=127.0.0.1\nmysqlx=0\n' >/etc/mysql/mysql.conf.d/zz-port.cnf
		exec /usr/local/bin/entrypoint.sh /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf" >/dev/null
	for _ in $(seq 120); do sleep 1; curl -fsS -o /dev/null -m 10 "$SITE/" 2>/dev/null && break; done
	copy "$SDK" sdk
	copy "$ROOT" bagisto-payment
	www composer config repositories.turmite-sdk '{"type": "path", "url": "packages/turmite/sdk", "options": {"versions": {"turmite/sdk": "1.0.0"}}}'
	www composer config repositories.turmite '{"type": "path", "url": "packages/turmite/bagisto-payment", "options": {"versions": {"turmite/bagisto-payment": "1.0.0"}}}'
	www composer require --no-interaction --no-progress turmite/bagisto-payment:^1.0
	refresh
	;;
deploy)
	copy "$ROOT" bagisto-payment
	refresh
	;;
artisan) www php artisan "${@:2}" ;;
down) docker rm -fv "$NAME" >/dev/null 2>&1 || true ;;
*)
	sed -n '2,12p' "$0"
	exit 2
	;;
esac
