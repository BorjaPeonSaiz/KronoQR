# Trampas del entorno

Leer la sección que toque antes de operar. Estaba en `HANDOFF.md` y se movió aquí, sin cambios, el 28-12-2026.

## Base de datos y suites de backend

- **Una sola BD de pruebas (`fichaje_test`) en el contenedor `app`:** dos suites con BD a la vez se pisan (`migrate:fresh` por
  proceso; fallos falsos «relation … does not exist»). Con varios agentes, oleadas: primero Architecture/Unit/`node --test`,
  después uno solo con Feature/Integration. `MigrationsRoundTripTest` (todas las migraciones, `CommittedDatabase`) jamás en
  paralelo. La mutación de Unit sí puede ir en paralelo; `make mutate MUTATE_PATHS="a.php,b.php"` la acota.
- `fichaje_test` puede guardar funciones antiguas que `migrate:fresh` no borra: borrarlas a mano si sale «Restos tras deshacer».
- `php artisan test --filter=X` no encuentra Architecture sin `--testsuite=Architecture`.
- **Con `failOnWarning`, un aviso PHP al cargar un fichero de pruebas deja la suite en 1 sin que Pest imprima nada.**
  Diagnóstico: `--log-events-text /tmp/e.txt` y `grep "Triggered PHP Warning"`. Causa típica: `const` global repetida entre
  ficheros (prefijo por fichero, `TestGlobalConstantsTest`).
- **Reloj fijo + token Sanctum:** en Feature, Integration y Contract el reloj se detiene con `FrozenTime::at('…')` (fija `Clock`
  y Carbon a la vez; `FrozenTimeTest` lo vigila). `audit_log` está particionado por año. Si `main` pasa a rojo sin commits, mirar
  primero fechas fijas.
- Pruebas de plan con `CommittedDatabase` + `QueryPlans::analyze()`; una CTE recursiva se estima a ciegas; un índice de expresión
  exige el `ORDER BY` textual; `SET LOCAL` fuera de transacción solo avisa. `CommittedDatabase` restaura los catálogos de
  producto (no escribir `afterEach` para eso).
- Un proveedor `scoped()` (`OperationalSettingsProvider`) memoriza por petición: `app()->forgetScopedInstances()` al cambiar ajuste.
- Pest: `toContain($x, $mensaje)` trata el mensaje como otro elemento; PHPStan 9 rechaza `(int) $mixed` (usar el query builder).
  `Request::create()` añade `Accept-Language: en-us` (el helper `Api` lo anula).
- Tocar una excepción de `Domain/` la mete en `mutate-changed`: necesita pruebas de clave, parámetros y mensaje
  (`Tests\Support\Shared\RejectionTranslations`). Un cambio solo de comentario en `Domain/` da 0 mutantes y tumba la puerta.
  `AggregateBoundaryTest` lee comentarios (citar `ShiftEntry::nextVersion()` cuenta como llamada).
- Mutación en `--parallel`: un `use DateTimeImmutable;` en un fichero de prueba sin namespace rompe el arranque de los hijos.
- Alpine/musl: no existe `GLOB_BRACE`. `Finder::contains()` une varias llamadas con O. Hook de Pint activo: el fichero se
  reformatea al guardar, y un `use` añadido en un Edit anterior al que lo usa desaparece.
- La migración `2026_08_30_100100_grant_read_ability.php` tiene nombre corto a propósito (Larastan).
- Ante un fallo «inesperado», comparar `.env` local con `.env.example`; `composer install` en el contenedor si `vendor` local
  difiere del lock (`RuntimeEnvironmentTest` lo destapa).

## Windows, Docker Desktop y bind mount

- **El bind mount pierde ficheros al recorrer directorios** (`tests/Feature` y `backend/app/`). `phpunit.xml` va por
  subdirectorio y `TestDiscoveryTest` exige declarar cada directorio nuevo de `tests/Feature`; `SourceDiscoveryTest` sale en
  rojo en local a propósito. Cobertura, mutación y Deptrac locales mienten: **toda cifra se lee de la CI**, o se mide en una copia
  dentro del contenedor (`rm -rf /tmp/kq && cp -a . /tmp/kq && cd /tmp/kq && …`, Deptrac con `--no-cache`).
- `make test-unit` en local supera el techo de 6 s por el bind mount; leer el tiempo de la CI, no subir el techo.
- `make trivy-fs` no termina sobre NTFS: vale la CI (a mano: `--timeout 40m` y saltar `backend/storage`, `.claude`,
  `backend/.deptrac.cache`). Las pruebas de `chmod` solo valen dentro del contenedor.
- **`docs/` va `:ro` en `app`:** la matriz se regenera con `make traceability` (~10 min con los E2E, sin agentes activos). El
  fichero está a 0 bytes mientras corre: no hacer `git checkout --` sobre él; comprobar tamaño (~900 KB) antes del commit.
  `TraceabilityMatrixFreshnessTest` falla hasta regenerar. Desde un worktree, `make traceability` lee el checkout principal.
