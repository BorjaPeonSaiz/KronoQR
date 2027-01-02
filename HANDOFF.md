# HANDOFF

> **Resumido el 28-12-2026.** La versión larga está en `git show d60716c9:HANDOFF.md`; la anterior al 23-11-2026, en
> `git show 663221ee:HANDOFF.md`, y el diario de las primeras fases, en `git show 9b1593d:HANDOFF.md`. Máximo, 12 KB: estado y
> siguiente acción. Lo pendiente va a [docs/pendientes.md](docs/pendientes.md); las trampas, a
> [docs/trampas-entorno.md](docs/trampas-entorno.md); el porqué de las decisiones, a Engram.

## Estado y objetivo actual

> **PROYECTO EN PAUSA desde el 08-12-2026 por orden del propietario.** No se empieza nada (ni verificación, ni ciclo nuevo,
> ni PR de Dependabot) hasta nueva orden. Únicas excepciones, pedidas por el propietario el 01 y el 02-01-2027: sanear el
> Docker local, los arreglos #296, #297, #298 y #303, y el vídeo de demostración. `main` `0cc668c6`. PR abiertas el 02-01-2027, todas de
> Dependabot: #149, #290, #295, #299 y #300.

- **Última versión: 2.3.1**, publicada el 05-11-2026 (`main` `0bf869a4`, etiqueta `v2.3.1`), sin migraciones y con la CI manual
  completa en verde. La 2.3.0 salió el 04-11-2026 (PR #233, `bf36c298`). Lo recortado va a la 2.4.0.
- **Sin publicar en `main` tras la 2.3.1** (01-01-2027, sin migraciones):
  - #297 (`25d37d54`): phpredis fijado en la 6.3.0, 16 paquetes de Composer por avisos de seguridad y `RetentionTest` sin años a
    mano (fallaba desde el 1 de enero; el producto estaba bien).
  - #296 (`c3f30129`): `init: true` en `scheduler`; acumulaba unos 77 procesos zombis por hora.
  - #298 (`376df923`): los bloqueos del planificador se vacían al arrancar; una tarea cortada al parar podía quedarse sin correr
    hasta 24 h.
  - #303 (`0cc668c6`, solo CI): «⑧ Instalacion limpia» falla a veces con el puerto 443 ocupado en el runner, sin causa conocida.
    El paso A imprime ya qué proceso es: leerlo la próxima vez.
- **Objetivo al parar (orden del 05-11-2026):** llevar la 2.3.1 a la demo y cerrar la verificación final de la 2.3.0.
- **Verificación final de la 2.3.0:** pasos 1 a 4 de 14. Registros en
  `docs/verificacion/2.3.0-verificacion-final-tanda-{1,2,3}.md` (la 3 solo tiene la cabecera); método en
  [plan-verificacion.md](docs/verificacion/plan-verificacion.md). Van 56 hallazgos: 0 🔴, 8 🟠 y 51 sin destino, que reparte el
  propietario entre 2.3.x y 2.4.0. Quedan abiertos V23-1-DV-2 (2.4.0) y los intermitentes de «CI y pruebas». En el doc 07,
  Gestión de defectos baja de 2 a 1 si queda un hallazgo sin destino o se publicó con un 🔴/🟠 abierto: decidirlo en el cierre.
- **Demo `kronoqr.kodigolab.es`: deshabilitada** (04-12-2026); estaba en la 2.2.1. La gestiona el propietario. Sus datos de acceso
  y el vídeo del TFM no van nunca en el repositorio.
- **Material comercial fuera del repositorio** (23-11-2026): es público, y la guía comercial y las publicaciones son privadas.
- **Vídeo de demostración, hecho** (02-01-2027): demo completa de unos 6 minutos y tres verticales para redes. Solo en local
  (`../KronoQR-video/tools/demo`, excluido en `.git/info/exclude`; sin más copia). Los fallos vistos al grabar, en
  `docs/pendientes.md` (#302).
- **Local:** las tres SPA en `https://localhost/{admin,portal,kiosk}/`. La base no tiene licencia, así que la presencia en tiempo
  real con licencia no se ha probado en local. Tras el #298, `make build` antes de
  `make up`. `.env` con `BACKUP_DB_USERNAME=fichaje_backup` (rol de `03-backup-role.sh`).

**Decisiones vigentes de dependencias** (no volver a subirlas sin leer el motivo):

- `rector-laravel` se queda en la 2.5: la 2.7 trae un paquete abandonado que hace fallar `composer audit`.
- `vue-router` se queda en la 5.4 (propietario, 24-11-2026): la 5.5 escribe siempre en `sessionStorage` y choca con ADR-052.
- `endroid/qr-code` se queda en la 6.1: la 6.2 exige PHP 8.5. `config.platform.php` es 8.4.25.
- phpredis se queda en la 6.3.0 hasta subir antes el instalador de extensiones (#297; detalle en `docs/pendientes.md`).
- #149 (`vite-plugin-pwa` 2.0) espera a la tablet real. Comprobar si cierra la alerta de `serialize-javascript`.
- `America/Havana` está en `SITE_WALL_CLOCK_KNOWN_SKEW` mientras la base tz del runner vaya por delante de la de PostgreSQL.
- Dependabot agrupa las actualizaciones de seguridad en una PR por ecosistema (#279). Ni intervalo mensual ni menos PR abiertas.
- `vue-i18n` sigue en la 11.4.24: la PR de seguridad #280 se cerró sin integrar y no queda alerta.
- Alertas abiertas el 01-01-2027: 12, todas npm de desarrollo (`minimatch` ×6, `glob` ×3, `js-yaml`, `terser`,
  `serialize-javascript`); la de `js-yaml` es alta. Ninguna bloquea. Falta ver de qué dependencias directas cuelgan.

## Hoja de ruta para cerrar el proyecto sin tablet real (08-12-2026)

Pregunta del propietario: qué falta para acabar el proyecto sin probar la tablet de forma real. Queda fuera lo de `docs/pendientes.md` →
«Personas → Tablet real» y el bloque 31 (#149). El resto, por quién lo cierra (el detalle, en `docs/pendientes.md`):

1. **Código y CI (lo hace Claude):**
   - a) Verificación final de la 2.3.0, pasos 5 a 14, y el reparto de los 51 hallazgos sin destino (lo decide el propietario).
   - b) 2.4.0 sin el bloque 31: bloques 24 (entorno de desarrollo, medio), 26 (módulos por puertos y purga, medio-alto),
     27 (Rector bloqueante, ~227 ficheros, alto y mecánico), 28 (E2E real contra API y PostgreSQL, alto), 29 (copias fuera
     del runtime, medio) y 30 (red interna, medio); tareas 22.7, 23.1, 23.2 (V23-1-DV-2, el único 🟠), 33.1, 33.7,
     33.9-33.11, 33.13, 34.2; alias de `RenamedQueuedClasses`.
   - c) Unos 40 defectos y deudas de `docs/pendientes.md` (casi todos pequeños), más los
     8 restos de septiembre «por comprobar».
   - d) Publicar la 2.4.0 como versión de cierre.
2. **Decisiones del propietario:** `docs/pendientes.md` → «Decidir» (auditor y detalle de jornada con ADR, rol de
   `--acknowledge`, turnos que empiezan a medianoche, portal con incidencias/ausencias, credenciales para el responsable,
   códigos de recuperación del 2FA, RF-ID-08), `make fresh` de la BD de desarrollo y licencia de la demo.
3. **Terceros (no se cierra con código):** validación jurídica (asesoría y DPO), instalación limpia por una persona ajena,
   k6 en VPS de referencia y revisión externa RS-11.

**Orden propuesto:** verificación 2.3.0 y reparto → abrir ciclo 2.4.0 → defectos de 1c → bloques 24, 29, 30, 26, 28 → 27
(Rector) al final → publicar la 2.4.0. Con eso el producto queda cerrado en lo técnico; lo del punto 3 depende de personas.

## Siguiente acción

0. **Nada hasta nueva orden del propietario** (pausa del 08-12-2026). Al retomar, preguntarle por dónde empezar:
   verificación de la 2.3.0 (paso 5) o abrir ya la 2.4.0.
1. Si el propietario reactiva la demo: README §7.1, la fila «Probarlo» de la tabla «En 30 segundos», el punto «Producto instalable» y §8.
2. **Abrir ciclo** en `VERSION` e `infra/versions.txt` (`2.3.2 *` o `2.4.0 *`) **antes** de añadir cualquier migración.
3. Seguir la verificación final de la 2.3.0 desde el paso 5 (tanda 3) y llevar al propietario el reparto de los hallazgos sin
   destino. Otra versión, solo con orden expresa.

## Pendiente

Todo está en [docs/pendientes.md](docs/pendientes.md): lo aplazado a la 2.4.0, defectos y deudas por área, y lo que depende del
propietario o de terceros.

## Trampas del entorno

Están en [docs/trampas-entorno.md](docs/trampas-entorno.md). Las que más tiempo cuestan:

- Una sola base de pruebas (`fichaje_test`): nunca dos suites con base de datos a la vez.
- El bind mount de Windows pierde ficheros: toda cifra de cobertura, mutación o Deptrac se lee de la CI.
- `package-lock.json` solo se regenera desde Linux y sin `node_modules`.

## Método de trabajo acordado

- **Una rama por bloque o tarea desde `origin/main`** recién actualizado (nada de ramas apiladas), commits convencionales, CI
  manual completa en verde (⑧, ⑧b, cobertura y mutación), revisiones de `revisor-codigo` y `seguridad-cumplimiento` (no escriben),
  PR y **merge commit** (nunca squash: el CHANGELOG sale de los commits y no se edita a mano). Lo integra quien ejecuta el bloque
  si la CI está en verde; integrado y con la CI de `main` en verde, se empieza el siguiente sin preguntar.
- `gh pr merge N --merge` siempre sola; `git push` y `gh workflow run` cada uno en su orden, sin encadenar (el clasificador
  deniega lo encadenado).
- Casillas del plan: las tareas ✅ en el PR del bloque; el título del bloque, en el primer commit del bloque siguiente.
- Cada bloque que cambie algo visible para el hotel añade su párrafo a `docs/cliente/operacion.md` §11 (es/en). Una versión menor
  obliga a regenerar las capturas (`npm run docs:screenshots`); una de parche, no.
- **Publicar:** etiqueta → `ci.yml` → `release.yml`; **nunca empujar etiquetas antiguas con `release.yml` activo** (ejecuta el
  `release.yml` del commit etiquetado, sin la guarda de ADR-053). `load-test.yml` no se dispara con una versión de parche: lanzarlo
  a mano. Detalle en Engram («publicar una versión»).
- Varios agentes en paralelo: el que toque web-kit avisa; la matriz de trazabilidad la regenera quien coordina, al final.
- **Engram** guarda el porqué y el detalle (reparto en `CLAUDE.md`); este fichero manda. Al cerrar tarea o sesión: primero
  `HANDOFF.md`, luego `mem_session_summary`.

## Histórico condensado

- **Agosto-septiembre 2026:** fases 1, 2, 3 y 5 cerradas; v1.0.0 → v2.1.0 (ADR-040: un centro por instalación). Diario en
  `git show 9b1593d:HANDOFF.md`.
- **Octubre-noviembre 2026:** verificación de la 2.1.0 (NO-GO) y correcciones por bloques → 2.2.0 (09-10), 2.2.1 (17-10),
  2.3.0 (04-11) y 2.3.1 (05-11). Detalle en `CHANGELOG.md`, en las PR y en `git show 663221ee:HANDOFF.md`.
- Los registros de verificación de la 2.1.0 a la 2.2.1 viven en la etiqueta `v2.3.1` (índice en `docs/verificacion/README.md`).
