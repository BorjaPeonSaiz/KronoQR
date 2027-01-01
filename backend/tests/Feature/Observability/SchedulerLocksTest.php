<?php

declare(strict_types=1);

use App\Support\Scheduling\SchedulerLocks;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/*
 * **UNA TAREA CORTADA AL PARAR EL PLANIFICADOR VUELVE A CORRER EN SU SIGUIENTE
 * TURNO** (RNF-D-01, RF-PR-04).
 *
 * `schedule:work` espera al parar a las tareas en primer plano, pero no a las de
 * `runInBackground()`: mueren con el contenedor y no llegan a soltar su bloqueo de
 * `withoutOverlapping()`, que por defecto dura 24 horas. Guardado en Redis
 * sobrevivia a la parada y la tarea se saltaba todos sus turnos de ese dia.
 *
 * El vaciado lo hace el *entrypoint* antes de arrancar `schedule:work`; que lo
 * haga, y en ese orden, lo ata `WorkerHealthchecksTest` (Architecture).
 */

/**
 * @return list<Event>
 */
function schedulerLocksEvents(): array
{
    resolve(Kernel::class)->bootstrap();

    return array_values(array_filter(
        resolve(Schedule::class)->events(),
        static fn (Event $event): bool => $event->withoutOverlapping,
    ));
}

/** Apunta el almacen de bloqueos a un directorio temporal y devuelve su ruta. */
function schedulerLocksDirectory(): string
{
    $path = sys_get_temp_dir().'/kronoqr-scheduler-locks-test-'.bin2hex(random_bytes(6));

    config()->set('cache.stores.'.SchedulerLocks::STORE.'.path', $path);
    config()->set('cache.stores.'.SchedulerLocks::STORE.'.lock_path', $path);
    Cache::forgetDriver(SchedulerLocks::STORE);

    return $path;
}

it('guarda los bloqueos en un almacen propio del contenedor, no en la cache de la aplicacion', function (): void {
    expect(config('cache.stores.'.SchedulerLocks::STORE))->toBe([
        'driver' => 'file',
        'path' => SchedulerLocks::PATH,
        'lock_path' => SchedulerLocks::PATH,
    ]);

    $events = schedulerLocksEvents();
    expect(count($events))->toBeGreaterThan(20);

    foreach ($events as $event) {
        $mutex = $event->mutex;
        assert($mutex instanceof CacheEventMutex);

        expect($mutex->store)->toBe(SchedulerLocks::STORE);
    }
})->group('RNF-D-01', 'RF-PR-04');

it('bloquea el solape mientras la tarea corre y no deja rastro al vaciar el directorio, como al arrancar', function (): void {
    $directory = schedulerLocksDirectory();

    try {
        foreach (schedulerLocksEvents() as $event) {
            // La tarea arranca y el contenedor se para antes de que suelte el bloqueo.
            expect($event->mutex->create($event))->toBeTrue()
                ->and($event->shouldSkipDueToOverlapping())->toBeTrue()
                ->and(Cache::has($event->mutexName()))->toBeFalse();
        }

        // Lo que hace el entrypoint del planificador antes de `schedule:work`.
        File::deleteDirectory($directory);

        foreach (schedulerLocksEvents() as $event) {
            expect($event->shouldSkipDueToOverlapping())->toBeFalse();
        }
    } finally {
        File::deleteDirectory($directory);
    }
})->group('RNF-D-01', 'RF-PR-04');
