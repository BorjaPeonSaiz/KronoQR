# KronoQR

**Control de presencia y registro horario con valor legal para hoteles, mediante tarjeta QR y tablet‑quiosco.**

![Versión](https://img.shields.io/badge/versión-2.3.1-1f6feb)
![PHP](https://img.shields.io/badge/PHP-8.4-777bb4)
![Laravel](https://img.shields.io/badge/Laravel-13-ff2d20)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-336791)
![Vue](https://img.shields.io/badge/Vue-3.5%20%2B%20TypeScript-42b883)
![Despliegue](https://img.shields.io/badge/despliegue-on--premise%20·%20Docker%20Compose-2496ed)

KronoQR es una aplicación web de **control de presencia y registro de jornada** para el sector hotelero. Los empleados fichan la entrada, la salida y las pausas escaneando una **tarjeta QR física** en una **tablet‑quiosco compartida**; el sistema calcula el tiempo trabajado y genera el registro horario que la legislación española exige conservar (art. 34.9 del Estatuto de los Trabajadores). Es un **producto licenciado on‑premise**: cada hotel lo instala en su propio servidor y funciona sin salida a internet.

---

## En 30 segundos

| | |
| --- | --- |
| **Autor** | Borja Peón Saiz · <borja.peon.saiz@gmail.com> |
| **Contexto** | Trabajo de Fin de Máster · Máster de Desarrollo con IA · BIG School · Módulo 12, Proyecto Final |
| **Qué es** | Producto completo e instalable: API, tres aplicaciones web (quiosco PWA *offline‑first*, panel de gestión y portal del empleado), instalador, actualizador, copias de seguridad y observabilidad |
| **Versión actual** | 2.3.1, publicada el 05-11-2026 ([CHANGELOG](CHANGELOG.md)) |
| **Probarlo** | En local con Docker: `make up` y `make seed` levantan el entorno completo con datos de prueba ([§8.1](#81-entorno-de-desarrollo)). La demostración pública (<https://kronoqr.kodigolab.es>) **está deshabilitada** ([§7.1](#71-despliegue-de-demostración-deshabilitado)) |
| **Repositorio** | <https://github.com/BorjaPeonSaiz/KronoQR> (público) |
| **Backend** | PHP 8.4 · Laravel 13 · PostgreSQL 17 · Redis 7 · Reverb (WebSocket) · Horizon |
| **Frontend** | Vue 3.5 · TypeScript estricto · Vite · Tailwind 4 · Pinia · Dexie (IndexedDB) · ZXing |
| **Arquitectura** | Monolito modular hexagonal · DDD táctico · CQRS‑lite · 8 módulos con fronteras verificadas por Deptrac · 62 ADR |
| **Infraestructura** | Docker Compose · Nginx · GitHub Actions · GHCR · Prometheus, Grafana, Loki, Tempo, Alertmanager |
| **Calidad** | 8 002 pruebas etiquetadas con su requisito en la 2.3.0 (8 008 en la 2.3.1) · 174 de 175 requisitos con prueba automática · cobertura del dominio 96,78 % y del backend 94,7 % · MSI 91,5 % · PHPStan nivel 9 sin baseline (medidas de la 2.3.0) |
| **Cómo se construyó** | Con Claude Code: 21 reglas duras en `CLAUDE.md`, 11 agentes especializados, 6 skills y un plan por tareas escrito antes de la primera línea ([§2](#2-cómo-se-ha-construido-desarrollo-asistido-por-ia)) |
| **Usuario y contraseña de prueba** | Los del entorno de desarrollo están en [§7.2](#72-entorno-de-desarrollo-semilla). Los datos de acceso a la demostración se enviaron en el formulario de entrega del máster, no en este repositorio público. Ver [§7](#7-probarlo-demostración-y-usuarios-de-prueba) |
| **Vídeo** | El enlace al vídeo se envía en el formulario de entrega del máster. |

### Puntos técnicos destacados

- **Registro con valor probatorio, no un CRUD.** Nada se borra ni se sobrescribe: las correcciones crean una versión nueva con autor, momento y motivo, y toda acción con relevancia legal queda en un `audit_log` solo‑append **encadenado por hash**. Las invariantes críticas las garantiza la propia base de datos: un único turno abierto por empleado (índice único parcial) y tramos sin solape (`EXCLUDE USING gist` sobre `tstzrange`).
- **Offline‑first.** El quiosco nunca bloquea al empleado: sin red, con desfase de reloj o con el padrón desactualizado, encola en IndexedDB, confirma en local y sincroniza después. Todo fichaje es **idempotente por `scan_id`** (UUID v7).
- **Seguridad desde el diseño.** QR firmado con HMAC y sin datos personales, rechazos genéricos y de tiempo constante, 2FA para la gestión, RBAC con ámbito por departamento y una **prueba de autorización negativa por rol en cada endpoint**. Modelo de amenazas STRIDE, revisión OWASP ASVS, autoevaluación OWASP SAMM 2.0 y SBOM por versión.
- **Contrato primero.** `openapi.yaml` es la fuente de verdad: las pruebas de contrato lo verifican y el cliente HTTP de las SPA se genera de él.
- **Trazabilidad requisito → prueba.** Cada prueba lleva los requisitos que cubre y la CI falla si un requisito implementado no tiene prueba.
- **Producto instalable, no un prototipo.** Instalador autónomo con comprobación previa, asistente de puesta en marcha, actualización lado a lado con vuelta atrás automática, copias cifradas con simulacro de restauración, licencia verificada en local y marca blanca. La demostración pública, hoy deshabilitada, fue una instalación real hecha con el mismo paquete que recibe un cliente.
- **Verificación honesta.** La verificación pre‑release de la 2.1.0 terminó en **NO‑GO**; la 2.2.0 es el resultado del plan de correcciones que salió de ella, ejecutado en 25 bloques ([§3](#3-calidad-pruebas-y-seguridad)).

> Las secciones que pide la documentación del proyecto final (descripción general, stack, instalación y ejecución, estructura, funcionalidades y usuario de prueba) están todas en el índice. Además se añaden la calidad, la seguridad y el índice de la documentación.

---

## Índice

1. [Descripción general](#1-descripción-general)
2. [Cómo se ha construido: desarrollo asistido por IA](#2-cómo-se-ha-construido-desarrollo-asistido-por-ia)
3. [Calidad, pruebas y seguridad](#3-calidad-pruebas-y-seguridad)
4. [Funcionalidades principales](#4-funcionalidades-principales)
5. [Arquitectura](#5-arquitectura)
6. [Stack tecnológico](#6-stack-tecnológico)
7. [Probarlo: demostración y usuarios de prueba](#7-probarlo-demostración-y-usuarios-de-prueba)
8. [Instalación y ejecución](#8-instalación-y-ejecución)
9. [Estructura del proyecto](#9-estructura-del-proyecto)
10. [Documentación de referencia](#10-documentación-de-referencia)

---

## 1. Descripción general

KronoQR es una aplicación web de **control de presencia y registro de jornada** pensada para el sector hotelero. Los empleados fichan la entrada, la salida y las pausas escaneando una **tarjeta QR física** en una **tablet‑quiosco compartida**. El sistema calcula el tiempo trabajado, admite varios tramos por jornada y genera el registro horario que la legislación española exige conservar (art. 34.9 del Estatuto de los Trabajadores).

### 1.1 Modelo de producto

KronoQR es un **producto licenciado on‑premise**: el mismo software se vende a hoteles distintos y **cada cliente lo instala en su propio servidor**. No hay SaaS, ni multi‑tenencia, ni componentes alojados por el fabricante, y el sistema funciona **íntegramente sin salida a internet** (la licencia se verifica en local).

### 1.2 Principios de diseño

| Principio | Consecuencia en el producto |
| --- | --- |
| **Es un registro con valor probatorio, no un CRUD** | Nada se borra ni se sobrescribe: las correcciones crean una versión nueva con autor, momento y motivo. Toda acción con relevancia legal queda en un `audit_log` solo‑append encadenado por hash. Retención legal de 4 años. |
| **La amenaza real es el préstamo de credencial** | El QR va firmado con HMAC (`FH1.<key_id>.<token>.<sig>`), sin datos personales ni identificadores secuenciales. Los patrones anómalos de uso generan incidencias para revisión humana. |
| **El quiosco nunca bloquea al empleado** | *Offline‑first*: sin red, con desfase de reloj o con el padrón desactualizado, el quiosco encola, confirma en local y, si algo no cuadra, abre una incidencia. Todo fichaje es idempotente por `scan_id` (UUID v7). |
| **Nada específico de un cliente vive en el código** | Marca, umbrales legales, idiomas y funcionalidades son configuración. Los umbrales de descanso, jornada máxima, pausas y retención se leen de un **perfil de cumplimiento** (se entrega el español de serie). |
| **La licencia jamás bloquea el registro** | Al caducar se degradan funciones accesorias, nunca el fichaje ni el acceso a los registros legales. |
| **Cero biometría y sin dependencia del correo** | La credencial es una tarjeta impresa (con PIN de respaldo). El empleado accede a su portal con código de empleado y PIN; el correo es opcional. |

### 1.3 Usuarios del sistema

| Perfil | Aplicación | Qué hace |
| --- | --- | --- |
| Empleado | Quiosco · Portal | Ficha con su tarjeta (o PIN) y consulta y descarga su propio registro. |
| Responsable de departamento | Panel | Supervisa la presencia de su equipo, corrige fichajes y resuelve incidencias. |
| RRHH / Administración | Panel | Gestiona plantilla, contratos, ausencias, credenciales, quioscos, informes y configuración. |
| Auditor / Inspección | Panel | Consulta y exporta el registro legal. |
| IT del cliente | Scripts de operación | Instala, actualiza, respalda y diagnostica la instalación. |

---

## 2. Cómo se ha construido: desarrollo asistido por IA

El proyecto es el trabajo final de un máster de desarrollo con IA, y la forma de construirlo es parte del resultado. Todo el código se ha escrito con Claude Code a partir de una especificación y un plan de implementación redactados antes de la primera línea, con un andamiaje de tres capas:

- [`CLAUDE.md`](CLAUDE.md): contexto permanente con 21 reglas duras (dominio puro, UTC, nada se borra, idempotencia por `scan_id`, cero biometría…) que se cargan en cada sesión.
- **11 agentes** especializados en [`.claude/agents/`](.claude/agents/) (arquitecto de dominio, backend, tres frontends, QA, DevOps, producto, UI/UX, y dos de solo lectura: revisor de código y seguridad/cumplimiento) y **6 skills** en [`.claude/skills/`](.claude/skills/) con los procedimientos repetibles (caso de uso nuevo, endpoint, regla de negocio, migración segura, informe, revisión de cumplimiento).
- **Plan por tareas** ([`docs/02`](docs/02-stack-tecnologico-y-plan-implementacion.md) §11 y [`plan implementacion/`](plan%20implementacion/)) donde cada tarea indica su agente, su skill y las pruebas exigidas; [`HANDOFF.md`](HANDOFF.md) conserva el estado entre sesiones.

Cada versión pasa además por una verificación completa con los agentes en modo solo lectura. La de la 2.1.0 terminó en NO-GO y la 2.2.0 es el resultado del plan de correcciones que salió de ella ([§3](#3-calidad-pruebas-y-seguridad)).

Herramientas de desarrollo con IA: Claude Code (agentes, skills, `CLAUDE.md`, `HANDOFF.md`) · Engram (memoria local entre sesiones).

---

## 3. Calidad, pruebas y seguridad

- **Pirámide de pruebas completa**: unitarias de dominio (milisegundos, sin base de datos), integración contra PostgreSQL real, feature/API, contrato contra `openapi.yaml`, arquitectura, mutación, E2E con Playwright, cámara simulada y la CSP de producción, accesibilidad con axe y carga con k6 (objetivo de diseño: 50 fichajes/s con p95 < 150 ms, pendiente de medir en el hardware de referencia). En la 2.3.1, **8 008 pruebas etiquetadas** con el requisito que cubren (7 549 de Pest, 452 de Playwright y 7 escenarios de k6); en la 2.3.0 eran 8 002 (7 543, 452 y 7). Con los *datasets*, la medida de cobertura de la 2.3.0 ejecutó 13 562 pruebas de Pest, y la suite unitaria del dominio corre 5 294 pruebas en 3,4 s (en la 2.2.0: 5 582 pruebas etiquetadas y 9 254 casos de Pest).
- **Autorización negativa por rol en cada endpoint**: cada policy tiene su prueba de que un rol no autorizado recibe 403, y una matriz generada del router prueba cada ruta con cada rol.
- **Trazabilidad requisito → prueba**: cada prueba se etiqueta con los requisitos que cubre (`->group('RN-05', 'RF-AT-08')`) y `qa:traceability --check` falla en la CI si un requisito implementado no tiene prueba ([`docs/trazabilidad-pruebas.md`](docs/trazabilidad-pruebas.md)). De los 175 requisitos del catálogo, 174 tienen prueba automática; el otro (RNF‑M‑05, presupuesto de deuda técnica) se verifica por revisión.
- **Umbrales y medidas de la 2.3.0** (última versión medida; la 2.3.1 es una versión de corrección): PHPStan nivel 9 sin baseline y Deptrac con 0 violaciones; cobertura del dominio 96,78 % (umbral 90 %) y del backend 94,7 % (umbral 75 %); cobertura de sentencias del frontend entre el 89 % y el 98 % según la aplicación (umbral 70 %); MSI global 91,5 % (umbral 80 %); 0 hallazgos en ShellCheck, Semgrep y gitleaks (2 201 commits), y 0 vulnerabilidades altas o críticas de Trivy en las imágenes publicadas. Medidas en la CI de la etiqueta y en la nocturna sobre el commit publicado. En la 2.2.0 eran 95,99 %, 93,3 % y 88,22 % de MSI sobre el dominio.
- **Pipeline de CI** en ocho etapas: lint y tipos → arquitectura → unitarias y mutación de lo cambiado → trazabilidad → integración y contrato → seguridad → frontend → E2E → instalación limpia desde el paquete de entrega y actualización desde la versión anterior.
- **Seguridad**: modelo de amenazas STRIDE, revisión interna OWASP ASVS, autoevaluación OWASP SAMM 2.0 con evidencia ([`docs/07-seguridad-madurez-y-amenazas.md`](docs/07-seguridad-madurez-y-amenazas.md)), SBOM CycloneDX por versión y política de divulgación en [`SECURITY.md`](SECURITY.md).
- **Verificación pre-release** (registros en la etiqueta [`v2.3.1`](https://github.com/BorjaPeonSaiz/KronoQR/tree/v2.3.1/docs/verificacion)): la de la 2.1.0, con los agentes en modo solo lectura, terminó en **NO-GO** (7 bloqueantes, 91 altos y 181 medios con todas las herramientas en verde). De ella salió el plan de correcciones de la 2.2.0, ejecutado en 25 bloques con su rama, sus revisiones y su CI completa; una re-verificación a mitad del plan añadió los bloques 15 a 22. La [verificación final](https://github.com/BorjaPeonSaiz/KronoQR/blob/v2.3.1/docs/verificacion/2.2.0-verificacion-final-resumen.md) sobre `main` cerró con 0 críticos y 0 altos de seguridad y 0 bloqueantes del revisor. **Queda pendiente**, y lo dice el propio informe: la prueba en tablet real, la validación jurídica, la revisión externa de seguridad y los hallazgos altos no de seguridad diferidos a la 2.2.x. La 2.3.0 salió de un nuevo plan de correcciones, y su verificación final está en curso ([`docs/verificacion/`](docs/verificacion/)): con 4 de 14 pasos hechos, registra 56 hallazgos, ninguno crítico ni bloqueante (🔴) y 8 altos o importantes (🟠).
- **Versionado** SemVer con `CHANGELOG.md` generado desde commits convencionales; la publicación se dispara al etiquetar `vX.Y.Z`.

---

## 4. Funcionalidades principales

Los identificadores entre paréntesis remiten a los requisitos de [`docs/01-especificaciones-proyecto.md`](docs/01-especificaciones-proyecto.md).

### 4.1 Fichaje (quiosco)

- **Escaneo continuo por cámara**, sin interacción: el primer escaneo abre turno, el siguiente lo cierra y calcula la duración (RF‑AT‑01…03).
- **Jornada partida** con tramos ilimitados y **fichaje de pausa** diferenciado del fin de turno (RF‑AT‑04, RF‑AT‑12).
- **Turnos que cruzan la medianoche** como un único tramo, atribuido a la jornada de su hora de inicio (RF‑AT‑08).
- Confirmación **visual y sonora** con nombre, acción, hora y total del día; **antirrebote** configurable (RF‑AT‑05/06).
- **PIN de 6 u 8 dígitos** (configurable) como respaldo cuando falta la tarjeta, marcado para revisión; un PIN rechazado de quien puede fichar abre incidencia (RF‑AT‑11, RN‑19).
- **Modo offline**: cola persistente en IndexedDB, padrón cacheado y cifrado, sincronización automática con *backoff* e idempotencia por `scan_id` (RF‑KI‑03/04, RF‑AT‑07).
- **Doble marca de tiempo** (`occurred_at` / `recorded_at`) y aceptación con incidencia ante desfase de reloj (RF‑AT‑09/10).
- PWA a pantalla completa con *wake lock*, multiidioma, accesibilidad AA, emparejamiento por código, token de dispositivo que rota en el latido, aviso de privacidad configurable, pantalla de diagnóstico y ventana de actualización configurable (RF‑KI‑*, RF‑PD‑06).

### 4.2 Credenciales QR

- Payload **opaco y firmado con HMAC**, sin PII; rechazos **genéricos y de tiempo constante** (RF‑QR‑01/02).
- Emisión, revocación y reemisión inmediata; **tarjetas imprimibles en PDF** (formato tarjeta y A4 masivo) con QR de corrección Q (RF‑QR‑03…05).
- Registro de entrega auditado y **panel de estado** de credenciales (RF‑QR‑06/08).
- **Rotación de la clave de firma con solape** para reimprimir de forma progresiva (RF‑QR‑07).

### 4.3 Panel de gestión

- **Presencia en tiempo real** por WebSocket, con filtros por departamento y estado (RF‑PA‑01/02).
- **Detalle de jornada** con tramos, totales, incidencias y correcciones (RF‑PA‑03).
- **Correcciones trazadas** con motivo obligatorio de catálogo: nunca sobrescriben, crean versión nueva y asiento de auditoría (RF‑PA‑04).
- **Bandeja de incidencias** asignada al responsable: turnos abiertos anómalos, desfases de reloj, fichajes por PIN, patrones anómalos de uso de credencial (RF‑PA‑05, RF‑PR‑01, RF‑PR‑06).
- **Vista de cumplimiento**: descanso entre jornadas, jornada máxima, pausas y exceso semanal según el perfil configurado (RF‑PA‑06).
- **Salud de quioscos**: último latido, versión, cola offline y batería (RF‑PA‑07).
- Gestión de **empleados, departamentos, contratos historizados, ausencias** e importación masiva CSV/XLSX con simulación; marca informativa de teletrabajo (RF‑GP‑*).
- **Control de acceso**: RBAC (`admin`, `rrhh`, `responsable_departamento`, `auditor`, `empleado`, `kiosk`), ámbito por departamento y 2FA obligatorio para los cuatro roles de gestión (RF‑ID‑01…03).
- **Cuentas de gestión** desde el panel: alta con contraseña temporal, cambio obligado en el primer acceso, reautenticación para las acciones sensibles y responsable de cada departamento con asiento de auditoría (RF‑ID‑10, ADR‑051).

### 4.4 Informes y exportaciones

- Horas por empleado y por departamento, **trabajadas frente a contratadas** con desviación (RF‑IN‑01…03).
- Exportación **CSV, XLSX y PDF sellado** (sello temporal, emisor y hash del contenido) (RF‑IN‑04).
- **Exportación normalizada para la Inspección de Trabajo**, con correcciones y motivos (RF‑IN‑05).
- Informes voluminosos **en diferido** con enlace de descarga de un solo uso y **exportación configurable para nómina** (RF‑IN‑06/07).
- **Cuadro de impacto y adopción** con doce indicadores y comparación entre periodos (RF‑IN‑08).

### 4.5 Portal del empleado

- Acceso con **código de empleado y PIN**, sin correo; rate limiting, bloqueo por intentos del empleado y bloqueo por origen (RF‑ID‑05/06, ADR‑050).
- Consulta de jornadas y tramos propios y **descarga del histórico en CSV o PDF sellado**, con ámbito exclusivo de lectura (`self:read`); «Salir» cierra la sesión también en el servidor (RF‑ID‑05, RF‑ID‑07).
- Accesible desde la red interna por defecto; el cliente puede abrirlo a internet, y entonces se recomienda el PIN de 8 dígitos (RF‑ID‑08, ADR‑050).

### 4.6 Cumplimiento legal y privacidad

- **Auditoría solo‑append encadenada por hash**, verificable con `compliance:verify-audit-chain`; el usuario de base de datos de la aplicación no tiene `UPDATE` ni `DELETE` sobre ella.
- **Retención** según el perfil (4 años en España) con purga confirmada por un responsable e informe de lo purgado (RF‑PR‑03).
- **Reconciliación nocturna** de los totales diarios contra los eventos origen, con alerta si divergen (RF‑PR‑02).
- **Conciliación diaria y semanal del registro horario con su auditoría**: una edición directa de los tramos en la base de datos sale como alerta crítica (ADR‑057 §4).
- Aviso de privacidad (art. 13 RGPD) en el quiosco; ningún nombre de empleado en logs técnicos.

### 4.7 Producto instalable

- **Configuración sin código** con catálogo, cascada y auditoría; **perfiles de cumplimiento** gestionables (RF‑PD‑01, RF‑PD‑07).
- **Instalador autónomo** con comprobación previa y **asistente de puesta en marcha** (RF‑PD‑02/03).
- **Licencia firmada** con verificación local y **degradación honesta** que nunca bloquea el registro (RF‑PD‑04/05).
- **Marca blanca** en las tres aplicaciones, las tarjetas y los PDF (RF‑PD‑08).
- **Paquete de diagnóstico anonimizado**, comprobación de salud `product:doctor` e **histórico de errores** agrupado por huella (RF‑PD‑09, RF‑PD‑13, RF‑PD‑15).
- **Actualización asistida** lado a lado entre versiones no consecutivas, con vuelta atrás automática; **versiones inmutables** con imágenes fijadas por digest (RF‑PD‑10, ADR‑053, ADR‑054).
- **Acceso de soporte** del fabricante solo con concesión expresa, temporal, acotada y auditada (RF‑PD‑11).
- **Exportación íntegra** de los datos del cliente en formato abierto y **telemetría opcional, desactivada por defecto** (RF‑PD‑12/14).
- **Copias de seguridad** diarias y archivado WAL cifrados, autenticados y verificados, con un rol de base de datos de solo lectura y simulacro de restauración (RF‑PR‑04).

---

## 5. Arquitectura

**Monolito modular con arquitectura hexagonal** (puertos y adaptadores), DDD táctico en el núcleo, CQRS‑lite para lectura y eventos de dominio internos. Un único artefacto desplegable con Docker Compose.

```mermaid
graph TB
    subgraph TABLET["Tablet en modo quiosco"]
        PWA["PWA Quiosco<br/>Vue 3 · ZXing · Dexie"]
    end
    subgraph DESK["Navegador"]
        ADMIN["Panel de gestión<br/>Vue 3"]
        PORTAL["Portal del empleado<br/>Vue 3"]
    end
    subgraph SERVER["Servidor del cliente (Docker Compose)"]
        NGINX["Nginx<br/>TLS · estáticos · rate limiting"]
        API["API Laravel 13<br/>PHP 8.4‑FPM"]
        WORKER["Horizon<br/>colas: proyecciones, informes, PDF"]
        SCHED["Scheduler<br/>reconciliación, incidencias, retención, copias"]
        WS["Reverb<br/>WebSocket"]
        PG[("PostgreSQL 17")]
        REDIS[("Redis 7")]
        OBS["Prometheus · Grafana · Loki<br/>Tempo · Alertmanager"]
    end
    PWA -->|HTTPS · token de dispositivo| NGINX
    ADMIN -->|HTTPS · Sanctum + 2FA| NGINX
    PORTAL -->|HTTPS · ámbito self:read| NGINX
    ADMIN <-->|WSS| WS
    NGINX --> API
    API --> PG
    API --> REDIS
    API -.->|eventos| WS
    WORKER --> PG
    WORKER --> REDIS
    SCHED --> API
    API --> OBS
```

El backend se organiza en ocho módulos con fronteras verificadas por Deptrac:

| Módulo | Responsabilidad |
| --- | --- |
| `Attendance` | **Núcleo.** Fichajes, tramos (`ShiftEntry`), jornadas (`WorkDay`) y correcciones. |
| `Compliance` | Auditoría encadenada, incidencias, retención y exportación legal. |
| `Workforce` | Empleados, departamentos, centro, contratos y ausencias. |
| `Identity` | Usuarios, roles, permisos, credenciales QR, PIN y tokens de dispositivo. |
| `Reporting` | Proyecciones de lectura, informes y exportaciones. |
| `Kiosk` | Dispositivos, emparejamiento, sincronización por lotes y telemetría de salud. |
| `Product` | Configuración de instalación, perfiles de cumplimiento, marca blanca, licencia, diagnóstico y soporte. |
| `Shared` | Objetos de valor comunes, puertos transversales (`Clock`, proveedores de configuración) y contratos de eventos. |

Cada módulo sigue la misma disposición interna: `Domain/` (puro, sin framework) → `Application/` (casos de uso y puertos) → `Infrastructure/` (Eloquent, adaptadores, proyecciones) + `Http/` (controladores, requests, recursos, policies). Las decisiones que justifican este diseño están en [`docs/adr/`](docs/adr/) (62 ADR).

---

## 6. Stack tecnológico

### 6.1 Backend

| Componente | Tecnología |
| --- | --- |
| Lenguaje y framework | **PHP 8.4** · **Laravel 13** |
| Autenticación | Laravel Sanctum (tokens *bearer* con ámbitos, sin cookies) + `pragmarx/google2fa` (2FA de los roles de gestión) |
| Autorización | Policies + `spatie/laravel-permission` (RBAC con ámbito por departamento) |
| Colas | Redis + **Laravel Horizon** |
| Tiempo real | **Laravel Reverb** (WebSocket), con *fallback* a sondeo |
| Tareas programadas | Laravel Scheduler |
| QR y PDF | `endroid/qr-code` · `spatie/laravel-pdf` (Browsershot) para tarjetas e informes sellados |
| Exportaciones | `spatie/simple-excel` en streaming (CSV, XLSX) |
| Licencia | `ext-sodium` (firma ed25519, verificación local) |
| Trazas | OpenTelemetry PHP |

### 6.2 Datos

| Componente | Uso |
| --- | --- |
| **PostgreSQL 17** | Registro legal. Las invariantes críticas se garantizan en la propia base: un único turno abierto por empleado (índice único parcial) y tramos sin solape (`EXCLUDE USING gist` sobre `tstzrange`). Instantes en `TIMESTAMPTZ` (UTC), `audit_log` particionado, archivado WAL cifrado. Tres roles con credencial (aplicación, migración y copia de solo lectura), cada uno solo en el contenedor que lo necesita. |
| **Redis 7** | Colas, caché, rate limiting y sesiones. |

### 6.3 Frontend

| Componente | Tecnología |
| --- | --- |
| Framework | **Vue 3.5** (Composition API, `<script setup lang="ts">`) |
| Lenguaje | **TypeScript** en modo estricto, sin `any` |
| Build y estilos | Vite · Tailwind CSS 4 |
| Estado y rutas | Pinia · Vue Router |
| Cliente HTTP | Generado desde el contrato OpenAPI |
| Escaneo QR (quiosco) | `@zxing/browser` + `@zxing/library` |
| PWA y cola offline (quiosco) | `vite-plugin-pwa` + Workbox · **Dexie** (IndexedDB) |
| Internacionalización | `vue-i18n`: español e inglés traducidos; **activo de serie, solo español**, y el inglés se activa por configuración (`LOCALE_AVAILABLE`) |
| Panel | TanStack Query + TanStack Virtual · ECharts |
| Paquete compartido | `packages/web-kit`: tokens visuales `--kq-*`, cálculo de totales, fechas, marca blanca y componentes comunes (npm workspaces, ADR‑036) |

### 6.4 Infraestructura, calidad y observabilidad

| Ámbito | Herramientas |
| --- | --- |
| Contenedores | Docker · Docker Compose v2 (desarrollo y producción) |
| Borde HTTP | Nginx sin privilegios (uid 101) + PHP‑FPM con pool ajustable (`PHP_FPM_MAX_CHILDREN`) |
| Observabilidad | Prometheus · Grafana · Loki · Tempo · Alertmanager · blackbox‑exporter · node‑exporter |
| Pruebas | **Pest** (unitarias, integración, feature, contrato, arquitectura y mutación con `--mutate`) · Spectator (contrato OpenAPI) · Vitest · **Playwright** con cámara simulada y axe · k6 (carga) |
| Calidad estática | Pint (preset `laravel`) · **PHPStan nivel 9** · Deptrac · Rector · ESLint · `vue-tsc` · ShellCheck · shfmt · Redocly |
| Seguridad | Semgrep · gitleaks · Trivy · `composer audit` / `npm audit` · SBOM CycloneDX |
| CI/CD | GitHub Actions (`ci.yml`, `release.yml`, `load-test.yml`, `backup-drill.yml`) · imágenes en GHCR, inmutables y fijadas por digest en el paquete (ADR‑053) |
| Desarrollo con IA | Claude Code (agentes, skills, `CLAUDE.md`, `HANDOFF.md`) · Engram (memoria local entre sesiones) |

---

## 7. Probarlo: demostración y usuarios de prueba

### 7.1 Despliegue de demostración (deshabilitado)

> **La demostración pública está deshabilitada** y sus direcciones no responden. Para probar el producto, levanta el entorno de desarrollo ([§8.1](#81-entorno-de-desarrollo)) con las cuentas de [§7.2](#72-entorno-de-desarrollo-semilla). Lo que sigue describe la demostración tal como funcionaba.

| Aplicación | Dirección | Acceso |
| --- | --- | --- |
| **Panel de gestión** | <https://kronoqr.kodigolab.es/admin/> | El usuario y la contraseña se envían en el formulario de entrega del máster, no en este repositorio público. La cuenta tiene segundo factor: el panel pide un código de 6 dígitos que genera el móvil del alumno; su teléfono va también en el formulario de entrega para solicitárselo en el momento de entrar. |
| Portal del empleado | <https://kronoqr.kodigolab.es/portal/> | Con el código de empleado y el PIN de cualquier empleado dado de alta desde el panel (en la ficha del empleado se asigna el PIN). |
| Quiosco de fichaje | <https://kronoqr.kodigolab.es/kiosk/> | No tiene usuario: necesita emparejarse desde el panel. Al abrirlo muestra un código de 6 dígitos que se teclea en el panel (*Quioscos → «Vincular quiosco»*). Después ficha con una tarjeta impresa desde el panel o con código de empleado y PIN. |
| Estado de la API | <https://kronoqr.kodigolab.es/api/v1/health> | Público; muestra la versión desplegada. |

- **Dirección:** <https://kronoqr.kodigolab.es>.
- **Versión:** la entregada al máster fue la **2.2.0** (la publicaba [`/api/v1/health`](https://kronoqr.kodigolab.es/api/v1/health)). Se instaló con la 2.1.0 y se actualizó con `update.sh` lado a lado.
- Es una instalación real hecha con el mismo paquete y el mismo `install.sh` que recibe un cliente, en un servidor Linux con Docker. La instalación paso a paso está en [`docs/cliente/instalacion.md`](docs/cliente/instalacion.md).
- Es una cuenta de demostración sobre datos ficticios. El uso diario está en la [guía del panel para RRHH](docs/cliente/guia-rrhh.md) y la [guía del portal del empleado](docs/cliente/guia-portal-empleado.md).

### 7.2 Entorno de desarrollo (semilla)

`make seed` carga estas cuentas, que solo existen en desarrollo (el instalador de producción no las crea):

| Rol | Usuario | Contraseña |
| --- | --- | --- |
| Administrador | `admin@kronoqr.test` | `kronoqr-dev-only` |
| RRHH | `rrhh@kronoqr.test` | `kronoqr-dev-only` |
| Auditor | `auditor@kronoqr.test` | `kronoqr-dev-only` |
| Responsable de departamento | uno por departamento, p. ej. `cocina@kronoqr.test` (ver [`UserSeeder.php`](backend/database/seeders/UserSeeder.php)) | `kronoqr-dev-only` |
| Empleado (portal y quiosco) | cualquier código de empleado de la semilla | PIN `246813` |

Los cuatro roles de gestión (`admin`, `rrhh`, `auditor` y `responsable_departamento`) tienen 2FA obligatorio: en el primer acceso el panel muestra el QR para la aplicación de autenticación.

---

## 8. Instalación y ejecución

Hay tres escenarios: el **despliegue de demostración**, hoy deshabilitado ([§7.1](#71-despliegue-de-demostración-deshabilitado)), el **entorno de desarrollo** (este repositorio) y la **instalación en el servidor de un cliente** (el paquete de entrega de cada versión).

### 8.1 Entorno de desarrollo

#### Requisitos previos

- **Docker** 24 o superior con **Compose v2** (en Windows, Docker Desktop con backend WSL 2).
- **GNU Make** y un shell POSIX (en Windows, Git Bash).
- **Git**.
- **Node.js 24 o superior** solo si se quieren ejecutar las herramientas de las SPA desde el host; los contenedores `node-*` ya traen su propio Node.

> PHP no hace falta en el host: PHP 8.4 y sus extensiones viven en el contenedor `app`, y todas las herramientas del backend se lanzan a través de `make`.

#### Puesta en marcha

```bash
git clone https://github.com/BorjaPeonSaiz/KronoQR.git kronoqr
cd kronoqr

make up      # Crea .env desde .env.example si no existe, construye y levanta los servicios
make ps      # Comprueba que todos los servicios están sanos
make seed    # Aplica migraciones y carga la semilla de desarrollo
```

La primera ejecución de `make up` construye las imágenes e instala las dependencias del workspace de npm dentro de un volumen de Docker, por lo que tarda varios minutos; las siguientes son inmediatas e idempotentes.

La **semilla de desarrollo** crea un centro, unos 250 empleados y 90 días de fichajes **con casos límite deliberados**: turnos nocturnos, cambios de horario (DST), olvidos de fichaje y correcciones. Incluye las cuentas de gestión y el PIN de empleado de [§7.2](#72-entorno-de-desarrollo-semilla).

#### Servicios y direcciones

| Servicio | URL |
| --- | --- |
| Panel de gestión | <https://localhost/admin/> |
| Quiosco | <https://localhost/kiosk/> |
| Portal del empleado | <https://localhost/portal/> |
| API (salud / preparación) | <https://localhost/api/v1/health> · <https://localhost/api/v1/ready> |
| Mailpit (correo de pruebas) | <http://localhost:8025> |
| Grafana | <http://localhost:3000> |
| Prometheus | <http://localhost:9090> |
| Alertmanager | <http://localhost:9093> |

El certificado TLS de desarrollo es autofirmado: acéptalo en el navegador o usa `curl -k`. PostgreSQL (5432), Redis (6379) y los servidores Vite (5173–5175) se publican solo en `127.0.0.1`.

Servicios de Compose en desarrollo: `app`, `nginx`, `postgres`, `redis`, `horizon`, `reverb`, `scheduler`, `node-kiosk`, `node-admin`, `node-portal`, `mailpit`, `prometheus`, `alertmanager`, `grafana`, `loki`, `tempo`, `blackbox-exporter` y `node-exporter`.

#### Comandos habituales

`make help` lista todos los objetivos. Los más usados:

| Comando | Qué hace |
| --- | --- |
| `make up` / `make down` | Levanta el entorno / lo para conservando los datos |
| `make build` | Reconstruye las imágenes (tras tocar un Dockerfile) |
| `make logs` / `make shell` | Sigue los logs / abre una shell en el contenedor `app` |
| `make migrate` / `make seed` | Aplica migraciones con el rol de migración / carga la semilla |
| `make test` | Toda la suite del backend |
| `make test-unit` | Dominio puro, sin base de datos, con presupuesto de duración |
| `make test-integration` · `make test-contract` · `make test-arch` | Integración contra PostgreSQL real · contrato OpenAPI y feature · arquitectura |
| `make quality` | ShellCheck/shfmt + Redocly + Pint + PHPStan 9 + Deptrac + Rector (informativo) |
| `make coverage` | Cobertura: dominio ≥ 90 %, global ≥ 75 % |
| `make mutate` / `make mutate-changed` | Mutación del dominio (MSI ≥ 80 %) / solo de lo cambiado |
| `make e2e` | Playwright: quiosco con cámara simulada, panel y portal |
| `make traceability-check` | Falla si un requisito implementado no tiene prueba |
| `make sast` · `make secrets-scan` · `make trivy-fs` | Análisis estático, secretos e imágenes/dependencias |
| `make backup` · `make restore-drill` | Copia cifrada verificada · simulacro de restauración |
| `make clean` | Para el entorno y **borra los volúmenes de datos** |

Cada SPA tiene además sus propios scripts (`npm run dev`, `type-check`, `lint`, `test:unit`, `build`, `api:generate`), descritos en su README: [`frontend-kiosk`](frontend-kiosk/README.md), [`frontend-admin`](frontend-admin/README.md), [`frontend-portal`](frontend-portal/README.md) y [`packages/web-kit`](packages/web-kit/README.md).

### 8.2 Instalación en el servidor del cliente

La instalación de producción la realiza el personal de IT del hotel **sin intervención del fabricante**, a partir del paquete `kronoqr-<versión>.tar.gz` que publica cada versión (imágenes en GHCR). La guía completa, con capturas y resolución de problemas, está en [`docs/cliente/instalacion.md`](docs/cliente/instalacion.md) (también [en inglés](docs/cliente/en/)).

#### Requisitos del servidor

| Recurso | Mínimo (≤ 100 empleados) | Recomendado (≤ 500) |
| --- | --- | --- |
| CPU | 2 núcleos | 4 núcleos |
| RAM | 4 GB | 8 GB |
| Disco | 40 GB SSD | 100 GB SSD |
| Sistema | Linux con Docker 24+ y Compose v2 | Ídem |
| Red | Alcanzable desde la red interna; salida a internet **opcional** | Ídem |

No existe instalador de Windows (ADR‑022): en infraestructuras Windows se instala sobre una máquina virtual Linux. Los puntos de fichaje son tablets Android 10+ con cámara trasera con autoenfoque, en modo quiosco gestionado por el cliente.

#### Procedimiento resumido

```bash
tar xzf kronoqr-2.3.1.tar.gz && cd kronoqr-2.3.1

# 1. Certificado TLS, legible por el borde sin privilegios (uid 101)
cp /ruta/certificado.crt certs/tls.crt && cp /ruta/clave.key certs/tls.key
sudo chown 101:101 certs/tls.crt certs/tls.key
sudo chmod 0444 certs/tls.crt && sudo chmod 0400 certs/tls.key

# 2. Configuración: rellenar solo las variables marcadas [CLIENTE]
cp .env.example .env
#    APP_URL, KIOSK_VLAN_CIDR, PORTAL_INTERNAL_CIDR, METRICS_ALLOW_CIDR, BACKUP_PATH, ...
#    (opcionales: ADMIN_INTERNAL_CIDR cierra el panel a una red; IDENTITY_PIN_LENGTH=8 si el portal se abre a internet)

# 3. Comprobación previa (no escribe nada) e instalación
sudo ./install.sh --check-only
sudo ./install.sh

# 4. Verificación
curl -fsS https://fichaje.tuhotel.local/api/v1/health
curl -fsS https://fichaje.tuhotel.local/api/v1/ready
```

El instalador comprueba requisitos, **genera todos los secretos en el servidor del cliente**, levanta los servicios, aplica el esquema y verifica que el sistema responde; si algo falla, deshace lo hecho. No crea usuarios ni siembra datos: el primer acceso al panel abre un **asistente de puesta en marcha** que crea la organización, el centro y su zona horaria, los departamentos, el perfil de cumplimiento, el primer administrador y el emparejamiento del primer quiosco. La licencia puede activarse después: **el sistema ficha con normalidad sin ella**.

#### Operación

| Script | Uso |
| --- | --- |
| `./update.sh` | Actualización a una versión posterior (también no consecutiva), desde el paquete nuevo descomprimido **al lado** del actual: copia previa verificada, migraciones reversibles, comprobación de salud y vuelta atrás automática. Al terminar, el directorio anterior queda retirado. Necesita `setpriv` (`util-linux`). |
| `./doctor.sh` | Diagnóstico en un comando; con la aplicación en marcha delega en `php artisan product:doctor`. |
| `./backup.sh` · `./restore.sh` · `./restore-drill.sh` | Copia diaria y archivado WAL cifrados y autenticados, restauración y simulacro trimestral. |

Los procedimientos de operación (rotación de claves y secretos, alta de quioscos, tarjeta perdida, requerimiento de la Inspección, derechos RGPD, brechas…) están en [`docs/runbooks/`](docs/runbooks/) y en [`docs/cliente/operacion.md`](docs/cliente/operacion.md).

---

## 9. Estructura del proyecto

```text
kronoqr/
├── backend/                      # API Laravel 13 (monolito modular hexagonal)
│   ├── app/Modules/
│   │   ├── Attendance/           # Núcleo: fichajes, tramos, jornadas, correcciones
│   │   │   ├── Domain/           #   Puro: modelos, objetos de valor, eventos, políticas
│   │   │   ├── Application/      #   Casos de uso, comandos, consultas y puertos
│   │   │   ├── Infrastructure/   #   Persistencia Eloquent, adaptadores, proyecciones
│   │   │   └── Http/             #   Controladores, requests, recursos, policies
│   │   ├── Compliance/  Workforce/  Identity/  Reporting/
│   │   ├── Kiosk/  Product/  Shared/
│   ├── database/                 # 107 migraciones reversibles y seeders con casos límite
│   ├── routes/                   # Rutas versionadas (/api/v1)
│   ├── lang/                     # Textos en español e inglés
│   ├── tests/                    # Unit · Integration · Feature · Contract · Architecture
│   └── deptrac.yaml · phpstan.neon · pint.json · rector.php
│
├── frontend-kiosk/               # PWA de la tablet
│   └── src/features/             #   scan · pin · offline · pairing · diagnostics
├── frontend-admin/               # Panel de gestión
│   └── src/features/             #   live · workdays · incidents · compliance · reports
│                                 #   employees · absences · credentials · devices
│                                 #   onboarding · settings · support · errors · auth
├── frontend-portal/              # Portal del empleado
│   └── src/features/             #   login · my-records · my-export
├── packages/web-kit/             # Código compartido por las tres SPA (tokens, cálculo, UI)
│
├── infra/
│   ├── compose.dev.yaml          # Entorno de desarrollo completo
│   ├── compose.prod.yaml         # Compose que se entrega al cliente
│   ├── docker/                   # Imágenes: php, nginx, postgres, node
│   ├── observability/            # Prometheus, Alertmanager, Grafana, Loki, Tempo, blackbox
│   ├── scripts/                  # install · update · doctor · backup · restore · package
│   └── versions.txt              # Versiones publicadas y rutas de actualización
│
├── docs/
│   ├── 01…07-*.md                # Especificación, stack y plan, agentes, credencial,
│   │                             #   presentación al cliente, guía visual, seguridad
│   ├── adr/                      # 62 registros de decisión de arquitectura
│   ├── api/openapi.yaml          # Contrato de la API (fuente de verdad)
│   ├── cliente/                  # Documentación entregable al cliente (es/en)
│   ├── runbooks/                 # 37 procedimientos de operación e incidentes
│   ├── seguridad/                # Revisión ASVS y paquete del revisor
│   ├── verificacion/             # Plan de verificación, verificación en curso y plan vigente
│   └── trazabilidad-pruebas.md   # Matriz requisito → prueba (generada)
│
├── plan implementacion/          # Detalle tarea a tarea de cada fase
├── load-tests/k6/                # Pruebas de carga
├── tools/license-issuer/         # Emisor de licencias del fabricante (ed25519)
├── .github/workflows/            # CI, publicación, carga y simulacro de copias
├── .claude/                      # Agentes y skills de IA del proyecto
├── CLAUDE.md · HANDOFF.md        # Reglas permanentes · memoria entre sesiones
├── Makefile                      # Interfaz oficial de todas las operaciones
├── CHANGELOG.md                  # Generado desde commits convencionales
└── VERSION
```

---

## 10. Documentación de referencia

| Documento | Contenido |
| --- | --- |
| [01 · Especificaciones](docs/01-especificaciones-proyecto.md) | Requisitos funcionales (`RF-*`), reglas de negocio (`RN-*`), modelo de dominio, requisitos legales, de seguridad y de calidad, glosario |
| [02 · Stack y plan de implementación](docs/02-stack-tecnologico-y-plan-implementacion.md) | Arquitectura (C4), stack, convenciones, seguridad, observabilidad, pruebas, CI/CD y plan por fases |
| [03 · Agentes y skills de IA](docs/03-agentes-y-skills-ia.md) | Qué agente y qué skill usar en cada tarea |
| [04 · Decisión de credencial](docs/04-decision-credencial.md) | Por qué la credencial es una tarjeta física |
| [05 · Presentación al cliente](docs/05-presentacion-cliente.md) | Lo que se promete al cliente |
| [06 · Guía visual](docs/06-guia-visual.md) | Tokens de diseño, contrastes WCAG y tipografía |
| [07 · Seguridad, madurez y amenazas](docs/07-seguridad-madurez-y-amenazas.md) | OWASP SAMM, Microsoft SDL, ATT&CK y riesgos aceptados |
| [ADR](docs/adr/) | Las 62 decisiones arquitectónicas |
| [Contrato OpenAPI](docs/api/openapi.yaml) | Fuente de verdad de la API `/api/v1` |
| [Documentación de cliente](docs/cliente/) | Instalación, configuración, operación, endurecimiento, guías de RRHH y del portal, obligaciones legales |
| [Runbooks](docs/runbooks/) | 37 procedimientos de operación e incidentes |
| [Verificación](docs/verificacion/) | Plan de verificación, procedimientos manuales, verificación de la 2.3.0 y plan de correcciones vigente. Los registros de la 2.1.0 a la 2.2.1 están en la etiqueta `v2.3.1` |
| [CHANGELOG](CHANGELOG.md) | Historial de versiones |
| [CLAUDE.md](CLAUDE.md) | Reglas duras del proyecto y convenciones para contribuir |
| [SECURITY.md](SECURITY.md) | Cómo reportar una vulnerabilidad |

---

_KronoQR es un producto licenciado. Consulta las condiciones de licencia que acompañan al paquete de entrega (`LICENCIA.txt`)._
