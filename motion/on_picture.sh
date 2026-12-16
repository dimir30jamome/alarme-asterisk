#!/bin/sh
# Appelé par Motion quand l'image d'un événement est enregistrée
# $1 = numéro d'événement, $2 = chemin complet de l'image
EVENT="$1"
FILE=$(basename "$2")

# Petite attente : l'alerte doit d'abord être créée par on_event.sh
( sleep 3; curl -s -m 20 -X POST \
    --data-urlencode "token=${ALERT_TOKEN}" \
    --data-urlencode "event=${EVENT}" \
    --data-urlencode "image=${FILE}" \
    http://web/api/image.php > /dev/null 2>&1 ) &
