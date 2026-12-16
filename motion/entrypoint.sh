#!/bin/sh
set -e

if [ -n "$TZ" ] && [ -f "/usr/share/zoneinfo/$TZ" ]; then
  ln -sf "/usr/share/zoneinfo/$TZ" /etc/localtime
fi

if [ "${CAMERA_SOURCE:-netcam}" = "usb" ]; then
  SOURCE="video_device ${VIDEO_DEVICE:-/dev/video0}"
  echo "[motion] Source : webcam USB ${VIDEO_DEVICE:-/dev/video0}"
else
  : "${CAMERA_URL:?CAMERA_URL manquant dans .env}"
  SOURCE="netcam_url ${CAMERA_URL}
netcam_keepalive on"
  echo "[motion] Source : caméra réseau ${CAMERA_URL}"
fi

awk -v src="$SOURCE" \
    -v thr="${MOTION_THRESHOLD:-1500}" \
    -v gap="${EVENT_GAP:-30}" \
    '/@@SOURCE@@/ { print src; next }
     { gsub(/@@THRESHOLD@@/, thr); gsub(/@@EVENT_GAP@@/, gap); print }' \
    /etc/motion/motion.conf.tpl > /etc/motion/motion.conf

exec "$@"
