<?php

declare(strict_types=1);

use App\Support\Scheduling\LogScheduledCommandFailure;
use App\Support\Scheduling\ScheduledTaskOutput;
use App\Support\Scheduling\SchedulerHeartbeat;
use App\Support\Scheduling\SchedulerLocks;
use Illuminate\Support\Facades\Schedule;

/*
 * Comandos de consola con cierre. Los comandos del producto —reconciliacion
 * nocturna, deteccion de incidencias, retencion, copias— se declaran como
 * clases con firma explicita (doc 02 §3.5) en el modulo que les corresponde,
 * no aqui.
 *
 * Lo que si vive aqui es CUANDO se ejecutan.
 *
 * QUE PASA CUANDO UNA DE ESTAS TAREAS TERMINA EN ROJO (tarea 3.2, paso 9).
 * Casi todas llevan `runInBackground()`, y eso cambia el desenlace de un codigo
 * de salida distinto de cero: `ScheduleRunCommand` solo lo convierte en
 * excepcion para las tareas en PRIMER PLANO, asi que en segundo plano no hay
 * excepcion, no se despacha `ScheduledTaskFailed` y no queda fila en
 * `error_events`. El codigo llega por `schedule:finish`, que llama a
 * `Event::finish()`, y ahi si se ejecutan los callbacks de `onFailure()`. Las
 * tres tareas cuyo codigo de salida significa algo —reconciliacion, deteccion de
 * incidencias y propuesta de purga— encadenan por eso
 * `LogScheduledCommandFailure`, que deja `scheduler.command_failed` con el
 * nombre de la tarea y su codigo, NUNCA su salida (regla dura 21: la de la
 * retencion son recuentos del registro horario del cliente).
 *
 * ADONDE VA LA SALIDA DE UNA TAREA (V4-BE-1, RNF-D-02). Por
 * defecto Laravel la tira a `/dev/null`, y no solo en segundo plano: tambien la
 * de las tareas en primer plano. Toda tarea `Schedule::command()` se envuelve
 * por eso en `ScheduledTaskOutput`, el ayudante unico: su salida y su
 * codigo de salida llegan al log del contenedor `scheduler` (y a Loki) como
 * `scheduler.task_output` y `scheduler.task_finished`, cada linea por el
 * saneador de Monolog (L1, regla dura 21). `toLog()` reenvia las lineas;
 * `summaryOnly()` solo el codigo y los recuentos, y lo llevan las tareas que
 * ya habian decidido no dejar su salida en el log: la propuesta de purga, las
 * dos conciliaciones del registro y las metricas de ausencias. Una tarea que sale 0 sin escribir
 * nada no deja apunte: eso ya lo dicen sus metricas y sus spans.
 * `ScheduledTaskOutputTest` (Architecture) falla si una tarea `Schedule::command()`
 * no pasa por el ayudante, en segundo plano o en primero.
 */

/*
 * Los bloqueos de `withoutOverlapping()` de TODAS las tareas de este fichero, en el
 * disco del contenedor y no en Redis: una tarea cortada al parar el planificador
 * dejaba el suyo puesto hasta 24 horas. Ver `SchedulerLocks`.
 */
Schedule::useCache(SchedulerLocks::STORE);

/*
 * El latido del planificador (bloque 9 de la 2.3.0, O1). Cada minuto toca un
 * fichero que el `healthcheck` del servicio `scheduler` lee: un `schedule:work`
 * vivo pero con el bucle colgado deja de tocarlo y el contenedor pasa a
 * `unhealthy`. Instantaneo y sin Redis ni base de datos: la sonda de que el
 * planificador vive no puede depender de nada que pueda estar caido.
 * Ver `SchedulerHeartbeat`.
 */
Schedule::call(new SchedulerHeartbeat)
    ->name('scheduler:heartbeat')
    ->everyMinute();

/*
 * Copia de seguridad (RF-PR-04, RNF-D-02). Dos cadencias y un motivo para cada
 * una:
 *
 *   · Diaria, volcado logico. Es la que restaura la base en cualquier sitio y
 *     la que verifica el simulacro trimestral.
 *   · Semanal, copia fisica. Sin ella el WAL archivado no reconstruye nada, y
 *     el RPO de 15 minutos seria una promesa sin respaldo.
 *
 * `withoutOverlapping` porque un volcado que se solapa con el anterior duplica
 * la carga de disco justo cuando ya va lento, y `onOneServer` no aplica: cada
 * cliente tiene una sola instalacion (ADR-016).
 *
 * Las horas salen de config/backup.php y por defecto son de madrugada: nunca
 * cerca del cambio de turno de las 06:00.
 */
ScheduledTaskOutput::toLog(Schedule::command('backup:run', ['--mode' => config()->string('backup.daily_mode')])
    ->dailyAt(config()->string('backup.daily_at'))
    ->withoutOverlapping()
    ->runInBackground());

ScheduledTaskOutput::toLog(Schedule::command('backup:run', ['--mode' => config()->string('backup.weekly_mode')])
    ->weeklyOn(config()->integer('backup.weekly_on'), config()->string('backup.weekly_at'))
    ->withoutOverlapping()
    ->runInBackground());

/*
 * La medida continua del RPO (RNF-D-02; bloque 20, R5-DV-01): cuanto WAL esta
 * sin archivar y desde cuando, cada minuto. Antes solo la publicaba la copia de
 * madrugada, y un archivado parado a media manana no avisaba hasta el dia
 * siguiente.
 *
 * `withoutOverlapping(5)`: el candado caduca a los 5 minutos, de modo que una
 * medida colgada no deja sin medir mas que eso; el script ya se corta a los
 * 50 s. Sin `LogScheduledCommandFailure`: un fallo aqui lo dice la alerta
 * `MedicionDeWalAusente` (latido del propio fichero), y una fila por minuto en
 * `error_events` solo seria ruido.
 */
ScheduledTaskOutput::toLog(Schedule::command('backup:wal-metrics')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground());

/*
 * Cadena de hash de la auditoria (RS-07, ADR-010, tarea 1.14).
 *
 * DIARIA, y la cadencia es el requisito, no una preferencia: RS-07 exige que
 * cualquier rotura se detecte «en menos de 24 h». Cualquier hallazgo dispara la
 * alerta critica de seguridad de infra/observability/prometheus/rules/audit.yml
 * y se responde con docs/runbooks/rotura-cadena-auditoria.md.
 *
 * A las 04:05 UTC: despues de la copia diaria (03:15) y lejisimos del cambio de
 * turno de las 06:00. Es una lectura completa de la tabla y no debe competir con
 * el minuto mas caro del dia.
 *
 * `withoutOverlapping` porque, con historico de cuatro años, una verificacion
 * puede durar mas de lo previsto y dos a la vez solo duplican la lectura.
 */
