# Pendientes

Lista completa de lo pendiente. Estaba en `HANDOFF.md` y se movió aquí, sin cambios, el 28-12-2026. `HANDOFF.md` lleva solo el
estado y la siguiente acción. Quien resuelva una entrada la borra en el mismo PR.

## 2.4.0: lo aplazado del plan de la 2.3.0

Los bloques ⏭️ **24** (entorno de desarrollo), **26** (módulos por puertos y purga con puerto), **27** (Rector bloqueante: hoy
informativo, ~227 ficheros en rojo), **28** (E2E real contra la API y PostgreSQL), **29** (copias fuera del runtime), **30** (red
interna endurecida) y **31** (`vite-plugin-pwa` 2.0, tras la tablet), más las tareas 22.7, 23.1 (resto: `aggregate.test.js` en la
CI, una sola IP con NAT, `INSTANCES` igual en `Makefile` y `run.sh`, margen de RNF-P-08), 23.2, 33.1, 33.7, 33.9, 33.10, 33.11
(resto: plazo propio de `absences`, Reverb `allowed_origins` desde `APP_URL`, filtro del SVG), 33.13 y 34.2. Detalle y motivo en
[docs/verificacion/2.3.0-plan-correcciones.md](verificacion/2.3.0-plan-correcciones.md) («Recorte del 28-10-2026» y «Fuera de
la 2.3.0, con motivo»). También en la 2.4.0: retirar los alias de `RenamedQueuedClasses` (`RenamedQueuedClassesRetirementTest`
lo obliga) y la incidencia del fichaje anterior al alta.

## Código (backend)

- **Emisor de licencias:** `parseOptions()` de `tools/license-issuer/issue.php` se queda con la última aparición de una opción
  repetida (`--features=all --features=a,b`) sin avisar; debe rechazarse antes de firmar. Le costó al propietario una licencia de
  la demo con 3 funcionalidades.
- **`compliance:reconcile-work-record --days`** convierte con `(int)` sin validar (`ReconcileWorkRecordCommand.php:425`);
  `--acknowledge` y `--responsible` ya usan `ctype_digit`. Falta también la prueba de integración con un id de revisión en cadena.
- **`InstallationSiteMissing`** se lanza con `new` sin mensaje en `ReadIncidentBoard.php:86`, `ReadComplianceSummary`,
  `ReadLivePresence`, `ConfirmPairing`, `GeneratePeriodReport`, `ReadAdoptionReport`, `SendWeeklySummaries`,
  `PayrollExportController` y `ConfigurablePayrollDocumentWriter`: el 409 sale con `detail: ""` y se registra como ERROR. Arreglo:
  `::make()` en todos y `dontReport`. Cambia comportamiento.
- **Log `workforce.employees_imported`** (`EmployeeImportController.php:58`) no cuenta `rehire`; el asiento `employee.imported` sí.
- **Código muerto** en `WorkRecordReconciliation::auditPurgedAlongTheYear` (`:286-291`): la expresión admite el 2 de enero pero
  `daysApart <= 1` nunca lo deja pasar (`$daysApart >= 0` es mutante equivalente).
- **Readmisión (bloque 25):** el plan de la importación de ausencias no comprueba el periodo (una fila con solape parcial sale
  `create` y se salta al aplicar); corregir un cese anterior no mueve el `valid_to` del contrato cerrado al readmitir.
- **PIN de una persona suspendida** sigue como `rejected_unknown` (toca el verificador de PIN y el CHECK de ADR-043); carrera de
  microsegundos suspensión/resolución en `RegisterScanHandler::process`.
- **Funciones guarda:** solo `incidents_guard_transition` se vigila por huella; las demás (`shift_entries_guard_*`,
  `incidents_guard_insert`, `zz_sites_guard_timezone`, `*_guard_anonymized*`, las `SECURITY DEFINER`) solo por existencia: un
  `CREATE OR REPLACE` que las vacíe pasa. `incident_context_differs_from_audit` en ADR-057 §4: residuo aceptado, diseño en el ADR.