- **`Makefile` bloqueado** («Device or resource busy», «unable to unlink»): un `make.exe` huérfano o la extensión Makefile Tools
  de VS Code. Matar por PID con `Stop-Process` o recargar VS Code; mientras, trabajar en un worktree o
  `git show rev:Makefile > Makefile`.
- Un agente que corre cobertura con ruta de Windows deja `backend/C：/…` (U+F03A): `rm -rf "$(printf 'backend/C\357\200\272')"`
  antes de `git add`. Hay un directorio `C:` sin seguimiento en `backend/` con restos antiguos. Añadir siempre rutas explícitas.
- **Redis local con AOF corrupto** tras apagar o suspender el portátil con Docker en marcha (la última, el 29-12-2026, al
  suspender): antes, `make down` o `docker compose -f infra/compose.dev.yaml stop`; reparar con `redis-check-aof --fix` como
  indica `doctor.sh`.
- PHPStan en `kronoqr-app` da 10 falsos `argument.unknownDefaultValue` por el bind mount; en una copia dentro del contenedor, 0.
  Copiar también `vendor`: con `vendor` enlazado simbólicamente, Pest no vale.
- `main` local se queda atrás: actualizarlo antes de cambiar a él (llegó a ir 1 044 commits atrasado).
- La webcam del portátil no vale para juzgar el enfoque (Windows Studio Effects recorta y desenfoca; sin autoenfoque: 30-50 cm).
- `node-exporter` en Docker Desktop sin `rslave`; `EspacioEnDiscoBajo` y `MetricasDelAnfitrionAusentes` solo en Linux.
  `docker compose -f infra/compose.prod.yaml config` exige un `.env` junto al compose (copiarlo y borrarlo).
- Los contenedores `node-*` son Alpine/musl: Chromium de Playwright no arranca; los E2E van en la CI (job ⑦) o en el host
  (`npm --prefix frontend-x run test:e2e`; navegadores en `~/AppData/Local/ms-playwright`, binario en el `node_modules` raíz).
  Si `npm ci` de los `node-*` queda a medias: `docker volume rm` de los cinco `node-modules-*` y `make up`.
- `node --test load-tests/k6/` falla en Windows: pasar la ruta del fichero.
- **Carga en local:** los 429 salen de `limit_conn`, no de `limit_req`; el veredicto solo vale en el runner o en Linux. El runner
  de GitHub no alcanza RNF-P-06: allí RNF-P-02/06/08 se juzgan contra `baseline.json` (mediana de tres pasadas; rehacer con
  `baseline.js`).

## npm y lock

- **`package-lock.json` solo desde Linux y sin `node_modules`** (`node:24-alpine`, `npm install --package-lock-only
  --ignore-scripts` sobre una copia con solo manifiestos): `npm install` en Windows pierde los binarios nativos de
  `@tailwindcss/oxide` y rompe la imagen de nginx (guarda en `QualityGatesTest`). Avisos nuevos de `npm audit`: `overrides` en el
  `package.json` raíz y `npm audit fix --package-lock-only` igual. `npm audit` bloquea solo producción (`--omit=dev`).
- Una PR de Dependabot de npm integrada mientras otra rama lleva el lock regenerado deja conflicto: tomar los manifiestos de
  `main`, reaplicar y regenerar. Integrar o aplazar las de npm antes de abrir una rama que toque el lock.
- `npm ci` de otro agente reinstala `node_modules` y tumba cualquier `vitest`/`playwright` en vuelo.
- `packages/web-kit` no compila `.vue` en Vitest (a propósito). Vitest corre en `node` por defecto: las specs con DOM llevan
  `// @vitest-environment jsdom`, y un `[Vue warn]` hace fallar la prueba.
- `wrapper.find()` de `@vue/test-utils` nunca es falsy (usar `.exists()`). Con `page.clock`, un `throw` en `setTimeout` no da
  evento `error` (usar `dispatchEvent(new ErrorEvent(…))`), `install()` no pausa el reloj y la cámara falsa no pasa por él.

## Shell, git y herramientas

- **`sh` de la CI es `dash`:** `#!/bin/sh` sin `pipefail` ni `$'\n\t'` (`set -eu`, `IFS="$(printf …)"`); probar con
  `docker run debian:stable-slim sh …`. Una biblioteca nueva en `infra/scripts/lib/` lleva `set -euo pipefail` e `IFS=$'\n\t'`
  (`make sh-lint`), y ese `IFS` anula la división por espacios (`read a b` necesita `IFS=' '` local).
- **`cmd | grep -q` bajo `pipefail` responde NO cuando es SÍ** (EPIPE del productor): «¿existe el comando?» con
  `kq_app_knows_command`, nunca con tubería ni `2>/dev/null`. Nada de tuberías que corten a su productor con `trap ERR`. El
  `printf` de bash no admite posicionales.