ScheduledTaskOutput::toLog(Schedule::command('compliance:verify-audit-chain')
    ->dailyAt('04:05')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Conciliacion entre el registro horario y su auditoria (ADR-057 §4, RL-04,
 * RS-07).
 *
 * LA CADENA DE ARRIBA PROTEGE `audit_log`, NO `shift_entries`. La aplicacion
 * puede escribir en el registro horario, y una edicion directa —una hora
 * cambiada, un tramo borrado o inventado, un tramo anulado sin correccion— deja
 * la cadena en verde y la exportacion para la Inspeccion manipulada. Esta tarea
 * cruza cada tramo con el ultimo asiento que la aplicacion escribio sobre el y
 * alerta si no cuadran: `work_record_reconciliation_discrepancies` debe estar
 * siempre a cero, y se responde con docs/runbooks/discrepancia-registro-auditoria.md.
 *
 * DOS CADENCIAS, y hacen falta las dos:
 *
 *   · DIARIA, 04:15 UTC, sobre los ultimos
 *     `compliance.work_record_reconciliation.window_days` dias (7). Es lo que
 *     hace verdad que una edicion de un fichaje reciente se detecta al dia
 *     siguiente. Diez minutos despues de la verificacion de la cadena y antes
 *     de la deteccion de incidencias (04:30): las dos leen el mismo registro y
 *     no tienen por que coincidir en el mismo minuto. 3,5 s medidos con
 *     cuatro años de 300 personas.
 *   · SEMANAL, domingo 02:15 UTC, sobre TODO el registro (`--full`). Es la unica
 *     que ve un borrado o una edicion de un tramo antiguo, cuyos asientos quedan
 *     fuera de la ventana diaria. Antes de la creacion de particiones (02:45) y
 *     de la copia (03:15), y nunca cerca del turno de las 06:00: lee las dos
 *     tablas enteras (2 min 45 s medidos con el mismo volumen, en 128 MB).
 *
 * SOLO LEE, y en una instantanea `REPEATABLE READ, READ ONLY`: no bloquea ni un
 * fichaje. `withoutOverlapping` porque dos pasadas a la vez solo duplican la
 * lectura. `onFailure()` deja el codigo de salida en el log (ver la cabecera del
 * fichero) y NUNCA su salida: aunque solo lleva identificadores (UUID de
 * `shift_entries`, `#id` de `audit_log`), la regla dura 21 gobierna el habito.
 * Por eso `ScheduledTaskOutput::summaryOnly()`: al log va el codigo de salida y
 * cuantas lineas escribio. Termina en rojo con cualquier discrepancia.
 */
$reconcileWorkRecord = ScheduledTaskOutput::summaryOnly(Schedule::command('compliance:reconcile-work-record')
    ->dailyAt('04:15')
    ->withoutOverlapping()
    ->runInBackground());
$reconcileWorkRecord->onFailure(LogScheduledCommandFailure::of('compliance:reconcile-work-record', $reconcileWorkRecord));

$reconcileWorkRecordFull = ScheduledTaskOutput::summaryOnly(Schedule::command('compliance:reconcile-work-record', ['--full'])
    ->weeklyOn(0, '02:15')
    ->withoutOverlapping()
    ->runInBackground());
$reconcileWorkRecordFull->onFailure(LogScheduledCommandFailure::of('compliance:reconcile-work-record --full', $reconcileWorkRecordFull));

/*
 * Particiones anuales de `audit_log` (ADR-027).
 *
 * DIARIA aunque solo actue en noviembre y diciembre, y por dos motivos. El
 * primero: comprobar que existe la particion del año en curso cuesta una
 * consulta al catalogo, y si faltara, cada fichaje estaria fallando ahora mismo
 * —no en enero—. El segundo: una tarea que solo se ejecuta una vez al año es una
 * tarea que nadie ha visto ejecutarse nunca.
 *
 * A las 02:45 UTC, antes de la copia: si crea una particion, que entre en la
 * copia de esa misma noche.
 *
 * Corre con la conexion de la aplicacion, como el resto del planificador: la
 * particion la crea la funcion `audit_log_create_partition` de la base, que
 * tiene los permisos del propietario y solo admite el año en curso o el
 * siguiente (ADR-042). El `scheduler` no recibe la credencial del migrador.
 */
ScheduledTaskOutput::toLog(Schedule::command('compliance:ensure-audit-partitions')
    ->dailyAt('02:45')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Metricas de credenciales (RF-QR-08, doc 02 §8.2, tarea 1.10).
 *
 *   employees_without_delivered_credential{site}
 *   credentials_pending_print{site}
 *
 * CADA HORA, y la cadencia es el requisito. El §8.2 dice de la primera: «debe
 * llegar a cero antes del primer dia de cada incorporacion». Una metrica que se
 * refresca una vez al dia deja a quien da un alta a las 10:00 sin verla hasta la
 * madrugada siguiente, que es justo cuando ya no se puede hacer nada.
 *
 * `--quiet-table` porque el planificador no tiene a nadie leyendo una tabla de
 * trescientas filas: lo unico que hace falta es que se reescriba el fichero
 * `.prom` del colector textfile. Sin `--site`: el fichero es global, y publicar
 * un solo centro haria desaparecer las series de todos los demas.
 *
 * `withoutOverlapping` porque son dos consultas sobre la plantilla completa y
 * dos a la vez solo duplican la lectura.
 */
ScheduledTaskOutput::toLog(Schedule::command('credentials:status', ['--quiet-table'])
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Temporales huerfanos de la exportacion legal (RF-IN-05, hallazgo MEDIO-3
 * del cierre de la Fase 1, tarea 1.17).
 *
 * SOLO storage/app/tmp/legal-exports/, el temporal de la descarga HTTP que
 * `LegalExportController` no llega a borrar si el cliente aborta a medias.
 * Vivia en storage/framework, en la capa de `app`, y esta linea corre en
 * `scheduler`: no lo veia. Ahora esta en el volumen compartido `app-storage`
 * (ADR-045), y solo se borran ficheros `registro-horario-*.csv` de un nivel,
 * sin seguir enlaces, con la edad `max(mtime, ctime)`.
 * NUNCA borra storage/app/legal-exports/, la copia deliberada de
 * `compliance:legal-export` que se entrega a Inspeccion: esa la custodia y
 * la borra quien la genero (docs/runbooks/requerimiento-inspeccion.md §6). Lo
 * que si hace es CONTAR las que llevan mas de 30 dias y publicarlo en
 * `generated_files_overdue{class="legal_export_console"}`, con alerta.
 *
 * CADA HORA, con una ventana de
 * config('compliance.legal_export_temp_retention_hours') (6 h por defecto):
 * un huerfano con datos personales de la plantilla no debe esperar a la
 * copia de madrugada para desaparecer, y la ventana es lo bastante ancha
 * para no borrar una descarga legitima todavia en curso.
 */
ScheduledTaskOutput::toLog(Schedule::command('compliance:purge-legal-export-temp')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Metricas de la presencia en vivo (doc 02 §8.2, doc 01 §9.2, tarea 2.4).
 *
 *   open_shifts_current{site,site_name,department}
 *   websocket_connections_active
 *
 * CADA MINUTO, y la cadencia sale de las dos metricas. La primera es «cuanta
 * gente hay dentro ahora mismo»: una cifra que se refresca cada hora no sirve
 * para mirar un cambio de turno, que es el unico momento en el que alguien la
 * mira. La segunda distingue «el WebSocket esta caido» de «el sistema esta
 * caido» (ADR-011), y esa diferencia hay que verla en minutos, no en horas.
 *
 * Un minuto es ademas la cadencia con la que Prometheus recoge el colector
 * textfile de node-exporter: refrescar el fichero mas a menudo no llegaria a
 * ninguna serie.
 *
 * SE RECALCULA ENTERA, NUNCA SE INCREMENTA (regla dura 7 aplicada a la
 * instrumentacion). Por eso es una tarea programada y no un efecto del listener
 * de difusion: asi la cifra recoge tambien lo que no pasa por un fichaje —una
 * anulacion, una correccion que cierra un turno olvidado, una carga inicial— y
 * un mensaje perdido no la desvia para siempre.
 *
 * `withoutOverlapping` porque son dos consultas agregadas mas una llamada HTTP a
 * Reverb: dos a la vez solo duplican el trabajo. Sin `runInBackground` a
 * proposito —dura milisegundos y encadenarla es mas barato que arrancar otro
 * proceso cada minuto—.
 */
ScheduledTaskOutput::toLog(Schedule::command('reporting:presence-metrics')
    ->everyMinute()
    ->withoutOverlapping());

/*
 * Metricas de adopcion (doc 02 §8.2, RF-IN-08, tarea 3.1).
 *
 *   workdays_complete_ratio{site}
 *
 * DIARIA, a las 04:50 UTC. Va DESPUES de la reconciliacion (03:50) y de la
 * deteccion de incidencias (04:30), y las dos precedencias tienen motivo:
 *
 *   · Despues de la reconciliacion, porque si esa noche se corrigio una
 *     proyeccion, el ratio se calcula ya sobre la version buena.
 *   · Despues de la deteccion, porque es la que puede haber cerrado el dia con
 *     una incidencia por turno abierto: el indicador y la bandeja tienen que
 *     contar la misma jornada.
 *
 * LA HORA ES UTC Y NO ES «ANTES DEL TURNO DE LAS 06:00». En Madrid, 04:50 UTC
 * son las 06:50 en verano y las 05:50 en invierno, asi que en verano esta tarea
 * corre DESPUES de que entre el turno de mañana. No importa, y por eso se deja
 * donde esta: lo que mide es la jornada de AYER, que a esa hora ya esta cerrada
 * y no la cambia nadie que fiche hoy. El orden que si importa es el relativo a
 * los demas comandos —todos en UTC, todos en este fichero—: reconciliacion
 * (03:50) y deteccion de incidencias (04:30) antes que esta.
 *
 * MIDE AYER Y NO HOY, por lo mismo que `attendance:reconcile`: la jornada de
 * ayer es la ultima que ya no va a cambiar por si sola. El ratio del dia en
 * curso empezaria en cero a las 06:00 y subiria toda la jornada — describiria la
 * hora a la que se mira, no la adopcion.
 *
 * SE RECALCULA ENTERO, NUNCA SE INCREMENTA (regla dura 7 aplicada a la
 * instrumentacion). Repetirla es seguro: da el mismo numero.
 *
 * UNA VEZ AL DIA Y NO MAS. Lo que mide es un dia cerrado: volver a calcularlo a
 * media tarde daria exactamente la misma cifra.
 *
 * `runInBackground()` porque el calculo recorre las jornadas de ayer de toda la
 * plantilla y escribe un fichero `.prom`: en una instalacion grande no es
 * inmediato, y el planificador tiene que seguir despachando las tareas que vayan
 * detras. Es el mismo criterio que las otras siete tareas pesadas de este
 * fichero; la unica sin `runInBackground` es la de Reverb, y su comentario dice
 * por que.
 */
ScheduledTaskOutput::toLog(Schedule::command('reporting:adoption-metrics')
    ->dailyAt('04:50')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Reconciliacion de `daily_totals` con sus eventos origen (RF-PR-02, ADR-007,
 * tarea 2.7).
 *
 *   attendance:reconcile        # sin fechas: la jornada de ayer
 *
 * DIARIA, a las 03:50 UTC, y el hueco esta elegido: despues de la copia (03:15),
 * ANTES de la verificacion de la cadena de auditoria (04:05) y ANTES de la
 * deteccion de incidencias (04:30). Las dos precedencias tienen motivo:
 *
 *   · Antes de la deteccion, porque si la reconciliacion corrige un dia, la
 *     revision de esa noche trabaja ya sobre la version buena. Hoy la deteccion
 *     lee `shift_entries` y no la proyeccion, asi que el orden no la cambia; el
 *     dia que una regla mire un agregado diario, el orden sera lo unico que
 *     impida abrir una incidencia sobre un total equivocado.
 *   · Antes de la verificacion de la cadena, porque una correccion de proyeccion
 *     escribe en `audit_log`: asi los asientos de esta noche se verifican esta
 *     noche y no veinticuatro horas mas tarde (RS-07).
 *
 * AYER Y NO HOY. La jornada de ayer es la ultima que ya no va a cambiar por si
 * sola; reconciliar el dia en curso compararia una y otra vez turnos todavia
 * abiertos que siguen creciendo. Un rango mas ancho —tras una importacion, una
 * restauracion o una migracion que toque la proyeccion— se lanza a mano con
 * `--from` y `--to`, que es una decision consciente de quien la ejecuta.
 *
 * TERMINA EN ROJO SI ENCUENTRA ALGO, aunque lo haya corregido: la proyeccion se
 * recalcula entera en la transaccion que la motiva (regla dura 7), asi que una
 * divergencia no es trabajo rutinario, es un incidente de integridad
 * (`projection_divergence_total` debe permanecer siempre en cero, doc 02 §8.2) y
 * se responde con docs/runbooks/divergencia-proyeccion.md.
 *
 * `withoutOverlapping` porque una pasada sobre un rango ancho lanzada a mano
 * puede seguir corriendo a la hora de la nocturna, y dos reconciliaciones
 * simultaneas sobre la misma jornada solo duplican la lectura.
 *
 * `onFailure()` deja el codigo de salida en el log (ver la cabecera del
 * fichero): con `runInBackground()`, Laravel ejecuta ese callback desde
 * `schedule:finish` y es la unica traza localizable de que anoche fallo. La
 * alerta la dispara `projection_reconciliation_last_failures`.
 */
$reconcile = ScheduledTaskOutput::toLog(Schedule::command('attendance:reconcile')
    ->dailyAt('03:50')
    ->withoutOverlapping()
    ->runInBackground());
$reconcile->onFailure(LogScheduledCommandFailure::of('attendance:reconcile', $reconcile));

/*
 * Deteccion automatica de incidencias (RF-PR-01, tarea 2.6).
 *
 *   attendance:detect-incidents
 *
 * DIARIA, a las 04:30 UTC. Despues de la copia (03:15) y de la verificacion de
 * la cadena de auditoria (04:05), y lejos del cambio de turno de las 06:00: lee
 * las jornadas de una semana y no debe competir con el minuto mas caro del dia.
 *
 * UNA VEZ AL DIA Y NO MAS. El unico hallazgo que gana algo con mas frecuencia es
 * el turno abierto, y ese no urge: RN-08 prohibe cerrarlo, asi que lo que la
 * deteccion produce es trabajo para una persona en horario de oficina. Correrla
 * cada hora multiplicaria por veinticuatro el aviso al responsable sin adelantar
 * ni una correccion.
 *
 * NO CIERRA NADA (RN-08, regla dura 19): abre incidencias y avisa. Repetirla es
 * seguro —la idempotencia la garantiza la restriccion `one_incident_per_finding`—,
 * asi que `withoutOverlapping` esta por no duplicar el trabajo, no por
 * correccion.
 *
 * `onFailure()` deja el codigo de salida en el log (ver la cabecera del
 * fichero): con `runInBackground()`, Laravel ejecuta ese callback desde
 * `schedule:finish`. La alerta la dispara `incident_detection_last_failures`, y
 * `incident_detection_last_run_timestamp_seconds` delata que la pasada dejo de
 * ejecutarse — que hasta la tarea 3.2 no vigilaba nadie.
 */
$detectIncidents = ScheduledTaskOutput::toLog(Schedule::command('attendance:detect-incidents')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->runInBackground());
$detectIncidents->onFailure(LogScheduledCommandFailure::of('attendance:detect-incidents', $detectIncidents));

/*
 * Bajas programadas (RN-14, RF-GP-03, ADR-062 §4).
 *
 *   workforce:apply-scheduled-offboardings
 *
 * CADA HORA Y NO A UNA HORA DEL CENTRO, a proposito. La baja se aplica una sola
 * vez, el dia civil siguiente al cese, y la pasada compara fechas civiles de la
 * zona del centro: un dia de 23 o 25 horas tiene 23 o 25 pasadas, una pasada
 * perdida la cubre la siguiente, y el aplazamiento de un turno de noche del
 * ultimo dia se resuelve solo. Programar «las 00:05 del centro» en UTC se
 * moveria dos veces al año.
 *
 * El minuto 7 la aparta del cambio de hora en punto de las demas tareas
 * horarias. Es idempotente; `withoutOverlapping(55)` evita pasadas simultaneas que
 * se esperarian en el candado de la cadena, y el bloqueo caduca antes de la
 * pasada siguiente aunque una se muera sin soltarlo. Sale con FAILURE si una persona
 * fallo, y `onFailure()` lo deja en el log. Las alertas son
 * `ScheduledOffboardingOverdue` (`kronoqr_scheduled_offboardings_overdue`) y
 * `ScheduledOffboardingTaskAbsent`, que avisa si la pasada deja de correr.
 */
$applyScheduledOffboardings = ScheduledTaskOutput::toLog(Schedule::command('workforce:apply-scheduled-offboardings')
    ->hourlyAt(7)
    ->withoutOverlapping(55)
    ->runInBackground());
$applyScheduledOffboardings->onFailure(LogScheduledCommandFailure::of('workforce:apply-scheduled-offboardings', $applyScheduledOffboardings));

/*
 * Deteccion de patrones anomalos de uso de credencial (RF-PR-06, RN-16,
 * tarea 3.11).
 *
 *   attendance:detect-patterns
 *
 * DIARIA, a las 04:35 UTC: **entre** `attendance:detect-incidents` (04:30) y
 * `reporting:compliance-metrics` (04:45). Detras de la deteccion de incidencias
 * porque las dos escriben en la misma bandeja y el aviso al responsable sale de
 * la segunda que termine; delante de las metricas de cumplimiento para que el
 * cuadro de la manana ya cuente lo de esta noche.
 *
 * ES NOCTURNA Y NO EN EL MOMENTO DEL FICHAJE, a proposito (fuera de alcance de
 * la ficha): lo que la regla afirma —«estas dos personas coinciden
 * sistematicamente»— solo se puede decir mirando treinta dias hacia atras, y
 * decidirlo en el quiosco pondria una consulta de ese tamano en el camino de
 * fichaje, que es el minuto mas caro del dia.
 *
 * NO BLOQUEA, NO ANULA Y NO SANCIONA (reglas duras 5, 19 y 20): abre incidencias
 * `anomalous_pattern` con los numeros del indicio para que una persona las
 * revise con el runbook `patron-anomalo-credencial.md` delante. Repetirla es
 * seguro —la idempotencia la garantiza `one_incident_per_finding`—, asi que
 * `withoutOverlapping` esta por no duplicar el trabajo, no por correccion.
 *
 * `onFailure()` deja el codigo de salida en el log (ver la cabecera del
 * fichero): con `runInBackground()`, Laravel ejecuta ese callback desde
 * `schedule:finish`. Las alertas las disparan `pattern_detection_last_failures`
 * y `pattern_detection_last_run_timestamp_seconds`, que delata que la pasada
 * dejo de ejecutarse. **El HALLAZGO no alerta** (decision 9 de la ficha): un
 * indicio sobre dos personas concretas se revisa en la bandeja por quien conoce
 * el turno, no se enruta a un canal de guardia.
 */
$detectPatterns = ScheduledTaskOutput::toLog(Schedule::command('attendance:detect-patterns')
    ->dailyAt('04:35')
    ->withoutOverlapping()
    ->runInBackground());
$detectPatterns->onFailure(LogScheduledCommandFailure::of('attendance:detect-patterns', $detectPatterns));

/*
 * Metricas de la vista de cumplimiento (doc 02 §8.2, RF-PA-06, tarea 3.4).
 *
 *   reporting:compliance-metrics
 *
 *   compliance_findings_last_week{rule}
 *   compliance_employees_affected_last_week
 *
 * DIARIA, a las 04:45 UTC: **quince minutos despues de `attendance:detect-incidents`**
 * y no antes. La vista enlaza cada hallazgo con la incidencia de la bandeja, asi
 * que publicando antes de la deteccion el enlace faltaria justo en las jornadas de
 * la vispera — y el cuadro de mando diria que la vista y la bandeja no cuentan lo
 * mismo cuando lo unico que pasa es que se miro demasiado pronto.
 *
 * UNA VEZ AL DIA Y NO MAS, al contrario que `compliance:incident-metrics`, que va
 * cada cinco minutos. Aquella es un gauge de «cuantas hay AHORA» y cambia cuando
 * alguien resuelve una; esta describe una semana **cerrada**, que no cambia salvo
 * por una correccion de jornada. Publicarla mas a menudo solo engordaria la base
 * de metricas con la misma cifra.
 *
 * SOBRE LA ULTIMA SEMANA COMPLETA DEL PERFIL, no los ultimos siete dias: RN-17 se
 * evalua sobre la semana que empieza en `week_starts_on`, y una ventana movil
 * mediria semanas que la pantalla no enseña.
 *
 * SIN ALERTA: es un indicador de RRHH, no un fallo de operacion, y una alerta sin
 * runbook es ruido (doc 02 §8.4).
 *
 * `onFailure()` deja el codigo de salida en el log (ver la cabecera del fichero):
 * con `runInBackground()`, Laravel ejecuta ese callback desde `schedule:finish` y
 * es la unica traza localizable de que anoche fallo.
 */
$complianceMetrics = ScheduledTaskOutput::toLog(Schedule::command('reporting:compliance-metrics')
    ->dailyAt('04:45')
    ->withoutOverlapping()
    ->runInBackground());
$complianceMetrics->onFailure(LogScheduledCommandFailure::of('reporting:compliance-metrics', $complianceMetrics));

/*
 * Personas ausentes hoy (doc 02 §8.2, RF-GP-04, tarea 3.10, decision 8).
 *
 *   reporting:absence-metrics
 *
 *   absences_current{type}
 *
 * DIARIA, a las 04:55 UTC: la misma cadencia que `reporting:compliance-metrics`,
 * que es lo que la ficha fija, y un hueco propio detras de las metricas de
 * adopcion (04:50) para no solapar tres escrituras del colector textfile en el
 * mismo minuto.
 *
 * NO DEPENDE DE LA DETECCION NI DE LA RECONCILIACION, al contrario que sus dos
 * vecinas: lo que cuenta son filas de `absences`, que no las toca ninguna tarea
 * nocturna. Se deja aqui por orden de lectura, no por precedencia.
 *
 * MIDE HOY, NO AYER, y esa es la diferencia con casi todo lo demas de este
 * fichero: la pregunta es «¿quien esta de vacaciones o de baja ahora mismo?», y
 * la respuesta de ayer no sirve para organizar el turno de hoy. El dia es el
 * civil del centro (ADR-040), resuelto con el puerto `Clock`: a las 04:55 UTC en
 * Madrid ya son las 05:55 o las 06:55, asi que el dia del centro es el correcto
 * en las dos estaciones.
 *
 * UNA VEZ AL DIA Y NO MAS. Una ausencia se registra con dias o semanas de
 * antelacion —o despues, cuando se conoce la baja—, y su efecto sobre «quien
 * falta hoy» no cambia a media mañana. Publicarla cada cinco minutos solo
 * engordaria la base de metricas con la misma cifra.
 *
 * SE RECALCULA ENTERA, NUNCA SE INCREMENTA (regla dura 7 aplicada a la
 * instrumentacion). Repetirla es seguro: da el mismo numero.
 *
 * SIN ALERTA: es un indicador de RRHH, no un fallo de operacion, y no hay
 * runbook que sostenga avisar a nadie a las 06:30 de que alguien esta de
 * vacaciones (doc 02 §8.4).
 *
 * `onFailure()` deja el codigo de salida en el log (ver la cabecera del
 * fichero), NUNCA su salida: el comando no imprime ni tipos de ausencia ni
 * nombres, pero la regla dura 21 gobierna el habito. Por eso
 * `ScheduledTaskOutput::summaryOnly()`, como la propuesta de purga.
 */
$absenceMetrics = ScheduledTaskOutput::summaryOnly(Schedule::command('reporting:absence-metrics')
    ->dailyAt('04:55')
    ->withoutOverlapping()
    ->runInBackground());
$absenceMetrics->onFailure(LogScheduledCommandFailure::of('reporting:absence-metrics', $absenceMetrics));

/*
 * Metrica de incidencias abiertas (doc 02 §8.2, doc 01 §9.2, tarea 2.6).
 *
 *   incidents_open{type,severity}
 *
 * CADA CINCO MINUTOS, y APARTE de la deteccion. Si se publicara al final de
 * aquella, la cifra solo cambiaria de madrugada: una incidencia resuelta desde la
 * bandeja a las once de la manana seguiria contando —y la alerta de turnos
 * abiertos seguiria sonando— hasta la noche siguiente. Es un gauge de «cuantas
 * hay ahora», y se recalcula entero desde la base de datos (regla dura 7
 * aplicada a la instrumentacion).
 *
 * Cinco minutos y no uno: a diferencia de la presencia en vivo, que se mira
 * durante un cambio de turno, esto alimenta una alerta de severidad media cuyo
 * destinatario es RRHH. Un minuto de resolucion no cambiaria ninguna decision y
 * son doce consultas agregadas mas por hora.
 */
ScheduledTaskOutput::toLog(Schedule::command('compliance:incident-metrics')
    ->everyFiveMinutes()
    ->withoutOverlapping());

/*
 * Propuesta de purga por retencion (RL-02, RL-11, RF-PR-03, tarea 2.10).
 *
 * SOLO SIMULACION, y esto es el requisito, no una precaucion: RF-PR-03 dice que
 * el sistema **propone** y exige confirmacion del responsable. La ejecucion
 * destructiva no se programa nunca —no existe forma de que este planificador
 * borre una jornada— y ademas no podria: la purga real necesita la frase que
 * imprime cada informe y la credencial del rol de mantenimiento, que no vive en
 * el `.env` de la aplicacion (ADR-033).
 *
 * SEMANAL Y NO DIARIA. Lo que esta pasada produce es un informe para que alguien
 * decida, y esa decision se toma una o dos veces al ano. Un informe diario del
 * mismo vencimiento entrena a no leerlo; uno semanal sigue siendo puntual y
 * mantiene viva la metrica `retention_pending_rows`, que es la que descubre que
 * hay cuatro anos vencidos que nadie ha purgado.
 *
 * Lunes a las 05:10 UTC: despues de la copia (03:15), de la verificacion de la
 * cadena (04:05) y de la deteccion de incidencias (04:30), y antes de que entre
 * nadie a trabajar. Recorre tablas grandes con `count(*)`, asi que no comparte
 * ventana con el turno de las 06:00.
 *
 * `onFailure()` deja el codigo de salida en el log (ver la cabecera del
 * fichero): con `runInBackground()`, Laravel ejecuta ese callback desde
 * `schedule:finish`. Aqui la salida del comando **no** entra en el apunte, y es
 * el caso que mas lo justifica: son recuentos de filas por tabla del registro
 * horario del cliente, y el log tecnico viaja al fabricante dentro del paquete
 * de diagnostico (ADR-020, regla dura 21). Por lo mismo es la unica tarea con
 * `ScheduledTaskOutput::summaryOnly()`: al log va su codigo de salida y cuantas
 * lineas escribio, nunca los recuentos.
 */
$retentionDryRun = ScheduledTaskOutput::summaryOnly(Schedule::command('compliance:apply-retention', ['--dry-run'])
    ->weeklyOn(1, '05:10')
    ->withoutOverlapping()
    ->runInBackground());
$retentionDryRun->onFailure(LogScheduledCommandFailure::of('compliance:apply-retention', $retentionDryRun));

/*
 * Purga de las exportaciones integras caducadas (RF-PD-14, RL-20, tarea 5.10).
 *
 * SOLO PURGA, NUNCA GENERA, y esto es lo primero que hay que entender de esta
 * linea: `--purge` borra los ZIP cuyo `expires_at` ya paso y marca sus filas.
 * **Generar no se programa jamas.** Una copia completa de la plantilla y de
 * cuatro años de fichajes que apareciera sola en el disco cada noche seria lo
 * contrario de lo que RL-20 quiere: la exportacion es un acto deliberado del
 * cliente, con su aviso y sus tres asientos de auditoria.
 *
 * CADA HORA Y NO UNA VEZ AL DIA. Lo que se borra es el fichero mas peligroso que
 * hay en el disco de la instalacion —la plantilla entera, sus fichajes, las
 * cuentas de gestion—, y con una pasada diaria un fichero podria vivir hasta
 * veinticuatro horas mas alla del plazo que el cliente configuro. La pasada es
 * barata: una consulta sobre un indice parcial que casi siempre no devuelve
 * nada.
 *
 * NADA SE BORRA DE LA BASE DE DATOS (regla dura 5). La fila pasa a `purged` y
 * sigue en la lista con sus fechas, su huella y sus recuentos: «¿salio de aqui
 * una copia completa de mis datos, y cuando?» hay que poder contestarlo años
 * despues.
 *
 * Y CONCILIA FILA Y FICHERO EN LOS DOS SENTIDOS (ADR-045). El ZIP vive en el
 * volumen `app-storage`, que esta linea ve igual que `horizon`, que lo escribe,
 * y que no entra en la copia de seguridad. La fila `completed` sin ZIP pasa a
 * `purged`, y si aun no habia caducado deja `data_export.file_missing` y sube
 * `generated_files_missing_total`: es un borrado a mano o una exfiltracion. El
 * ZIP sin fila viva se borra al superar el plazo de retencion, y el
 * `.work-<uuid>/` de una generacion interrumpida —con todos los datos en
 * claro— y el temporal de `ZipArchive`, a las 2 × `stale_after`. Todo dentro de
 * PRODUCT_DATA_EXPORT_PATH, a un nivel, por patron exacto y sin seguir enlaces.
 *
 * Y BARRE LOS PAQUETES DE DIAGNOSTICO de mas de PRODUCT_DIAGNOSTICS_RETENTION_DAYS
 * dias (ADR-045 §g, C4): solo `kronoqr-diagnostics-*.json` de primer nivel en
 * PRODUCT_DIAGNOSTICS_PATH. Antes solo los borraba el siguiente
 * `product:diagnostics`, y el ultimo desaparecia al recrear el contenedor; con
 * el volumen persistente, un paquete con datos personales se quedaria para
 * siempre si nadie generara otro.
 *
 * `withoutOverlapping` por si una purga de muchos ficheros grandes se solapara
 * con la siguiente hora. Es higiene, no correccion: `withoutOverlapping` solo
 * protege la ejecucion programada, y la guia manda lanzar `--purge` a mano. Lo
 * que hace segura una pasada simultanea es la marca condicional (`UPDATE …
 * WHERE purged_at IS NULL`, bajo el candado de la cadena): de dos pasadas que
 * leyeron la misma fila solo una la marca, y solo esa sella
 * `data_export.file_missing`. Nunca se pisa `purged_at` (regla dura 5).
 */
ScheduledTaskOutput::toLog(Schedule::command('product:export-all', ['--purge'])
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Purga de los informes generados en diferido (RF-IN-06, ADR-041, tarea 3.9).
 *
 * SOLO PURGA Y DESATASCA, NUNCA GENERA, por lo mismo que la linea de arriba: un
 * informe con las horas nominales de la plantilla que apareciera solo en el
 * disco cada noche seria un fichero que nadie pidio y que nadie sabe que existe.
 * Generar es un acto deliberado, con su asiento.
 *
 * DIARIA Y NO HORARIA, al contrario que la exportacion integra, y la diferencia
 * es deliberada. Alli una fila atascada bloquea la instalacion **entera** —solo
 * cabe una exportacion en curso— y aqui bloquea **a una sola persona**, que
 * ademas se desatasca sola en cuanto vuelve a pedir un informe: la mitad del
 * trabajo lo hace `RequestReportExport` antes de crear. Y lo que se borra es un
 * informe acotado por periodo y por alcance, no una copia completa de todo. Una
 * pasada horaria sobre una tabla que casi siempre no tiene nada que hacer seria
 * trabajo sin lector.
 *
 * A LAS 04:25 UTC: despues de la copia diaria y de la verificacion de la cadena,
 * y lejisimos del cambio de turno de las 06:00 (RNF-P-02, regla dura 19).
 *
 * NADA SE BORRA DE LA BASE DE DATOS (regla dura 5). La fila pasa a `purged` y
 * sigue en la lista con sus fechas, su huella y su recuento.
 *
 * Y CONCILIA, igual que la exportacion integra (ADR-045): la fila sin fichero
 * pasa a `purged` —con `report_export.file_missing` si aun no habia caducado— y
 * el directorio `<uuid>/` sin fila viva se borra entero al superar su edad
 * minima (el plazo de retencion, o 2 × REPORTING_EXPORT_STALE_AFTER si su fila
 * no llego a `completed`). Solo directorios `<uuid>/` de un nivel bajo
 * REPORTING_EXPORT_PATH: con la variable mal apuntada a storage/app, no borra
 * nada de las demas clases.
 *
 * `withoutOverlapping` es higiene y no correccion: lo que hace segura una pasada
 * simultanea (una a mano y la programada) es la marca condicional bajo el
 * candado de la cadena —solo una marca la fila y solo esa sella
 * `report_export.file_missing`; `purged_at` no se pisa—, pero dos a la vez
 * borrando los mismos ficheros no aportan nada.
 */
ScheduledTaskOutput::toLog(Schedule::command('reporting:purge-expired-exports')
    ->dailyAt('04:25')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Telemetria opcional (RF-PD-12, ADR-020, ADR-023, tarea 5.10).
 *
 * SEMANAL, Y NO DIARIA NI HORARIA. Lo que este documento contiene -version,
 * tramo de plantilla, estado de licencia y contadores agregados- no cambia de un
 * dia para otro, y cada envio es una salida a internet desde la red del hotel.
 * Una cadencia mayor no responderia ninguna pregunta nueva y multiplicaria por
 * siete la superficie del unico canal saliente del producto.
 *
 * DECIDE EL COMANDO, NO EL PLANIFICADOR. Aqui no hay ningun `when()` que mire
 * `TELEMETRY_ENABLED`: la tarea se programa siempre y `product:telemetry --send`
 * comprueba las tres condiciones -variable, destino y licencia- y no construye
 * ni envia nada si falta alguna. Es deliberado. Con la condicion en el
 * planificador, la respuesta a «¿por que no se envia?» habria que buscarla en
 * dos sitios, y `php artisan schedule:list` mentiria segun el `.env` cargado.
 * Ademas el comando SALE 0 siempre: un fallo de red no es un fallo de la tarea,
 * y el escenario normal de este producto es una instalacion sin salida a
 * internet (doc 02 seccion 11.6.2).
 *
 * JAMAS EN EL CAMINO DE UNA PETICION (paso 7 de la ficha, regla dura 19). No hay
 * controlador, middleware ni listener que dispare un envio: un fichaje no puede
 * esperar a un `POST` contra internet, y una tablet en la puerta de personal
 * tampoco. Este bloque es el unico disparador que existe.
 *
 * Lunes a las 05:40 UTC: despues de la copia (03:15), de la verificacion de la
 * cadena (04:05), de la deteccion de incidencias (04:30) y de la propuesta de
 * purga (05:10). Va la ultima a proposito -es lo unico accesorio de la lista- y
 * queda holgura hasta el turno de las 06:00. `runInBackground()` porque puede
 * tardar hasta los diez segundos del tiempo de espera y no debe retener al
 * planificador.
 */
ScheduledTaskOutput::toLog(Schedule::command('product:telemetry', ['--send'])
    ->weeklyOn(1, '05:40')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Resumen semanal por correo al responsable de cada departamento (RF-PR-05,
 * tarea 3.12).
 *
 *   reporting:weekly-summary
 *
 * LUNES A LAS 06:00 UTC, sobre la SEMANA ISO ANTERIOR —lunes a domingo— en el
 * calendario civil del centro. Es la ultima de las semanales y va detras de la
 * propuesta de purga (05:10) y de la telemetria (05:40), que es lo mismo que le
 * corresponde por importancia: es lo mas accesorio de la lista y lo unico que un
 * cliente puede tener apagado a proposito.
 *
 * A LAS 06:00 Y NO ANTES, y esto es lo contrario de lo que se hace con el resto.
 * Las tareas nocturnas se alejan del cambio de turno de las 06:00 porque
 * compiten por la base de datos con el minuto mas caro del dia; esta se pone
 * justo ahi **porque el correo tiene que llegar cuando alguien lo pueda leer**, y
 * porque su consulta no es nocturna por necesidad: es un informe por periodo
 * acotado al alcance de un responsable y a siete dias, sobre `daily_totals`, que
 * es exactamente lo que el panel sirve en linea a cualquier hora. Con
 * `runInBackground()` ademas no retiene al planificador mientras habla con el
 * SMTP del cliente.
 *
 * REPETIRLA NO REENVIA NADA. La idempotencia la garantiza
 * `weekly_summary_deliveries` con su `UNIQUE (manager_user_id, week_start)`, asi
 * que `withoutOverlapping` esta por no duplicar el trabajo, no por correccion.
 *
 * NO ENVIAR NO ES UN FALLO. Con el ajuste apagado —que es como se entrega—, sin
 * SMTP, sin la funcionalidad en la licencia o sin responsables de departamento,
 * el comando sale 0 y deja el motivo en `reporting.weekly_summary`. Solo sale
 * distinto de cero si algun envio fallo, y entonces esa semana sigue pendiente.
 *
 * `onFailure()` deja el codigo de salida en el log (ver la cabecera del
 * fichero): con `runInBackground()`, Laravel ejecuta ese callback desde
 * `schedule:finish`. **Sin alerta de Prometheus, a proposito** (decision 8 de la
 * ficha): las dos series de `kronoqr_weekly_summary.prom` dicen cuando corrio y
 * cuantos salieron, pero nadie tiene que levantarse a las 06:30 porque un correo
 * de gestion no haya salido (§8.4: una alerta sin runbook es ruido).
 */
$weeklySummary = ScheduledTaskOutput::toLog(Schedule::command('reporting:weekly-summary')
    ->weeklyOn(1, '06:00')
    ->withoutOverlapping()
    ->runInBackground());
$weeklySummary->onFailure(LogScheduledCommandFailure::of('reporting:weekly-summary', $weeklySummary));

/*
 * Purga del historico de errores (RF-PD-15, RL-11, tarea 5.12).
 *
 * QUE SE BORRA: los grupos de `error_events` que llevan mas de
 * `ERROR_HISTORY_RETENTION_DAYS` -90 de serie- sin volver a ocurrir. Por
 * `last_seen_at` y no por `first_seen_at`: lo que se conserva noventa dias es un
 * grupo VIVO, y uno que sigue pasando cada dia no vence porque su primera
 * aparicion sea antigua.
 *
 * ESTO NO ES LA PURGA DEL REGISTRO LEGAL. `compliance:apply-retention` mueve
 * jornadas y asientos a los cuatro anos del perfil de cumplimiento, pide un
 * token de confirmacion y deja informe; aqui se borran datos TECNICOS de
 * diagnostico. Por eso no hay confirmacion, no hay asiento en `audit_log` (regla
 * dura 6, al reves: no es evidencia legal) y si hay borrado de verdad, que es la
 * unica excepcion admitida a la regla dura 5 y esta acotada a esta tabla.
 *
 * DIARIA Y NO SEMANAL, al contrario que el ciclo de retencion. Una tabla que
 * crece con cada error de la instalacion es un problema de disco en el servidor
 * del cliente -al que no podemos entrar (ADR-016)-, y la pasada es barata: un
 * `DELETE` sobre el indice de `last_seen_at` que casi siempre no encuentra nada.
 *
 * 03:35 UTC: veinte minutos despues de la copia (03:15) y media hora antes de la
 * verificacion de la cadena (04:05). En ese hueco no hay nada mas corriendo, y
 * queda holgura de sobra hasta el turno de las 06:00.
 *
 * `withoutOverlapping` por higiene: repetir la purga es seguro -no hay nada que
 * borrar dos veces- pero dos `DELETE` a la vez sobre la misma tabla no aportan
 * nada.
 */
ScheduledTaskOutput::toLog(Schedule::command('product:errors:prune')
    ->dailyAt('03:35')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Purga de los intentos fallidos de procesar un fichaje (RN-22, ADR-061 §1,
 * 2.3.0).
 *
 * QUE SE BORRA: las filas de `scan_processing_failures` de mas de 30 dias. Son
 * datos TECNICOS -la historia con la que el servidor decide descartar un
 * fichaje que no consigue procesar- pero SEUDONIMIZADOS: la huella enlaza con la
 * tarjeta y con su titular (ADR-061, A4), y por eso se purgan a los 30 dias. Como la del
 * historico de errores: sin confirmacion y sin asiento. El descarte en si, que
 * si es constancia, vive en `scan_events` y en `discarded_scan_reports`.
 *
 * 03:37 UTC: dos minutos despues de la del historico, en el mismo hueco sin nada
 * mas corriendo. La tabla casi siempre esta vacia.
 */
ScheduledTaskOutput::toLog(Schedule::command('attendance:prune-scan-failures')
    ->dailyAt('03:37')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Tokens de acceso caducados (bloque 11 de la 2.3.0, tarea 11.3 D, F4; RGPD
 * art. 5.1.e).
 *
 * `personal_access_tokens` guarda una fila por sesion del panel, del portal,
 * de cada quiosco y de cada concesion de soporte, con su `last_used_at`. Una
 * vez caducada ya no autentica a nadie, pero seguia en la tabla para siempre:
 * un rastro de cuando y desde donde entro cada persona que nadie necesita.
 *
 * `--hours=24`: se borran las que caducaron hace **mas de un dia**, no las que
 * acaban de caducar. Un quiosco que rota su token dentro de la ventana de
 * solape (ADR-021) o una sesion que acaba de vencer no desaparecen bajo los pies
 * de quien la estaba usando; y la fila de un dia sirve para responder a «por que
 * me echo» con la tabla delante.
 *
 * SIN ASIENTO: un token caducado no es evidencia legal. Lo que si lo es —quien
 * inicio sesion, la emision y la revocacion de cada credencial— ya esta en
 * `audit_log` y no depende de esta fila.
 *
 * Los tokens con `expires_at` nulo no los toca: Sanctum no los da por caducados.
 * Hoy ningun emisor los crea; los que queden de versiones antiguas los cuenta
 * `product:doctor` (`access.tokens_without_expiry`).
 *
 * 03:40 UTC: cinco minutos despues de la purga del historico de errores, en el
 * mismo hueco sin nada mas corriendo.
 */
ScheduledTaskOutput::toLog(Schedule::command('sanctum:prune-expired', ['--hours' => 24])
    ->dailyAt('03:40')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * El motivo de las concesiones de soporte cerradas (bloque 11 de la 2.3.0,
 * tarea 11.3 C; RGPD art. 5.1.e, ADR-020).
 *
 * Vacia `support_grants.reason` pasados
 * `PRODUCT_SUPPORT_GRANT_REASON_RETENTION_DAYS` (90 de serie, minimo 30) desde
 * que la concesion se cerro. La concesion se sigue listando entera; el motivo
 * original sigue en el asiento `support_grant.granted`, que no se toca. Sin
 * asiento: es mantenimiento de una copia, como la purga de tokens.
 *
 * 03:45 UTC, en el mismo hueco que las otras dos limpiezas. La salida son
 * recuentos, nunca un motivo (regla dura 21).
 */
ScheduledTaskOutput::toLog(Schedule::command('product:support-grants:prune-reasons')
    ->dailyAt('03:45')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Cuentas de gestion activas sin uso (ADR-060, tarea 11.3 B).
 *
 *   management_accounts_dormant{role}
 *
 * Diaria, a las 05:00 UTC. No desactiva nada: una cuenta activa no se purga.
 * Cuenta las que llevan mas de `IDENTITY_DORMANT_ACCOUNT_DAYS` sin entrar
 * (`last_login_at`, o su alta si nunca entraron) para que alguien decida.
 * `product:doctor` lo dice tambien (`access.dormant_accounts`). La salida son
 * recuentos por rol (regla dura 21).
 */
ScheduledTaskOutput::toLog(Schedule::command('identity:dormant-accounts')
    ->dailyAt('05:00')
    ->withoutOverlapping()
    ->runInBackground());

/*
 * Asientos pendientes de paquetes de diagnostico (ADR-020, enmienda del
 * 14-10-2026; RL-04, regla dura 6).
 *
 * Con PostgreSQL caido, el paquete anonimizado de consola se entrega con su
 * asiento `diagnostics.bundle_generated` pendiente en un fichero del volumen de
 * ficheros generados. Esta tarea lo escribe en cuanto la base vuelve, con
 * `payload.deferred = true` y el instante original en `payload.generated_at`.
 * `product:diagnostics` hace lo mismo al arrancar.
 *
 * CADA CINCO MINUTOS porque el plazo entre «la base vuelve» y «el asiento
 * existe» es el que el cliente no ve, y `product:doctor` avisa a la hora. Sin
 * pendientes no toca la base: con la base caida y nada pendiente, ni un intento
 * de conexion. Con pendientes y la base caida, un intento cada cinco minutos,
 * acotado por el cortacircuitos (R3-CH-02).
 *
 * `withoutOverlapping` es higiene: el listener es idempotente por huella dentro
 * del candado de la cadena, asi que dos pasadas a la vez dejan una sola fila.
 * La salida son recuentos y, si falla, la clase de la excepcion.
 */
ScheduledTaskOutput::toLog(Schedule::command('product:diagnostics:record-pending')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground());
