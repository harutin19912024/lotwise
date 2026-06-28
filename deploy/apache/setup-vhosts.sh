#!/usr/bin/env bash
# One-time host setup for lotwise hostnames. Run with sudo:
#   sudo bash deploy/apache/setup-vhosts.sh
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "==> Ensuring /etc/hosts entries…"
HOSTS="lotwise.local api.lotwise.local admin.lotwise.local"
if ! grep -qE '^\s*127\.0\.0\.1\s+.*api\.lotwise\.local' /etc/hosts; then
    # Keep it simple: add a single combined line if api. is missing.
    echo "127.0.0.1 $HOSTS" >> /etc/hosts
    echo "    added: 127.0.0.1 $HOSTS"
else
    echo "    already present."
fi

echo "==> Enabling Apache proxy modules…"
a2enmod proxy proxy_http

echo "==> Installing vhost configs…"
for c in lotwise.local api.lotwise.local admin.lotwise.local; do
    cp "$DIR/$c.conf" "/etc/apache2/sites-available/$c.conf"
    a2ensite "$c.conf"
done

echo "==> Testing config and reloading Apache…"
apache2ctl configtest
systemctl reload apache2

cat <<'DONE'

Done. Open:
  http://lotwise.local                 (storefront)
  http://api.lotwise.local/v1/health   (API)
  http://admin.lotwise.local           (admin)
  http://admin.lotwise.local/adminer/  (DB UI: server=db user=lotwise pass=secret db=lotwise)
DONE
