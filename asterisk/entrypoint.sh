#!/bin/sh
set -e

# Fuseau horaire
if [ -n "$TZ" ] && [ -f "/usr/share/zoneinfo/$TZ" ]; then
  ln -sf "/usr/share/zoneinfo/$TZ" /etc/localtime
fi

# Fichier des comptes SIP (créé normalement par ./alarme.sh init)
[ -f /etc/asterisk/alarme/pjsip_users.conf ] || touch /etc/asterisk/alarme/pjsip_users.conf

# manager.conf (AMI) généré à partir du .env : le secret ne reste pas dans le dépôt
cat > /etc/asterisk/manager.conf <<EOF
[general]
enabled = yes
port = ${AMI_PORT:-5038}
bindaddr = 0.0.0.0

[${AMI_USER:-alarme}]
secret = ${AMI_SECRET:?AMI_SECRET manquant dans .env}
; Seulement la VM elle-même et les réseaux Docker
deny = 0.0.0.0/0.0.0.0
permit = 127.0.0.1/255.255.255.255
permit = 172.16.0.0/255.240.0.0
permit = 192.168.0.0/255.255.0.0
read = call,system,originate
write = call,system,originate
EOF

exec "$@"
