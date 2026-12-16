FROM ubuntu:22.04

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
 && apt-get install -y --no-install-recommends motion curl ca-certificates tzdata \
 && rm -rf /var/lib/apt/lists/*

COPY motion.conf.tpl /etc/motion/motion.conf.tpl
COPY entrypoint.sh /entrypoint.sh
COPY on_event.sh /usr/local/bin/on_event.sh
COPY on_picture.sh /usr/local/bin/on_picture.sh
RUN chmod +x /entrypoint.sh /usr/local/bin/on_event.sh /usr/local/bin/on_picture.sh \
 && mkdir -p /captures

EXPOSE 8081
ENTRYPOINT ["/entrypoint.sh"]
CMD ["motion", "-n", "-c", "/etc/motion/motion.conf"]