- **Conciliación:** no detecta una ficha minimizada sin su asiento ni al revés. No hay orden que corte solo los tokens antiguos
  (el `fix` de `access.tokens_without_expiry` remite a `identity:reset-password`).
- **Sesiones:** la baja y los restablecimientos revocan tokens pero no cortan una conexión Reverb abierta (ADR-051, residuo 6).
- `system.updated` no anota si `update.sh` reparó privilegios (`SystemEventPayload` tiene lista cerrada de claves).
- `make seed` tarda ~90 s porque la semilla escribe asientos uno a uno bajo el candado; bajarlo exige asientos en bloque en
  `DatabaseAuditTrail`.
- El 409 de `POST /setup/administrator` (segundo admin) no deja señal; registrarlo sin PII.
- Un fallo de Chromium en la hoja de instrucciones o en la impresión de tarjetas sale como 500 (`Reporting` da 503).
- `EntryDoesNotContinueWorkDay::$concernsNextEntry` y `CorrectionWouldChangeWorkDate::$byVoiding`: o el panel los usa o se quitan.
- `UpdateDepartmentRequest` comprueba `accounts:*` con un `tokenCan()` a mano (lo limpio: puerto `ManagementActor::tokenGrants()`).
- Unos 25 docblocks citan ADR-027 donde quieren decir ADR-010; ~200 líneas de `lang/es` (console, data-export, doctor…) sin tildes
  (algunas las citan pruebas o scripts: cambiarlas a la vez).
- FK `SET NULL`/`CASCADE` sin índice a propósito (`*_by_user_id`, `employees.department_id`…): revisar si alguna empieza a
  borrarse en lote.
- **Por comprobar si siguen abiertos** (restos de septiembre que el recorte del 23-11-2026 no pudo verificar; detalle en
  `git show 663221ee:HANDOFF.md`): pausa sin vuelta sin incidencia (3.5); elemento de lote con 503 `ClockOutBeforeClockIn`
  que se reintentaría siempre (3.6, quizá resuelto por ADR-061); semana de resumen semanal fallida que no se recupera sola
  (3.12); índice parcial de `scan_events(occurred_at)` (3.11); señales de `update.sh` durante su propia vuelta atrás;
  R3-CH-03 (500 frente a 503 con Redis caído); `LOG_RETENTION_HOURS` en `product:doctor`; alcance `manager_user_uuid` del
  responsable.
- Sin la línea `QR_SIGNING_KEY_PREVIOUS_ID=` en el `.env` (borrada, no vacía), imprimir una tarjeta responde 500 en vez de tratarla
  como «sin clave anterior»: `config()` exige cadena. El instalador la escribe vacía (visto el 02-01-2027).

## Contrato y documentación

- `docs/api/openapi.yaml` cita «bloque N» en 4 descripciones (líneas ~361, 12543, 20374, 24029; llegan a los `schema.d.ts`).
- El docblock de `Attendance/Domain/Event/EmployeeClockedOut.php:24` dice «6 h 0 min» (deben ser dos cifras). Cambiar solo un
  comentario de `Domain/` tumba `mutate-changed` (0 mutantes): va con el primer cambio con lógica probada en esa clase.
- Quedan ids de verificación en dos cadenas `message`/`reason` de los `eslint.config.js`.
- Unas noventa operaciones con cuerpo declaran el 415 de D6 pero no su 400 (`UnreadableBody`). Para notas de versión: el 400 del
  quiosco y de `me/login` puede llegar como `bad-request` sin `errors`.
- `PrintCredentialBatchRequest` dice «solo el centro, y es opcional» pero declara `properties: {}`.
- Cabeceras de descarga sin unificar (`X-Kronoqr-Report-Rows` frente a `X-Kronoqr-Export-Rows`); el 503 de mantenimiento no se
  enumera por endpoint.
