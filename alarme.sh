#!/usr/bin/env bash
# =====================================================================
#  alarme.sh : toutes les commandes du système d'alarme
#  ./alarme.sh help   pour la liste
# =====================================================================
set -euo pipefail
cd "$(dirname "$0")"

VERT=$'\e[32m'; ROUGE=$'\e[31m'; JAUNE=$'\e[33m'; GRAS=$'\e[1m'; RAZ=$'\e[0m'
ok()   { echo "${VERT}✔${RAZ} $*"; }
ko()   { echo "${ROUGE}✘${RAZ} $*"; }
info() { echo "${JAUNE}➜${RAZ} $*"; }
die()  { ko "$*"; exit 1; }

SIP_FILE="asterisk/config/pjsip_users.conf"

# Lit une valeur du .env sans l'exécuter
env_get() {
  [ -f .env ] || { echo ""; return; }
  { grep -E "^$1=" .env || true; } | tail -n1 | cut -d= -f2- | sed 's/[[:space:]]*$//'
}

env_or() {  # env_or CLE défaut
  local v; v=$(env_get "$1"); echo "${v:-$2}"
}

env_set() {  # env_set CLE valeur
  local cle="$1" val="$2"
  if grep -qE "^$cle=" .env; then
    local tmp; tmp=$(mktemp)
    awk -v k="$cle" -v v="$val" 'BEGIN{FS=OFS="="} $1==k {print k"="v; next} {print}' .env > "$tmp" && cat "$tmp" > .env && rm -f "$tmp"
  else
    echo "$cle=$val" >> .env
  fi
}

secret() { local s; s=$(head -c 2000 /dev/urandom | LC_ALL=C tr -dc 'A-Za-z0-9'); echo "${s:0:${1:-24}}"; }

ip_vm() { hostname -I 2>/dev/null | awk '{print $1}'; }

need_env() { [ -f .env ] || die "Fichier .env absent. Lancez d'abord : ./alarme.sh init"; }

# docker compose avec les fichiers optionnels selon le .env
dc() {
  local f=(-f docker-compose.yml)
  [ "$(env_get GSM_ENABLED)" = "1" ] && f+=(-f docker-compose.gsm.yml)
  [ "$(env_get CAMERA_SOURCE)" = "usb" ] && f+=(-f docker-compose.usbcam.yml)
  docker compose "${f[@]}" "$@"
}

en_marche() { dc ps --status running --services 2>/dev/null | grep -qx "$1"; }

web_php() {  # web_php commande args...  (stdin transmis)
  en_marche web || die "Le conteneur web n'est pas démarré : ./alarme.sh start"
  dc exec -T web php /var/www/cli/outil.php "$@"
}

ast() {  # commande console Asterisk
  en_marche asterisk || die "Asterisk n'est pas démarré : ./alarme.sh start"
  dc exec -T asterisk asterisk -rx "$1"
}

lire_mdp() {  # lire_mdp variable
  local a b
  while true; do
    read -rsp "Mot de passe (6 caractères min.) : " a; echo
    read -rsp "Confirmez le mot de passe : " b; echo
    [ "$a" = "$b" ] && [ "${#a}" -ge 6 ] && break
    ko "Les mots de passe ne correspondent pas ou sont trop courts. Recommencez."
  done
  printf -v "$1" '%s' "$a"
}

# ---------------------------------------------------------------------
cmd_init() {
  if [ ! -f .env ]; then
    cp .env.example .env
    ok "Fichier .env créé à partir de .env.example"
  else
    info ".env existe déjà : seuls les mots de passe encore « change_moi » sont générés"
  fi
  for k in MYSQL_ROOT_PASSWORD MYSQL_PASSWORD ALERT_TOKEN AMI_SECRET; do
    if [[ "$(env_get "$k")" == change_moi* || -z "$(env_get "$k")" ]]; then
      env_set "$k" "$(secret 24)"; ok "$k généré"
    fi
  done
  [ -f "$SIP_FILE" ] || { echo "; Comptes SIP - gérés par ./alarme.sh add-sip / del-sip" > "$SIP_FILE"; ok "$SIP_FILE créé"; }
  chmod +x alarme.sh
  echo
  info "IP de cette VM : ${GRAS}$(ip_vm)${RAZ}"
  info "Étape suivante : ouvrez .env et changez les lignes « À CHANGER » :  nano .env"
}

