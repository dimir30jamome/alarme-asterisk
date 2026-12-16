FROM ubuntu:22.04

ENV DEBIAN_FRONTEND=noninteractive

# Asterisk 18 (paquet Ubuntu) + sons anglais (bips, chiffres) + outils
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      asterisk asterisk-core-sounds-en-gsm asterisk-modules sox tzdata ca-certificates \
 && rm -rf /var/lib/apt/lists/*

# Les fichiers principaux incluent nos fichiers montés dans /etc/asterisk/alarme
RUN for f in pjsip extensions rtp; do \
      echo "#include alarme/$f.conf" > /etc/asterisk/$f.conf; \
    done \
 && echo "noload => chan_sip.so" >> /etc/asterisk/modules.conf \
 && mkdir -p /var/lib/asterisk/sounds/custom

COPY entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

ENTRYPOINT ["/entrypoint.sh"]
CMD ["asterisk", "-f", "-vvv", "-U", "root"]
