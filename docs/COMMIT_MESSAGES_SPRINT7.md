# Commits sugeridos — Sprint 7

Rama: `sprint-7-docker` (desde `main` actualizado). Un commit por tema, en este orden:

```powershell
git switch main
git pull
git switch -c sprint-7-docker
```

```powershell
git add Dockerfile .dockerignore docker/entrypoint.sh docker/php/fpm-pool.conf docker/php/php.ini
git commit -m "build(docker): imagen multi-etapa sin root para la API" -m "Etapas ext-builder, builder (composer --no-dev), test y runtime. Corre como appuser (UID 10001), el código es de solo lectura y la imagen final no lleva Composer, compiladores ni pruebas. El entrypoint genera APP_KEY y JWT_SECRET en el volumen, migra, siembra si la base está vacía y hace warm-up."

git add docker/postgres/Dockerfile docker/postgres/init/01-roles.sh
git rm docker/postgres/init/01-roles.sql
git commit -m "build(postgres): crear rol y bases desde variables de entorno" -m "Reemplaza el SQL con contraseñas fijas por un script que lee APP_DB_USER, APP_DB_PASSWORD y APP_DB_NAME. Va dentro de una imagen propia para no depender de bind mounts."

git add compose.yaml .env.example .gitignore
git rm docker-compose.yml
git rm -r docker/nginx
git commit -m "feat(compose): orquestación endurecida en compose.yaml" -m "Redes edge y backend (internal), PostgreSQL y Redis solo con expose, volúmenes con nombre, env_file, healthchecks reales, depends_on service_healthy, restart unless-stopped, cap_drop ALL, no-new-privileges, límites de memoria y rotación de logs. Un solo puerto publicado (8080)."

git add bootstrap/app.php app/Http/Controllers/Api/V1/OrderController.php tests/Feature/KitchenBoardTest.php phpunit.xml
git commit -m "feat(api): trustProxies y listado de pedidos con productos" -m "Detrás de Nginx el límite de intentos usa la IP real del cliente. GET /orders?with_items=1 trae los productos en la misma consulta para el tablero de cocina. phpunit.xml define claves solo de prueba para la etapa test."

git add frontend
git commit -m "feat(frontend): interfaz web React servida por Nginx sin root" -m "Pantallas para cliente (menú, carrito, pago, seguimiento), cocina (tablero de comandas), reparto y administración (resumen, pedidos, catálogo, negocio). Build multi-etapa node -> nginx-unprivileged; Nginx es el único punto de entrada y pasa /api por FastCGI a app:9000."

git add README.md docs/SPRINT7.md docs/VALIDACION_CRUZADA_SPRINT7.md docs/COMMIT_MESSAGES_SPRINT7.md scripts/verificar-sprint7.ps1
git commit -m "docs: guía de despliegue, auditoría y validación cruzada del Sprint 7" -m "README con diagrama de red y puertos y despliegue en un comando; auditoría antes/después; checklist de la Ficha y script que genera la evidencia de los 9 criterios."

git push -u origin sprint-7-docker
```

Antes de subir, comprueba que no va ningún secreto:

```powershell
git status --short
git ls-files | Select-String -Pattern "^\.env$|node_modules|evidencias"   # no debe mostrar nada
```
