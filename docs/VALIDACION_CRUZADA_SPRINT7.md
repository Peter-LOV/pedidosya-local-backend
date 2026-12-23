# Validación cruzada — Sprint 7 (U4)

Rotación: **A valida a B, B valida a C, C valida a A.** La persona que desplegó mi proyecto (revisora) y la persona
cuyo proyecto yo verifiqué (estudiante verificada) son **personas distintas**.

| Rol en la Ficha | Nombre completo | Proyecto / repositorio |
|-----------------|-----------------|------------------------|
| Autor (yo) | Peter Leonardo Orrala Villón | PedidosYa Local · https://github.com/Peter-LOV/pedidosya-local-backend (rama `sprint-7-docker`) |
| Revisora (desplegó mi proyecto en su máquina) | Skay Gisell Alvarado Rodríguez | — |
| Estudiante verificada (yo desplegué su proyecto) | Amy Damaris Tomala Silvestre | pedidos-saas · https://github.com/2005amytomala-sil/pedidos-saas (commit `53e9a47`) |

**Resultado:**
- Mi proyecto, revisado por Skay: **Aprobado, 9/9 criterios**.
- El proyecto de Amy, revisado por mí: **Aprobado con observaciones, 8/9 criterios** (el criterio 2 quedó parcial).

## 1. Instrucciones para el revisor (máquina limpia)

Requisitos: Docker Desktop en marcha y Git. **No hace falta** PHP, Composer, Node ni PostgreSQL. Si tienes
PostgreSQL o Redis instalados en Windows, no pasa nada: este proyecto no publica esos puertos.

```powershell
git clone https://github.com/Peter-LOV/pedidosya-local-backend.git pedidosya-local
cd pedidosya-local
Copy-Item .env.example .env
docker compose up -d --build
docker compose ps                      # esperar a que los 6 servicios digan "(healthy)" (1–5 min la 1.ª vez)
```

Luego abre http://localhost:8080, entra como **Cocina** y como **Cliente** con los botones de demostración, y ejecuta:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\verificar-sprint7.ps1 -Todo
```

El resultado queda en `evidencias\verificacion-*.txt`.

> Si el 8080 está ocupado en tu máquina, cambia `APP_PORT` en `.env`. Es la única excepción permitida y debe anotarse
> en el acta.

### Cómo resultó en la máquina de la revisora

| Dato | Valor |
|------|-------|
| Equipo | SKAY · Windows 11 Pro 10.0.26300 · Docker Engine 29.5.3 · Docker Compose v5.1.4 |
| Fecha | 22/12/2026, desde las 15:24 |
| Comandos | `copy .env.example .env` → `docker compose up -d --build` |
| ¿Se editó configuración? | **No** |
| Despliegue | `up -d --build` terminó con código 0 en 305,4 s y los 6 servicios quedaron healthy |
| Script `verificar-sprint7.ps1 -E2E` | **OK 57 · FALLAS 0 · AVISOS 3** |
| Avisos | Los puertos 5432 y 6379 responden en su equipo por un PostgreSQL y un Memurai instalados en Windows. `docker inspect` confirma que los contenedores no publican puertos. |

## 2. Checklist de la Ficha (9 criterios)

| # | Criterio | Cómo se verifica | Mi proyecto (Skay) | Proyecto de Amy (yo) |
|---|----------|------------------|:------------------:|:--------------------:|
| 1 | `compose.yaml` con `services`, `networks`, `volumes`, `env_file`; `.env` fuera del repo | Script C1 · `git ls-files .env` no devuelve nada | ✅ | ✅ |
| 2 | `docker compose up -d --build` en limpio, sin editar configuración | `docker compose ps`: todos los servicios `running (healthy)` | ✅ | ⚠️ Parcial |
| 3 | Build multi-etapa + `.dockerignore` | `Dockerfile` con varias etapas `FROM`; tamaños antes/después | ✅ | ✅ |
| 4 | `whoami` / `id` no root en API y worker | `docker compose exec app id` → `uid=10001(appuser)`; igual en `queue` | ✅ | ✅ |
| 5 | PostgreSQL/Redis sin `ports`; host rechaza; DNS interno funciona | `Test-NetConnection` en 5432 y 6379 → `False`; `docker inspect` sin `HostPort` | ✅ | ✅ |
| 6 | Volúmenes con nombre persisten tras `down`/`up` | Mismo número de filas antes y después | ✅ (445 = 445) | ✅ (3 pedidos y 4 usuarios) |
| 7 | Healthchecks (`pg_isready`, `redis-cli ping`, API) + `depends_on: service_healthy` | Script C7 · `docker inspect` | ✅ | ✅ |
| 8 | Reinicio automático tras una caída forzada | `docker compose exec <servicio> kill 1` → `RestartCount` sube y vuelve a `healthy` | ✅ (app en 9,1 s) | ✅ (worker 0 → 1) |
| 9 | E2E: JWT + tenant, crear pedido, cambiar estado, jobs en Redis en `logs -f`, `stats` | Script C9 (`-E2E`) o prueba de humo + `docker compose logs -f` + `docker stats --no-stream` | ✅ (pedido PD-HHLVOO) | ✅ (smoke test TODO OK) |

> `docker kill` y `docker stop` cuentan como parada manual y Docker **no** aplica la política de reinicio. Por eso la
> caída se simula terminando el proceso principal desde dentro del contenedor (`kill 1`).

## 3. Capturas para el informe

| Sección | Captura | Comando | Estado |
|---------|---------|---------|:------:|
| A | Tabla de tamaños antes/después | `docker image ls` (ver `docs/SPRINT7.md`) | ✅ |
| A | Usuario no root | `docker compose exec app sh -c "whoami; id"` y lo mismo en `queue` | ✅ |
| A | 5432 y 6379 cerrados | `Test-NetConnection localhost -Port 5432` / `-Port 6379` (con el PostgreSQL local detenido) | ✅ |
| A | Servicios saludables | `docker compose ps` | ✅ |
| A | Consumo | `docker stats --no-stream` | ✅ |
| A | Reinicio | `docker compose exec queue kill 1` + `docker compose ps` antes y después | ✅ |
| A | Interfaz funcionando | tablero de Cocina | ✅ |
| B | Evidencia de la revisora | 20 capturas y logs enviados por Skay (`verificacion-20261222-153345.txt`) | ✅ |
| C | Proyecto verificado | 17 capturas en mi equipo, entregadas a Amy en *Evidencias_Verificacion_Amy_Tomala* | ✅ |

Para auditar otro proyecto con el mismo script, se pueden indicar sus nombres de servicio y su URL:

```powershell
.\scripts\verificar-sprint7.ps1 -Api api -Worker worker -Db db -Cache redis -Front web -Url http://localhost:3000 -Reinicio -Persistencia
```

La prueba `-E2E` es propia de este proyecto. En pedidos-saas se usó su script `scripts\smoke-test.ps1`.

## 4. Acta de validación (sección C)

```
ACTA DE VALIDACIÓN CRUZADA — U4 Sprint 7
Fecha: 23/12/2026        Hora de inicio: 00:30
Proyecto verificado: pedidos-saas          Repositorio/commit: github.com/2005amytomala-sil/pedidos-saas · 53e9a47
Autor del proyecto: Amy Damaris Tomala Silvestre      Verificado por: Peter Leonardo Orrala Villón

