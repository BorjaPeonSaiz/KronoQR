<?php

declare(strict_types=1);

namespace App\Support\Scheduling;

/**
 * Donde viven los bloqueos de `withoutOverlapping()` de las tareas programadas.
 *
 * ## Por que no en la cache de la aplicacion
 *
 * Un bloqueo de estos solo dice «esta tarea ya esta corriendo en este
 * contenedor», y el `scheduler` es uno por instalacion (ADR-017). Por defecto
 * Laravel los guarda en la cache, que en una instalacion real es Redis y
 * sobrevive al contenedor. Al parar el planificador, `schedule:work` espera a las
 * tareas en primer plano pero no a las de `runInBackground()`: mueren sin soltar
 * el suyo, y como la caducidad por defecto es de 24 horas, una tarea cortada por
 * una actualizacion o un corte de luz se saltaba todos sus turnos de ese dia.
 *
 * ## Por que un directorio de `/tmp` que se vacia al arrancar
 *
 * El bloqueo vive lo que vive aquello que describe. Recrear el contenedor se lo
 * lleva; un `stop` y `start` conserva `/tmp`, y por eso el `entrypoint.sh` de la
 * imagen PHP borra el directorio antes de lanzar `schedule:work`, cuando en el
 * contenedor no corre todavia ninguna tarea. Y no depende de Redis: un bloqueo
 * tomado con Redis caido no puede quedarse en un almacen y soltarse en otro.
 *
 * Consecuencia: `schedule:list` y `schedule:clear-cache` solo ven los bloqueos
 * desde dentro del contenedor `scheduler`.
 *
 * La ruta tambien esta escrita en el `entrypoint.sh`; `WorkerHealthchecksTest`
 * (Architecture) ata las dos copias.
 */
final class SchedulerLocks
{
    /** El almacen de `config/cache.php`. */
    public const string STORE = 'scheduler-locks';

    public const string PATH = '/tmp/kronoqr-scheduler-locks';
}
