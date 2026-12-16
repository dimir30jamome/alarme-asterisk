#!/bin/sh
set -e

if [ -n "$TZ" ] && [ -f "/usr/share/zoneinfo/$TZ" ]; then
  ln -sf "/usr/share/zoneinfo/$TZ" /etc/localtime
  echo "date.timezone = $TZ" > /usr/local/etc/php/conf.d/zz-timezone.ini
fi

# Configuration gammu générée depuis le .env
cat > /etc/gammurc <<EOF
[gammu]
device = ${GSM_DEVICE:-/dev/ttyUSB0}
connection = ${GSM_CONNECTION:-at}
EOF
chmod 644 /etc/gammurc

exec "$@"