- **Herramienta Bash:** el heredoc con comillas simples falla y se come las barras invertidas; textos largos con Write y empalme
  con perl. `perl -0pi` debe leer con `<:raw` (con `:encoding(UTF-8)` recodifica el fichero entero); en `s{}{}` sin `/e`,
  `` $` ``, `$&` y `$'` se interpolan: escapar y comprobar `git diff --stat`. Sin python en la máquina.
- Un commit cuyo mensaje empieza por `#` queda vacío al reaplicarlo en un rebase (`git -c core.commentChar=';'`).
- Ficheros sacados con `docker cp` bajo `sudo` son de root; `cp -a` sobre un directorio ya instalado falla (`certs/`, `branding/`
  de root). Una referencia por digest no deja la etiqueta local: `docker tag` aparte. `install.sh` deja `paquete/.env` en
  `root:root 0600`; `grafana/k6` corre con uid 12345.

## CI y GitHub

- **La CI cancela la ejecución en curso de la misma rama con cada push:** la CI manual (`gh workflow run ci.yml --ref rama`, la
  única que corre ⑧b fuera de `main`) se lanza después del último push y no se empuja nada más hasta que termine.
- Un `workflow_dispatch` nuevo no se lanza desde una rama hasta que existe en `main`. `upload-artifact` v4 excluye directorios
  ocultos salvo `include-hidden-files: true`. El log de un job: `gh api …/actions/jobs/{id}/logs`.
- **Protección de `main`:** 20 comprobaciones obligatorias con `strict` (⑧, ⑧b y cobertura en `gates.yml`); renombrar un job
  obliga a actualizar la protección o las PR quedan bloqueadas.
- Una PR de Dependabot de imágenes necesita CI manual completa antes de integrar (la del PR no corre ⑧; Loki 3.7.8 sin `/bin/sh`
  rompió ⑧).
- Tocar `dependabot.yml` dispara al integrarse una pasada de todos los ecosistemas (llega la tanda del lunes ese mismo día).
  Con `strict`, cada merge deja atrás las demás PR: `gh pr update-branch` y su CI, una a una; si choca el lock, `@dependabot rebase`.
- ⑧b puede caer al instalar la versión anterior por el límite anónimo de Docker Hub (`toomanyrequests`, salida 4 con vuelta
  atrás): no es del cambio; `gh run rerun <run> --failed`.
- gitleaks marca cualquier literal `NOMBRE_KEY=valor`, también en pruebas: afirmar el valor sin el nombre delante.
- Al tocar `docs/api/openapi.yaml`, regenerar los **tres** clientes (`npm run api:generate` en cada SPA).
- Una clave nueva de `installation_settings` va en cinco sitios (`SettingKey`, `propertyNames` de `UpdateSettingsRequest`,
  `SettingsSurface::SCREENS`, pantalla del panel, `configuracion.md` ES/EN y `.env.example`).
- Una serie `.prom` nueva va en `textfileSeries()` de `MetricsCatalogueTest` y en doc 02 §8.2. Toda variable nueva del `.env` que
  no sea de la app va en EXCLUIDAS de `assert-runtime-env.sh` y en `RuntimeEnvironmentTest`.
- Las alertas sobre contadores de Redis que nacen en 1 usan las reglas de grabación de `api.yml`. `promtool` fija el reloj en
  1970. `prometheus.yml` es plantilla (`.template` + `render-config.sh`). Ningún contenedor de terceros recibe `env_file: .env`.
- `check-package-links.sh` rompe ⑧ si un documento que viaja enlaza `../../infra`, `.github` o los runbooks internos
  (`fallo-de-ci.md`, `triaje-hallazgos-seguridad.md`). La hoja del empleado vive en `lang/*/instructions-sheet.php`.
- Ninguna prueba arranca Chromium salvo las de maquetación: inyectar `FakeCardRenderer` y `FakeInstructionsSheetRenderer`.

## Dominio y base de datos

- `shift_entries_no_overlap` cruza jornadas y `WorkDay` solo ve la suya: en la apertura, preguntar por empleado
  (`closedEntryEndingAfter`). Una detección nocturna de hechos que llegan tarde acota por `recorded_at`.
- **Orden de candados:** primero el consultivo de la cadena, después la fila de `daily_totals`
  (`SerializedLedgerWrite::withChainLock`), o hay abrazo mortal con el fichaje.
- Una regla de continuación de estado necesita una cota temporal del perfil; una marca derivada de `scan_events` sigue la cadena
  de versiones de RN-13. Una regla suspendida deja su emisión sin ejercitar: fijar al menos la fábrica del hallazgo.
- Los *triggers* de `shift_entries` e `incidents` frenan también al propietario: escribir a mano exige desactivarlos en la misma
  transacción (runbook `discrepancia-registro-auditoria.md` §3.2). La cadena de auditoría no autentica a quien escribe (aceptado).
- `QRCodeWriter.encode(…, 0, 0)` devuelve la matriz con zona tranquila; el 25 % del nivel Q es redundancia, no tolerancia.
- Un script de datos sintéticos decide la pertenencia por lo que crea él mismo, nunca por convención de nombre.
