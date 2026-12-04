# syntax=docker/dockerfile:1.7
#
# PostgreSQL 17 — el registro legal y sus invariantes declarativas (doc 02 §3.2).
#
# Lo que anadimos sobre la imagen oficial: el arranque de extensiones
# (btree_gist para RN-02, pgcrypto para el hash del DNI y la cadena de
# auditoria, citext para employee_code), el archivado de WAL y que la imagen
# corra como `postgres` desde el principio, sin pasar por root (ver el `USER`
# del final).

FROM postgres:19-alpine@sha256:cac45fb483caee3668946088a1c0532db89d5285c28dbfeac889b4068296e06f

# Regla dura 3: la base de datos nace en UTC. Si nace en Europe/Madrid, todo lo
# que venga despues arrastra el error y no se nota hasta el cambio de hora.
ENV TZ=UTC \
  PGTZ=UTC \
  LANG=C.UTF-8

# `apk upgrade` ACOTADO a las dos librerias que motivan la linea, no a ciegas
# (IMPORTANTE 7 de la auditoria). La imagen base fija los paquetes de Alpine
# al dia de su propia publicacion, y basta que pase una semana para que
# `libssl3`/`libcrypto3` tengan una version parcheada disponible en el mismo
# indice de paquetes sin que la imagen base se haya reconstruido todavia:
# verificado con `trivy image` (doc 02 §9.2), sin esta linea aparecia
# CVE-2026-14456 en las dos con arreglo ya publicado. Pero un `apk upgrade
# --no-cache` SIN paquetes tambien puede subir `postgresql17` en si mismo si
# el indice de Alpine publica un parche antes de que la imagen base se
# reconstruya, y eso es justo lo que no puede pasar aqui: la version del
# SERVIDOR tiene que ser la que dice el tag de la imagen, no la que resuelva
# `apk` el dia del build. Acotar a los dos paquetes cierra el CVE sin abrir
# esa puerta.
#
# `libuuid` entra en la misma lista el 07-09-2026 y por el mismo mecanismo:
# util-linux 2.42.1-r0 en la imagen base con siete CVE HIGH (CVE-2026-53612,
# -53613, -53614, -76642, -78408, -78409, -78410) ya parcheadas en 2.42.3 en
# el indice de Alpine 3.24 antes de que la imagen base se reconstruyera.
# Ninguna es alcanzable —son del programa `mount`, que esta imagen no trae—,
# pero el parche existe y el runbook de triaje (§1, punto 1) dice que un
# arreglo publicado se aplica, no se excepciona.
#
# `krb5-libs`, `libxml2` y `libxslt` entran el 24-11-2026 por lo mismo: la base
# (Alpine 3.24.3) trae krb5-libs 1.22.2-r1 con dieciseis CVE HIGH
# (CVE-2026-107364, -112315 a -112323, -118380, -119079, -40355, -40356, -71199,
# -71200), libxml2 2.13.9-r2 (CVE-2026-86144) y libxslt 1.1.43-r3
# (CVE-2026-125350, -87636, -9947), todas parcheadas en el indice (1.22.3-r0,
# 2.13.9-r3 y 1.1.43-r4). Las trae postgresql17 como dependencias (GSSAPI y
# XML); el servidor no usa GSSAPI, pero el arreglo existe y se aplica.
#
# `busybox`, `busybox-binsh` y `ssl_client` entran el 04-12-2026 por lo mismo:
# la base trae BusyBox 1.37.0-r31 con CVE-2026-140044 (HIGH, del demonio HTTP de
# BusyBox, que esta imagen no arranca), parcheada en el indice en 1.37.0-r32.
#
# La imagen base esta fijada por DIGEST y no solo por tag (mismo motivo):
# `postgres:17-alpine` es un tag movil que Docker y Alpine reconstruyen sin
# avisar, y dos `docker build` el mismo dia en maquinas distintas podrian
# partir de contenidos distintos. Con el digest, quien decide CUANDO se sube
# de base es un PR de Dependabot (.github/dependabot.yml, ecosistema
# `docker`), no una reconstruccion silenciosa. Para actualizarlo a mano:
# `docker pull postgres:17-alpine && docker inspect --format='{{index
# .RepoDigests 0}}' postgres:17-alpine`.
#
# bash para el archivado de WAL: `set -o pipefail` no existe en el `sh` de
# BusyBox, y el doc 02 §3.5 lo exige en todo script.
#
# `gosu` se ELIMINA. El entrypoint oficial solo lo usa para bajar de root a
# postgres cuando el contenedor arranca como root, y esta imagen no lo hace
# nunca (`USER postgres` al final): el entrypoint comprueba `id -u` y, si no
# es 0, sigue sin tocarlo. Un binario que no se ejecuta no tiene por que
# estar: es un Go estatico con su propia copia de la libreria estandar, y
# cada CVE de esa stdlib (21 HIGH en el momento de retirarlo) aparecia en
# `trivy image` sin que nada de esta imagen lo alcanzara. Quitarlo cierra
# esa clase entera de hallazgos en vez de ir excepcionandolos uno a uno en
# infra/docker/.trivyignore.yaml.
#
# APK_INDEX_STAMP: sello diario que pone `make build-ci-images` para que la
# cache de Actions no reutilice esta capa indefinidamente con las versiones del
# dia en que se construyo (explicado en infra/docker/php/Dockerfile). Aqui el
# `apk upgrade` sigue ACOTADO por lo dicho arriba: el sello solo garantiza que
# esas dos librerias se vuelven a resolver contra el indice cada dia.
ARG APK_INDEX_STAMP=local
RUN echo "apk index stamp: ${APK_INDEX_STAMP}" \
  && apk upgrade --no-cache libssl3 libcrypto3 libuuid krb5-libs libxml2 libxslt busybox busybox-binsh ssl_client \
  && apk add --no-cache bash openssl \
  && rm /usr/local/bin/gosu

