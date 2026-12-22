# Validación cruzada — Sprint 7 (U4)

Rotación: **A valida a B, B valida a C, C valida a A.** La persona que despliega mi proyecto (revisor) y la persona cuyo
proyecto yo verifico (estudiante verificado) deben ser **personas distintas**.

| Rol en la Ficha | Nombre completo |
|-----------------|-----------------|
| Autor (yo) | ______________________________ |
| Revisor (despliega mi proyecto en su máquina) | ______________________________ |
| Estudiante verificado (yo despliego su proyecto) | ______________________________ |

## 1. Instrucciones para el revisor (máquina limpia)

Requisitos: Docker Desktop en marcha y Git. **No hace falta** PHP, Composer, Node ni PostgreSQL. Si tienes
PostgreSQL o Redis instalados en Windows, no pasa nada: este proyecto no usa esos puertos.

```powershell
git clone <url-del-repo> pedidosya-local
cd pedidosya-local
Copy-Item .env.example .env
docker compose up -d --build
docker compose ps                      # esperar a que los 6 servicios digan "(healthy)" (1–3 min la 1ª vez)
```

Luego abre http://localhost:8080, entra como **Cocina** y como **Cliente** con los botones de demostración, y ejecuta:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\verificar-sprint7.ps1 -Todo
```

El resultado queda en `evidencias\verificacion-*.txt`. Toma las capturas de la tabla de la sección 3.

> Si el 8080 está ocupado en tu máquina, cambia `APP_PORT` en `.env` (es la única excepción, y debe anotarse en el acta).

## 2. Checklist de la Ficha (9 criterios)

| # | Criterio | Cómo se verifica | Cumple |
|---|----------|------------------|:------:|
| 1 | `compose.yaml` con `services`, `networks`, `volumes`, `env_file`; `.env` fuera del repo | Script C1 · `git ls-files .env` no devuelve nada | ☐ |
| 2 | `docker compose up -d --build` en limpio, sin editar configuración | `docker compose ps`: 6 servicios `running (healthy)` | ☐ |
| 3 | Build multi-etapa + `.dockerignore` | `Dockerfile` con 4 `FROM`; tabla de tamaños antes/después | ☐ |
| 4 | `whoami` / `id` no root en API y worker | `docker compose exec app id` → `uid=10001(appuser)`; igual en `queue` | ☐ |
| 5 | PostgreSQL/Redis sin `ports`; host rechaza; DNS interno funciona | `Test-NetConnection localhost -Port 5432` y `6379` → `False`; script C5 (`postgres -> CONECTA`) | ☐ |
| 6 | Volúmenes con nombre persisten tras `down`/`up` | Script C6 (`-Persistencia`): mismo número de pedidos y clave de Redis | ☐ |
| 7 | Healthchecks (`pg_isready`, `redis-cli ping`, API) + `depends_on: service_healthy` | Script C7 · `docker inspect` | ☐ |
| 8 | Reinicio automático tras una caída forzada | `docker compose exec queue kill 1` → `RestartCount` sube y vuelve a `healthy` | ☐ |
| 9 | E2E: JWT + tenant, `POST /orders`, `PUT /orders/{id}/status`, jobs en Redis en `logs -f`, `stats` | Script C9 (`-E2E`) + `docker compose logs -f queue` + `docker stats --no-stream` | ☐ |

## 3. Capturas para el informe

| Sección | Captura | Comando |
|---------|---------|---------|
| A | Tabla de tamaños antes/después | `docker image ls` (ver `docs/SPRINT7.md`) |
| A | Usuario no root | `docker compose exec app sh -c "whoami; id"` y lo mismo en `queue` |
| A | 5432 y 6379 cerrados | `Test-NetConnection localhost -Port 5432` / `-Port 6379` |
| A | Servicios saludables | `docker compose ps` |
| A | Consumo | `docker stats --no-stream` |
| A | Reinicio | `docker compose exec queue kill 1` + `docker compose ps` antes y después |
| A | Interfaz funcionando | tablero de Cocina y detalle de un pedido |
| B | Lo mismo, pero en la máquina del revisor | lo hace el revisor y te envía las capturas + el `.txt` |
| C | Las del proyecto que yo verifiqué | ejecuto el script con los nombres de sus servicios (ver abajo) |

Para el proyecto del compañero (sección C), el mismo script acepta sus nombres de servicio y su URL:

```powershell
.\scripts\verificar-sprint7.ps1 -Api api -Worker worker -Db db -Cache redis -Front web -Url http://localhost:3000 -Reinicio -Persistencia
```

(La prueba `-E2E` es propia de este proyecto; en el suyo, haz su flujo de punta a punta a mano y captúralo.)

## 4. Acta de validación (sección C)

```
ACTA DE VALIDACIÓN CRUZADA — U4 Sprint 7
Fecha: ____/____/______        Hora de inicio: ______   Hora de fin: ______
Proyecto verificado: __________________________   Repositorio/commit: __________________
Autor del proyecto: ___________________________   Verificado por: ______________________

Equipo usado: Windows ___ / Docker Desktop ______ / Compose ______
Comando ejecutado: docker compose up -d --build      ¿Se editó alguna configuración?  Sí ☐  No ☐
Tiempo hasta que todos los servicios estuvieron healthy: ______ min

Criterio                                          Cumple   Observación
1 compose: services/networks/volumes/env_file      ☐        ____________________________
2 up -d --build en limpio                          ☐        ____________________________
3 multi-etapa + .dockerignore                      ☐        ____________________________
4 usuario no root (api y worker)                   ☐        ____________________________
5 BD/Redis sin ports; host rechaza; DNS ok         ☐        ____________________________
6 volúmenes persisten tras down/up                 ☐        ____________________________
7 healthchecks + depends_on service_healthy        ☐        ____________________________
8 reinicio automático tras caída                   ☐        ____________________________
9 flujo E2E con JWT, colas y stats                 ☐        ____________________________

Problemas encontrados y cómo se resolvieron: _____________________________________________
Resultado:  Aprobado ☐   Aprobado con observaciones ☐   No aprobado ☐

Firma del verificador: __________________      Firma del autor: __________________
```

## 5. Estructura sugerida del informe (máximo 10 páginas)

| Página | Contenido |
|-------:|-----------|
| 1 | Portada + Ficha con los nombres completos de autor, revisor y estudiante verificado |
| 2–3 | Sección A: auditoría antes/después (tabla de `docs/SPRINT7.md`), tamaños de imagen, diagrama de red y puertos |
| 4–6 | Sección A: capturas (no root, puertos cerrados, `ps` healthy, `stats`, reinicio, interfaz) |
| 7–8 | Sección B: evidencia del revisor en su máquina |
| 9–10 | Sección C: acta y capturas del proyecto que verifiqué |