- Doc 02: párrafo duplicado y corrupto sobre la mutación nocturna cerca de la antigua línea ~946 (comprobar tras la limpieza).
- Techo del formato PDF sin fijar (`docs/verificacion/verificacion-manual.md`).

## Frontend

- `PairingView` del quiosco no usa `useLocalePolicy()`; desvincular no vacía la cola (regla 19).
- `@axe-core/playwright` y `@playwright/test` resuelven en web-kit por el `node_modules` raíz: declararlos en
  `packages/web-kit/package.json` como dependencias de desarrollo.
- Los tres `tsconfig.json` usan `baseUrl`, que TypeScript 7 retira: quitarlo y pasar `vue-tsc`.
- `sanitizeContext` y el búfer de errores están duplicados en `web-kit/clientErrors.ts` y `frontend-kiosk/.../errorReporter.ts`.
- ~50 botones primarios sueltos del panel a `BaseButton`; idiomas en trozos también en el portal (como 14.6 en el panel).
- axe del quiosco solo en inglés; sin dobles para las incidencias `discarded_scan`/`scan_before_revocation`.
- Una tarjeta que ZXing nunca decodifica deja el quiosco en `scan-idle` en silencio (candidato a aviso pasivo «usa tu PIN»).
- Tras usar «Pausa», el aviso «Pausa desarmada.» se queda en la pantalla de espera para quien venga después y encoge el recuadro
  del lector (`useBreakIntent.ts`; visto el 02-01-2027 al grabar la demostración).
- **Vistos el 02-01-2027 al grabar la demostración** (sin corregir):
  - Informe por periodo del panel: la rejilla mide como mínimo 93,25 rem (1492 px; `PeriodReportTable.vue:90-123`) y `main` no pasa
    de `max-w-6xl` (1120 px útiles; `AppShellView.vue:255`). Las últimas columnas quedan fuera también en Full HD y solo se llega a
    ellas desplazando la tabla.
  - Detalle de una incidencia de turno sin cerrar: salen `open_minutes` y `threshold_minutes` en bruto. `incidentContext.ts` no los
    traduce a propósito, porque el contrato no confirma la pareja: empezar por `IncidentContext` en `openapi.yaml`. De paso, el
    contrato dice `skew_seconds` y el servidor envía `clock_skew_seconds` y `threshold_seconds`
    (`DetectAttendanceAnomalies.php:483`).
  - Presencia e Incidencias: `truncate` corta textos aunque sobre sitio en la pantalla, y sin `title` no se pueden leer enteros
    (`PresenceTable.vue:177-198`, `IncidentTable.vue:132-184`).
  - En un móvil, las tablas del panel y la de tramos del portal se cortan por la derecha y hay que desplazarlas de lado.
  - ZXing leyó el QR de 1 de 12 tarjetas solo con la tarjeta girada hacia un lado (cámara simulada, de −6° a +6°). Con la mano en
    movimiento acaba leyéndolo. Repetir con la tablet y una tarjeta impresa antes de tocar nada.

## CI y pruebas

- **Intermitentes y abiertos:** `AppShellView.spec.ts` y `roleCatalog.spec.ts` del panel (1 de 6 con la máquina cargada);
  `AdministratorStep.spec.ts` en local (importación dinámica del QR); escenario J de ⑧ (traza en `salida-j.trace`); volumen del
  informe por periodo bajo xdebug; V23-1-QA-2 y V23-2-KI-2.
