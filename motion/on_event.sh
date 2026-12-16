#!/bin/sh
# Appelé par Motion au début d'un mouvement : $1 = numéro d'événement Motion
EVENT="$1"
echo "[motion] Mouvement détecté (événement $EVENT) -> envoi de l'alerte"

# En arrière-plan : Motion continue de surveiller pendant l'appel/SMS/mail
curl -s -m 150 -X POST \
  --data-urlencode "token=${ALERT_TOKEN}" \
  --data-urlencode "event=${EVENT}" \
  --data-urlencode "camera=${CAMERA_NAME:-Camera}" \
  http://web/api/alert.php > /tmp/derniere_alerte.json 2>&1 &