Equipo usado: Windows 11 (PETERO19, usuario petero19\peter) / Docker Desktop 4.91.0 (Engine 29.8.0) / Compose v5.5.1
Comando ejecutado: docker compose up -d --build      ¿Se editó alguna configuración?  Sí ☒  No ☐
  → 1 línea en docker/php/Dockerfile: install-php-extensions ... redis → redis-6.2.0
Tiempo hasta que todos los servicios estuvieron healthy: < 1 min
  (up -d --build en 16,6 s con imágenes ya construidas; tras down/up, api healthy en 9,5 s)

Criterio                                          Cumple    Observación
1 compose: services/networks/volumes/env_file      ☒         redes frontend y backend (internal), 4 volúmenes; .env no versionado
2 up -d --build en limpio                          Parcial   un solo comando, pero se fijó redis-6.2.0 en el Dockerfile
3 multi-etapa + .dockerignore                      ☒         6 etapas (php-base, vendor, assets, runtime, vendor-dev, dev)
4 usuario no root (api y worker)                   ☒         appuser (uid 1000) en api, worker y scheduler
5 BD/Redis sin ports; host rechaza; DNS ok         ☒         sin HostPort; 5432 y 6379 False; api llega a db y redis por nombre
6 volúmenes persisten tras down/up                 ☒         3 pedidos y 4 usuarios antes y después
7 healthchecks + depends_on service_healthy        ☒         pg_isready, redis-cli ping con contraseña, curl /up
8 reinicio automático tras caída                   ☒         worker: kill 1 → reinicios 0 → 1 y healthy
9 flujo E2E con JWT, colas y stats                 ☒         smoke test TODO OK (pedido 3); GenerateOrderReceipt DONE; stats

Problemas encontrados y cómo se resolvieron:
  (1) Para que el build terminara en mi equipo se fijó redis-6.2.0 en docker/php/Dockerfile; es el único cambio
      y deja el criterio 2 parcial.
  (2) El 8080 lo ocupaba mi propio proyecto: lo detuve con docker compose stop, sin cambiar APP_PORT.
  (3) Mi PostgreSQL de Windows respondía en 5432: lo detuve para la prueba; docker inspect confirma que db no
      publica puertos.
  Sugerencia: definir límites de memoria (docker stats muestra el total del equipo, 6,69 GiB).

Resultado:  Aprobado ☐   Aprobado con observaciones ☒   No aprobado ☐

Firma del verificador: Peter Leonardo Orrala Villón      Firma del autor: Amy Damaris Tomala Silvestre
```

## 5. Informe entregado

`Informe_Validacion_Cruzada_U4` (PDF, 10 páginas, formato de la tarea U4 T1):

| Página | Contenido |
|-------:|-----------|
| Portada | UPSE · Framework de Programación Web · U4 T1 Tarea: Informe de Validación Cruzada |
| 1 | Ficha con los nombres completos de autor, revisora y estudiante verificada, y checklist de los 9 criterios |
| 2–5 | Sección A: auditoría antes/después, tamaño de imagen (217,6 → 204,5 MB, −13,1 MB), evidencias y capturas |
| 5–7 | Sección B: evidencia de la revisora en su máquina (OK 57, FALLAS 0) |
| 7–9 | Sección C: acta y capturas del proyecto verificado |
| 9 | Conclusiones |