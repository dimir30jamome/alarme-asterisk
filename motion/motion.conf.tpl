# Généré au démarrage par entrypoint.sh à partir du .env
# Pour changer un réglage : modifiez .env puis ./alarme.sh restart

daemon off
setup_mode off
log_level 6

# ---- Source vidéo (remplie automatiquement) ----
@@SOURCE@@

width 640
height 480
framerate 5

# ---- Détection ----
threshold @@THRESHOLD@@
noise_tune on
despeckle_filter EedDl
minimum_motion_frames 2
event_gap @@EVENT_GAP@@
pre_capture 1
post_capture 3

# ---- Images (une par événement) ----
target_dir /captures
picture_output first
picture_quality 80
picture_filename %Y%m%d-%H%M%S-%v
movie_output off
snapshot_interval 0

# ---- Flux en direct : http://IP_VM:8081 ----
stream_port 8081
stream_localhost off
stream_maxrate 5
stream_quality 60

# ---- Interface de contrôle (locale seulement) ----
webcontrol_port 8082
webcontrol_localhost on

# ---- Actions ----
on_event_start /usr/local/bin/on_event.sh %v
on_picture_save /usr/local/bin/on_picture.sh %v %f