- **Puerto 443 ocupado en el runner de ⑧:** el escenario A falla a veces (#300 y #302) porque ya hay algo escuchando, y no es
  nuestro. El paso imprime quién lo ocupa: leerlo la próxima vez que falle y corregir la causa.
- **Prueba del PIN de ⑧b:** incidencia sin abrir (la herramienta deniega crearlas; detalle en `0b0f161d`). Tampoco se abrieron
  las del 502 de `release.yml` ni la de la fórmula del simulacro (corregida en #243).
- **`TagScanner`:** un `tag:` comentado en Playwright y `foo()->group()` dentro de una prueba aún cuentan como cobertura.
- **Mutación:** vivos en `WorkDay::gapAt` (`WorkDay.php:1078`) y `:1175`. La nocturna por módulo (5 partes + `mutation-total`)
  aún no se ha visto en una noche real: mirar la duración de cada parte; si una pasa de 60 min, partirla.
- **Rendimiento del panel:** la «primera fila» de `perf-large-tables` pasa a `expect` tras dos nocturnas de `main` con margen;
  confirmar que el `::warning` de tablas grandes llega al resumen; `perf-live-presence` no es en frío del todo.
- **Pruebas que faltan:** exportación legal a una FIFO o `/dev/stdout`; carrera real panel/consola y baja concurrente con la
  cadena tomada en otro proceso (hoy dobles); 409 de dos correcciones simultáneas del mismo tramo; dos «Emitir el PIN»
  simultáneos; E2E de cancelar una exportación; E2E de licencia caducada (regla dura 15); E2E de la importación con readmisión y
  mutación de `Absence::fallsWithin`/`rehireDigest`; camino `popen` de `ContainerLogChannel`; V6-BE-4 (ramas de esquema que
  ninguna prueba produce).
- `PinScanTest.php:266`: aserción de tiempo constante que no puede fallar. `ClockTampering` no ve `Pest\Laravel\mock()` ni
  `swap`; `WallClockAssertionsTest` no prohíbe `toBeLessThan` en el fichero que avisa.
- `make alerts-drill`: si Prometheus no contesta, `disparadas_en_prometheus` sale vacío en silencio. `GuideMetricsHavePanelTest`:
  22 series sin panel (trinquete). `kronoqr_backup_*_offsite` sin alerta.
- `GeneratedFilesInventoryTest` falla si corre en el mismo proceso que Feature; la suite Integration completa en local se aborta
  por memoria (256 MB) en `Row.php`.
- Valorar sacar Rector de ① (tope subido de 6 a 10 min en #220).
- **phpredis fijado en la 6.3.0** (#297): la 6.4.0 no compila con el `php-extension-installer` fijado por digest. Subir primero el
  instalador a la 2.13.3 o posterior y después phpredis, en `infra/docker/php/Dockerfile`. El `sed` del paso «Construir las
  imagenes de la version anterior» de `gates.yml` fija lo mismo en los árboles antiguos: retirarlo cuando la versión de partida
  de ⑧b ya lo traiga.
- Ventana de 503 de una actualización sin medir con una base con volumen (V6-DV-9); `--mode pitr` del simulacro no verifica la
  cadena; `limit_conn` de la VLAN del quiosco diferido (R3-DV-05); imágenes de observabilidad por versión, sin digest.

## Entorno local y demo

- Demo: recrear Loki para que use `retention-guard`.
- Las pruebas dejan cientos de `/tmp/kq-doctor-am-*` en `kronoqr-app`: buscar qué prueba no los borra.
- La BD de desarrollo `fichaje` arrastra ~19 700 `entry_without_audit` de la semilla antigua (`make fresh` + `make seed`, borra
  datos; decisión del propietario).
- El host tiene `frontend-admin/node_modules` desfasado (5 pruebas de virtualización fallan solo ahí): `npm ci` en el host.

## Personas, hardware y decisiones del propietario

- **Validación jurídica (asesoría y DPO del cliente),** guion en `docs/cliente/preguntas-asesoria.md`: plazos de
  `employment_contracts`, `absences` y de la ficha (ADR-060, A-17); cuasi-identificadores residuales y plazos de minimización;
  log técnico con `employee_uuid` en Loki 90 días (A-4); avisos de privacidad del portal y del quiosco; motivo libre de las
  correcciones; retención de periodos de un readmitido y atribución de fichajes rechazados tras la baja.
- **Tablet real:** resistencia de 12 h (`alta-nuevo-quiosco.md` §4.5) y primer fichaje en frío; enfoque y `getSettings()`
  (`focusMode`, `zoom`, `backgroundBlur`); logotipo tras recarga sin red desde la caché del SW; TalkBack y guantes; aviso de
  privacidad largo; `registration.update()` real; tarjeta impresa con nombre largo. Después, bloque 31 (#149).
- **Instalación limpia y los cuatro recorridos de las guías por una persona ajena**, solo con la documentación.
- **k6 en hardware de referencia:** VPS de 4 vCPU / 8 GB unas horas, instalar desde el paquete y
  `make load-test INSTANCES=10 DURATION=120s` (RNF-P-06 absoluto; nunca contra la demo: k6 se niega en `APP_ENV=production`).
- **Revisión externa RS-11:** informe interno y paquete del revisor listos; falta el tercero.
- **Decidir:** si el auditor lee el detalle de jornada y la presencia en vivo (contradice doc 05 §3.4, exige ADR); si
  `--acknowledge` de la conciliación exige rol (hoy cualquier cuenta de gestión, D7); señal persistente de «tarjeta entregada y
  PIN sin emitir»; asiento nominal por fila en el listado de ausencias (`sick_leave`); portal con incidencias o ausencias,
  credenciales visibles para el responsable, códigos de recuperación del 2FA, RF-ID-08 con el portal en internet.
- **Decidir, visto al grabar la demostración** (hoy el código hace lo que dice la especificación):
  - Un fichaje sin conexión que llega más de 15 min tarde abre una incidencia «Desfase de reloj» aunque el reloj vaya bien: el
    desfase se mide como recepción menos hora del fichaje. RN-15 pide esa revisión; lo confuso es el nombre. Opciones: un tipo o un
    texto propio para «llegó tarde de la cola».
  - Con conexión, la tarjeta enseña «Fichaje registrado. Pendiente de validar» hasta que contesta el servidor (alrededor de 1 s en
    el entorno de grabación). Con una tarjeta retirada, ese mensaje precede al rechazo. El PIN ya enseña «Comprobando…» por ese
    motivo (`scanOutcome.ts:10-16`): valorar lo mismo para la tarjeta cuando hay red, sin bloquear nunca (regla dura 19).
- **Decidir: turnos que empiezan a medianoche** (planteado el 02-01-2027; hoy el código cumple RN-05 y ADR-006). Quien entra de
  0:00 a 8:00 y ficha a las 23:45 queda con el turno entero en el día anterior. Si esa persona ficha unos días antes y otros
  después de medianoche, un día suma dos turnos (incidencia falsa de RN-11 por pasar de 9 h) y otro sale sin actividad; a fin de
  mes, el turno cuenta en el mes que acaba. El total de horas es correcto. Corregir la entrada a las 0:00 falsearía el registro.
  Opciones:
  - Margen configurable antes de medianoche, desactivado de serie: un fichaje desde, por ejemplo, las 23:30 cuenta para el día
    siguiente y conserva su hora real. Es la recomendada. Contra: también movería un turno que empiece de verdad a las 23:30.
    Exige un ADR que cambie el ADR-006 y la validación de la asesoría laboral.
  - Cuadrantes de turnos (Fase 4): la solución completa y mucho más cara.
- **Licencia de la demo:** reemitirla con solo `--features=all`.
- Ver un correo real del producto en un cliente de correo.
- **Engram:** falta `"permissions": {"allow": ["mcp__engram"]}` en `~/.claude/settings.json` (comprobado el 23-11: no está).
- Vigilancia normativa: semestral y antes de cada versión mayor (`docs/runbooks/vigilancia-normativa.md`).