cmd_check() {
  local err=0
  command -v docker >/dev/null && ok "Docker installé ($(docker --version | cut -d, -f1))" || { ko "Docker absent"; err=1; }
  docker compose version >/dev/null 2>&1 && ok "Docker Compose disponible" || { ko "docker compose absent"; err=1; }
  docker info >/dev/null 2>&1 && ok "Docker utilisable sans sudo" || { ko "Docker refuse l'accès : sudo usermod -aG docker \$USER puis déconnexion/reconnexion"; err=1; }
  if [ -f .env ]; then
    ok ".env présent"
    grep -qE '=change_moi' .env && { ko "Des mots de passe « change_moi » restent : ./alarme.sh init"; err=1; }
    grep -qE 'votre\.adresse@gmail\.com' .env && info "E-mail pas encore configuré (SMTP_USER) : les e-mails seront désactivés"
  else
    ko ".env absent : ./alarme.sh init"; err=1
  fi
  [ -f "$SIP_FILE" ] && ok "Fichier des comptes SIP présent" || { ko "$SIP_FILE absent : ./alarme.sh init"; err=1; }

  if [ "$(env_get CAMERA_SOURCE)" = "usb" ]; then
    local v; v=$(env_get VIDEO_DEVICE); v=${v:-/dev/video0}
    [ -e "$v" ] && ok "Webcam USB trouvée ($v)" || { ko "Webcam $v introuvable (USB partagé avec la VM ?)"; err=1; }
  else
    local url; url=$(env_get CAMERA_URL)
    if command -v curl >/dev/null; then
      local code; code=$(curl -s -o /dev/null -m 4 -w '%{http_code}' "$url" || true)
      if [[ "$code" =~ ^[23] ]]; then ok "Caméra réseau joignable ($url)"
      else ko "Caméra injoignable : $url (téléphone allumé, appli lancée, même Wi-Fi ?)"; err=1; fi
    fi
  fi
  if [ "$(env_get GSM_ENABLED)" = "1" ]; then
    local g; g=$(env_get GSM_DEVICE); g=${g:-/dev/ttyUSB0}
    [ -e "$g" ] && ok "Clé GSM trouvée ($g)" || { ko "Clé GSM $g introuvable (ls /dev/ttyUSB*)"; err=1; }
  else
    info "SMS désactivés (GSM_ENABLED=0)"
  fi
  info "IP de la VM : $(ip_vm)"
  [ $err -eq 0 ] && ok "${GRAS}Tout est prêt.${RAZ}" || ko "${GRAS}Corrigez les points en rouge.${RAZ}"
  return $err
}

cmd_start() {
  need_env
  [ -f "$SIP_FILE" ] || cmd_init
  info "Construction et démarrage des conteneurs (la première fois : 5 à 10 min)..."
  dc up -d --build
  info "Attente de la base de données..."
  for _ in $(seq 1 40); do
    dc exec -T web php /var/www/cli/outil.php db-check >/dev/null 2>&1 && break
    sleep 3
  done
  web_php db-check || die "La base ne répond pas : ./alarme.sh logs mysql"
  echo
  ok "Système démarré"
  local port; port=$(env_or WEB_PORT 80)
  echo "   Site web      : ${GRAS}http://$(ip_vm)$( [ "$port" != "80" ] && echo ":$port" || true)${RAZ}"
  echo "   Flux caméra   : http://$(ip_vm):$(env_or STREAM_PORT 8081)"
  echo "   Serveur SIP   : $(ip_vm) port 5060 (UDP)"
}

cmd_status() {
  need_env
  dc ps
  echo
  if en_marche asterisk; then
    info "Postes SIP connectés :"
    ast "pjsip show contacts" | grep -E "Contact:|Objects found" || true
  fi
}