COPY infra/docker/postgres/initdb/ /docker-entrypoint-initdb.d/
# El script de roles se EJECUTA, no se carga con `.`: el entrypoint oficial hace
# `source` de los .sh que no son ejecutables, y su `set -euo pipefail` acabaria
# aplicandose al propio entrypoint. Ademas asi se puede lanzar a mano contra un
# cluster ya inicializado, que es la via de actualizacion de una instalacion
# existente (regla dura 6, tarea 1.14).
RUN chmod 0755 /docker-entrypoint-initdb.d/02-application-roles.sh /docker-entrypoint-initdb.d/03-backup-role.sh

# Archivado de WAL (RNF-D-02, RPO <= 15 min). El `archive_command` de los
# ficheros de compose apunta aqui. El script decide si un segmento esta a salvo
# y PostgreSQL le cree: por eso no es una linea de `cp` en el compose.
COPY infra/docker/postgres/bin/archive-wal.sh /usr/local/bin/kronoqr-archive-wal
# Formato KQE1 (ADR-049): UNA implementacion, la misma que usan los scripts del
# producto (infra/scripts/lib/kqe.sh), y las herramientas de la recuperacion:
# `restore_command`, despliegue de la copia fisica y migracion de los segmentos
# heredados en claro. `openssl` (el CLI) se anade arriba: la imagen solo traia
# `libcrypto3`, y el archivado cifra y autentica cada segmento. Hace falta
# SHA3-256 (OpenSSL 1.1.1 o posterior).
COPY infra/scripts/lib/kqe.sh /usr/local/lib/kronoqr/kqe.sh
COPY infra/docker/postgres/bin/kronoqr-restore-wal /usr/local/bin/kronoqr-restore-wal
COPY infra/docker/postgres/bin/kronoqr-extract-base /usr/local/bin/kronoqr-extract-base
COPY infra/docker/postgres/bin/kronoqr-wal-migrate /usr/local/bin/kronoqr-wal-migrate
RUN set -eux; \
  chmod 0755 /usr/local/bin/kronoqr-archive-wal /usr/local/bin/kronoqr-restore-wal \
    /usr/local/bin/kronoqr-extract-base /usr/local/bin/kronoqr-wal-migrate; \
  chmod 0644 /usr/local/lib/kronoqr/kqe.sh; \
  # Punto de montaje del archivo de WAL, con el propietario correcto. Docker
  # copia la propiedad del directorio de la IMAGEN al inicializar un volumen
  # vacio: sin esta linea el volumen nace de root, el proceso de PostgreSQL
  # —que corre como 'postgres'— no puede archivar, y el sintoma es que el disco
  # de datos crece sin parar. En produccion es un bind mount y lo prepara
  # install.sh con el mismo uid.
  install -d -o postgres -g postgres -m 0750 /var/backups/fichaje/wal

# Reglas de acceso declarativas, iguales en todas las instalaciones. Se activan
# con `-c hba_file=/etc/kronoqr/pg_hba.conf`; sin ellas, pg_basebackup no puede
# conectarse desde otro contenedor y no hay copia fisica.
COPY infra/docker/postgres/conf/pg_hba.conf /etc/kronoqr/pg_hba.conf
RUN chown postgres:postgres /etc/kronoqr/pg_hba.conf && chmod 0600 /etc/kronoqr/pg_hba.conf

# Los scripts de initdb SOLO se ejecutan la primera vez, sobre un volumen
# vacio. Si cambias algo aqui, hay que recrear el volumen: make clean.

# La imagen arranca como `postgres` (uid 70 en Alpine), no como root que baja
# privilegios (Trivy DS-0002; doc 07, contencion del proceso de base de datos).
# Consecuencia operativa: el entrypoint ya no puede corregir la propiedad de
# un directorio que llegue mal del anfitrion. Con VOLUMENES CON NOMBRE
# (postgres-data, y wal-archive en desarrollo) no hay nada que corregir:
# Docker copia la propiedad del directorio de la imagen al crear el volumen.
# Con el BIND MOUNT del archivo de WAL en produccion (compose.prod.yaml), el
# directorio del anfitrion tiene que existir con uid/gid 70 ANTES del primer
# arranque -- lo prepara install.sh (Fase 5) -- y, si no, PostgreSQL falla
# al archivar el primer segmento y el runbook de copias lo explica. Antes
# tampoco lo corregia nadie (el entrypoint solo ajusta PGDATA), asi que no
# es un requisito nuevo: solo cambia que ahora el fallo es explicito.
USER postgres
