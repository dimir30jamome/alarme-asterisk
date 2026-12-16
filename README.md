# Système d'alarme avec Asterisk et une webcam

Quand la caméra détecte un mouvement, le système **appelle un softphone (Asterisk)**, **envoie un SMS (gammu)** et **envoie un e-mail**, puis enregistre l'alerte dans **MySQL**. Un **site PHP** affiche les statistiques (nombre d'alertes, taux d'alerte, réussite des notifications, historique avec images).

```
Caméra (téléphone IP Webcam ou webcam USB)
      │ flux vidéo
      ▼
  [motion] ── mouvement ──► [web : PHP/Apache] ──► MySQL (alertes)
                               │   │   │
                     AMI 5038  │   │   └─► E-mail (SMTP Gmail)
                               ▼   └─────► SMS (gammu + clé GSM)
                          [asterisk] ──SIP──► Softphone (Zoiper / Linphone)
```

## Démarrage rapide (VM Ubuntu avec Docker)

```bash
git clone https://github.com/VOTRE_COMPTE/alarme-asterisk.git ~/alarme
cd ~/alarme
chmod +x alarme.sh
./alarme.sh init            # crée .env et les mots de passe
nano .env                   # changer les lignes « À CHANGER »
./alarme.sh check           # vérifications
./alarme.sh start           # construit et démarre (5-10 min la 1re fois)
./alarme.sh add-user admin "Mon nom"       # compte du site web
./alarme.sh add-sip 1001 "Mon téléphone"   # compte du softphone
./alarme.sh test-alert      # appel + SMS + e-mail de test
```

Site : `http://IP_DE_LA_VM` · Flux caméra : `http://IP_DE_LA_VM:8081` · SIP : `IP_DE_LA_VM:5060/UDP`

Le guide pas à pas complet est dans **`docs/guide.html`** (ouvrez-le dans un navigateur).

## Commandes

| Commande | Rôle |
|---|---|
| `./alarme.sh init` | Crée `.env`, génère les mots de passe |
| `./alarme.sh check` | Vérifie Docker, `.env`, caméra, clé GSM |
| `./alarme.sh start` / `stop` / `restart` | Démarre / arrête / redémarre |
| `./alarme.sh status` | État des conteneurs et postes SIP connectés |
| `./alarme.sh logs [web\|motion\|asterisk\|mysql]` | Journaux |
| `./alarme.sh add-user <login> ["Nom"] [admin\|lecteur]` | Crée un compte du site |
| `./alarme.sh passwd <login>` / `del-user` / `list-users` | Gère les comptes du site |
| `./alarme.sh add-sip <1001> ["Nom"]` | Crée un poste SIP et affiche ses réglages |
| `./alarme.sh del-sip <1001>` / `list-sip` | Gère les postes SIP |
| `./alarme.sh test-call [1001]` / `test-sms [+221…]` / `test-mail` / `test-alert` | Tests |
| `./alarme.sh gsm-detect` | Détecte la clé GSM avec gammu |
| `./alarme.sh backup` | Sauvegarde la base dans `backups/` |
| `./alarme.sh update` | `git pull` puis reconstruit |

## Arborescence

```
alarme.sh                  Toutes les commandes
docker-compose.yml         4 services : mysql, web, motion, asterisk
docker-compose.gsm.yml     Ajouté si GSM_ENABLED=1 (clé GSM -> conteneur web)
docker-compose.usbcam.yml  Ajouté si CAMERA_SOURCE=usb (webcam -> conteneur motion)
.env.example               Modèle de configuration
asterisk/                  Dockerfile + pjsip.conf, extensions.conf, rtp.conf
motion/                    Dockerfile + modèle motion.conf + scripts d'alerte
web/app/                   Code PHP partagé (BDD, AMI, SMS, e-mail)
web/src/                   Site : tableau de bord, historique, API
web/cli/outil.php          Commandes appelées par alarme.sh
db/init.sql                Tables utilisateurs et alertes
docs/guide.html            Guide d'installation interactif
```

## Statistiques calculées

- **Nombre d'alertes** : aujourd'hui, sur la période (7, 30, 90, 365 jours), évolution vs période précédente.
- **Taux d'alerte** : nombre moyen d'alertes par jour sur la période.
- **Part des détections notifiées** : les détections rapprochées (moins de `ALERT_COOLDOWN` secondes) sont comptées mais ne déclenchent pas de nouvel appel.
- **Taux de réussite par canal** (appel, SMS, e-mail).
- Répartition par jour et par heure, historique filtrable avec images.

Les alertes de test (bouton du site ou `test-alert`) sont visibles dans l'historique mais exclues des statistiques.