cmd_add_sip() {
  local poste="${1:-}" nom="${2:-Poste ${1:-}}" mdp="${3:-}"
  [[ "$poste" =~ ^1[0-9]{3}$ ]] || die "Usage : ./alarme.sh add-sip 1001 \"Nom\" [mot_de_passe]   (numéro de 1000 à 1999)"
  [ -f "$SIP_FILE" ] || cmd_init >/dev/null
  grep -q "^; >>> $poste\$" "$SIP_FILE" && die "Le poste $poste existe déjà (./alarme.sh del-sip $poste pour le supprimer)"
  [ -n "$mdp" ] || mdp=$(secret 12)
  nom=${nom//\"/}
  cat >> "$SIP_FILE" <<EOF
; >>> $poste
[$poste](endpoint-modele)
auth = $poste
aors = $poste
callerid = "$nom" <$poste>

[$poste](auth-modele)
username = $poste
password = $mdp

[$poste](aor-modele)
; <<< $poste
EOF
  ok "Poste SIP $poste créé"
  if en_marche asterisk; then ast "module reload res_pjsip.so" >/dev/null && ok "Asterisk rechargé"; fi
  cat <<EOF

  ${GRAS}Réglages à saisir dans le softphone (Zoiper / Linphone)${RAZ}
  ─────────────────────────────────────────
   Nom d'utilisateur : $poste
   Mot de passe      : $mdp
   Domaine / serveur : $(ip_vm)
   Port / transport  : 5060 / UDP
  ─────────────────────────────────────────
  Notez le mot de passe : il ne sera plus affiché.
  Pour que ce poste soit appelé lors d'une alerte : CALL_TARGETS=$poste dans .env
EOF
}

cmd_del_sip() {
  local poste="${1:-}"
  [[ "$poste" =~ ^1[0-9]{3}$ ]] || die "Usage : ./alarme.sh del-sip 1001"
  grep -q "^; >>> $poste\$" "$SIP_FILE" || die "Poste $poste introuvable"
  local tmp; tmp=$(mktemp)
  awk -v p="$poste" '$0=="; >>> "p {skip=1} !skip {print} $0=="; <<< "p {skip=0}' "$SIP_FILE" > "$tmp"
  cat "$tmp" > "$SIP_FILE"; rm -f "$tmp"
  ok "Poste $poste supprimé"
  if en_marche asterisk; then ast "module reload res_pjsip.so" >/dev/null && ok "Asterisk rechargé"; fi
}

cmd_list_sip() {
  [ -f "$SIP_FILE" ] || die "Aucun poste"
  local n=0
  while read -r p; do
    local nom; nom=$(awk -v p="$p" '$0=="; >>> "p {dedans=1} dedans && /^callerid/ {sub(/^callerid = "/,""); sub(/".*/,""); print; exit}' "$SIP_FILE")
    echo "  $p  $nom"; n=$((n+1))
  done < <(sed -n 's/^; >>> \(1[0-9]\{3\}\)$/\1/p' "$SIP_FILE")
  [ $n -eq 0 ] && info "Aucun poste. Créez-en un : ./alarme.sh add-sip 1001 \"Mon téléphone\""
  if en_marche asterisk; then echo; info "Connectés en ce moment :"; ast "pjsip show contacts" | grep -E "Contact:" || echo "   (aucun)"; fi
}

cmd_gsm_detect() {
  need_env
  info "Ports série visibles dans la VM :"
  ls -l /dev/ttyUSB* /dev/ttyACM* 2>/dev/null || ko "Aucun /dev/ttyUSB* : branchez la clé et partagez-la avec la VM (menu Périphériques > USB)"
  local g; g=$(env_or GSM_DEVICE /dev/ttyUSB0)
  [ -e "$g" ] || die "$g introuvable. Essayez un autre port dans GSM_DEVICE (.env)"
  info "Test de $g avec gammu identify..."
  dc build web >/dev/null
  dc run --rm --no-deps --device "$g:$g" --entrypoint sh web -c \
    "printf '[gammu]\ndevice = $g\nconnection = $(env_or GSM_CONNECTION at)\n' > /tmp/g && gammu -c /tmp/g identify" \
    && ok "Clé GSM reconnue. Mettez GSM_ENABLED=1 dans .env puis ./alarme.sh restart" \
    || ko "gammu ne répond pas sur $g. Essayez /dev/ttyUSB1 ou /dev/ttyUSB2 dans GSM_DEVICE, ou connection = at115200"
}

cmd_backup() {
  need_env
  mkdir -p backups
  local f; f="backups/alarme-$(date +%Y%m%d-%H%M%S).sql"
  dc exec -T mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --no-tablespaces "$MYSQL_DATABASE"' > "$f"
  ok "Sauvegarde : $f"
}

cmd_help() {
  cat <<EOF
${GRAS}Système d'alarme Asterisk – commandes${RAZ}

 ${GRAS}Installation${RAZ}
  init                     Crée .env et génère les mots de passe
  check                    Vérifie Docker, .env, caméra, clé GSM
  start                    Construit et démarre tout
  stop | restart           Arrête / redémarre
  status                   État des conteneurs et postes SIP connectés
  logs [service]           Journaux (web, motion, asterisk, mysql) – Ctrl+C pour quitter
  update                   git pull puis reconstruit
  ip                       Affiche l'IP de la VM

 ${GRAS}Comptes du site web${RAZ}
  add-user <login> ["Nom"] [admin|lecteur]   Crée un compte (mot de passe demandé)
  passwd <login>           Change le mot de passe
  del-user <login>         Supprime un compte
  list-users               Liste les comptes

 ${GRAS}Comptes SIP (softphones)${RAZ}
  add-sip <1001> ["Nom"] [mdp]   Crée un poste et affiche ses réglages
  del-sip <1001>           Supprime un poste
  list-sip                 Liste les postes et ceux connectés

 ${GRAS}Tests${RAZ}
  test-call [1001]         Fait sonner un poste
  test-sms [+221...]       Envoie un SMS de test
  test-mail                Envoie un e-mail de test
  test-alert               Alerte complète (appel + SMS + e-mail)
  gsm-detect               Détecte la clé GSM avec gammu
  stats                    Résumé des alertes

 ${GRAS}Maintenance${RAZ}
  backup                   Sauvegarde la base dans backups/
  asterisk                 Ouvre la console Asterisk (quit pour sortir)
EOF
}

# ---------------------------------------------------------------------
case "${1:-help}" in
  init)        cmd_init ;;
  check)       cmd_check ;;
  start|up)    cmd_start ;;
  stop|down)   need_env; dc down; ok "Système arrêté" ;;
  restart)     need_env; dc up -d --build --force-recreate; ok "Système redémarré" ;;
  status|ps)   cmd_status ;;
  logs)        need_env; dc logs -f --tail=100 ${2:-} ;;
  update)      git pull && cmd_start ;;
  ip)          ip_vm ;;
  add-user)
    [ -n "${2:-}" ] || die "Usage : ./alarme.sh add-user <login> [\"Nom\"] [admin|lecteur]"
    lire_mdp MDP
    printf '%s' "$MDP" | web_php add-user "$2" "${3:-$2}" "${4:-admin}" ;;
  passwd)
    [ -n "${2:-}" ] || die "Usage : ./alarme.sh passwd <login>"
    lire_mdp MDP
    printf '%s' "$MDP" | web_php passwd "$2" ;;
  del-user)    [ -n "${2:-}" ] || die "Usage : ./alarme.sh del-user <login>"; web_php del-user "$2" ;;
  list-users)  web_php list-users ;;
  add-sip)     shift; cmd_add_sip "$@" ;;
  del-sip)     cmd_del_sip "${2:-}" ;;
  list-sip)    cmd_list_sip ;;
  test-call)   web_php test-call ${2:-} ;;
  test-sms)    web_php test-sms ${2:-} ;;
  test-mail)   web_php test-mail ;;
  test-alert)  web_php test-alert ;;
  stats)       web_php stats ;;
  gsm-detect)  cmd_gsm_detect ;;
  backup)      cmd_backup ;;
  asterisk)    en_marche asterisk || die "Asterisk n'est pas démarré"; dc exec asterisk asterisk -rvvv ;;
  help|-h|--help) cmd_help ;;
  *)           ko "Commande inconnue : $1"; echo; cmd_help; exit 1 ;;
esac
