<#
 Sprint 7 (U4) - Verificación de la orquestación endurecida, criterio por criterio
 de la Ficha de Identificación y Validación Cruzada. PowerShell 5.1+ / 7+.

 Uso (desde la carpeta del proyecto, con el sistema levantado):
   powershell -ExecutionPolicy Bypass -File .\scripts\verificar-sprint7.ps1            # pruebas que no alteran nada
   powershell -ExecutionPolicy Bypass -File .\scripts\verificar-sprint7.ps1 -Todo      # + reinicio, persistencia y E2E

   -Reinicio      C8: mata el proceso principal de queue y app DESDE DENTRO y mide la recuperación
   -Persistencia  C6: guarda un dato, hace "docker compose down" + "up -d" y comprueba que sigue ahí
   -E2E           C9: login JWT + tenant, crea pedido, paga y lo lleva hasta "entregado" vía la API pública

 Para auditar el proyecto de un compañero, indica sus nombres de servicio, por ejemplo:
   .\scripts\verificar-sprint7.ps1 -Api api -Worker worker -Db db -Cache redis -Front web -Url http://localhost:3000

 Todo lo que se muestra queda guardado en .\evidencias\verificacion-AAAAMMDD-HHMMSS.txt
#>
param(
    [string]$Url = "http://localhost:8080",
    [string]$Api = "app",
    [string]$Worker = "queue",
    [string]$Db = "postgres",
    [string]$Cache = "redis",
    [string]$Front = "frontend",
    [string]$ImagenAntes = "pedidosya-local:antes",
    [string]$ImagenDespues = "pedidosya-local-api:sprint7",
    [string]$Tenant = "pizza-roma",
    [switch]$Reinicio,
    [switch]$Persistencia,
    [switch]$E2E,
    [switch]$Todo
)

$ErrorActionPreference = "Continue"
if ($Todo) { $Reinicio = $true; $Persistencia = $true; $E2E = $true }

$carpeta = Join-Path (Get-Location) "evidencias"
New-Item -ItemType Directory -Force -Path $carpeta | Out-Null
$archivo = Join-Path $carpeta ("verificacion-" + (Get-Date -Format "yyyyMMdd-HHmmss") + ".txt")
Start-Transcript -Path $archivo | Out-Null

$script:ok = 0
$script:fail = 0
$script:warn = 0

function Titulo([string]$t) {
    Write-Host ""
    Write-Host ("=" * 78) -ForegroundColor DarkGray
    Write-Host $t -ForegroundColor Cyan
    Write-Host ("=" * 78) -ForegroundColor DarkGray
}

# Muestra el comando y su salida (para las capturas del informe)
function Mostrar([string]$comando, [scriptblock]$accion) {
    Write-Host ""
    Write-Host "PS> $comando" -ForegroundColor Yellow
    $salida = & $accion 2>&1 | Out-String
    Write-Host $salida.TrimEnd()
    return $salida
}

function Check([string]$nombre, [bool]$cumple, [string]$detalle = "") {
    if ($cumple) { $script:ok++; Write-Host "  [OK]    $nombre $detalle" -ForegroundColor Green }
    else { $script:fail++; Write-Host "  [FALLA] $nombre $detalle" -ForegroundColor Red }
}

function Aviso([string]$texto) {
    $script:warn++
    Write-Host "  [AVISO] $texto" -ForegroundColor DarkYellow
}

function Id([string]$servicio) { return (docker compose ps -q $servicio 2>$null | Select-Object -First 1) }

# docker compose ps --format json devuelve un arreglo (versiones antiguas) o un objeto por línea (actuales)
function Estado-Servicios {
    $raw = (docker compose ps --all --format json 2>$null | Out-String).Trim()
    if (-not $raw) { return @() }
    if ($raw.StartsWith("[")) { return @($raw | ConvertFrom-Json) }
    return @($raw -split "`r?`n" | Where-Object { $_.Trim() } | ForEach-Object { $_ | ConvertFrom-Json })
}

function Esperar-Saludable([int]$segundos = 180) {
    $limite = (Get-Date).AddSeconds($segundos)
    do {
        $s = Estado-Servicios | Where-Object { $_.State -ne "exited" -or $_.Service -ne "tests" }
        $pendientes = @($s | Where-Object { $_.State -ne "running" -or ($_.Health -and $_.Health -ne "healthy") })
        if ($s.Count -gt 0 -and $pendientes.Count -eq 0) { return $true }
        Start-Sleep -Seconds 3
    } while ((Get-Date) -lt $limite)
    return $false
}

function Puerto-Abierto([string]$equipo, [int]$puerto) {
    $cliente = New-Object System.Net.Sockets.TcpClient
    try {
        $intento = $cliente.BeginConnect($equipo, $puerto, $null, $null)
        if ($intento.AsyncWaitHandle.WaitOne(1500)) { $cliente.EndConnect($intento); return $true }
        return $false
    } catch { return $false } finally { $cliente.Close() }
}

function Leer-Env([string]$clave, [string]$porDefecto) {
    if (-not (Test-Path ".env")) { return $porDefecto }
    $linea = Get-Content ".env" | Where-Object { $_ -match "^\s*$clave\s*=" } | Select-Object -Last 1
    if (-not $linea) { return $porDefecto }
    return ($linea -split "=", 2)[1].Trim().Trim('"')
}

Titulo "PedidosYa Local - Sprint 7 - verificación ($(Get-Date -Format 'yyyy-MM-dd HH:mm:ss'))"
Mostrar "docker version --format ..." { docker version --format "Cliente {{.Client.Version}} | Servidor {{.Server.Version}} ({{.Server.Os}}/{{.Server.Arch}})" } | Out-Null
Mostrar "docker compose version" { docker compose version } | Out-Null

$cfgJson = (docker compose config --format json 2>&1 | Out-String)
try { $cfg = $cfgJson | ConvertFrom-Json } catch {
    Write-Host $cfgJson -ForegroundColor Red
    Write-Host "No se pudo leer compose.yaml (¿falta .env? -> Copy-Item .env.example .env)" -ForegroundColor Red
    Stop-Transcript | Out-Null
    exit 1
}
$servicios = @($cfg.services.PSObject.Properties.Name)

# ---------------------------------------------------------------------------
Titulo "C1 · compose.yaml: services, networks, volumes, env_file y .env fuera del repo"
Write-Host "  Servicios: $($servicios -join ', ')"
Write-Host "  Redes:     $(@($cfg.networks.PSObject.Properties.Name) -join ', ')"
Write-Host "  Volúmenes: $(@($cfg.volumes.PSObject.Properties.Name) -join ', ')"
Check "Bloque services" ($servicios.Count -gt 0)
Check "Bloque networks propio" (@($cfg.networks.PSObject.Properties.Name | Where-Object { $_ -ne "default" }).Count -gt 0)
Check "Bloque volumes (volúmenes con nombre)" (@($cfg.volumes.PSObject.Properties.Name).Count -gt 0)
# "docker compose config" ya fusiona env_file dentro de "environment" y elimina la clave,
# así que se revisa el archivo tal como está escrito (incluye anclas YAML como x-php).
$composeTxt = Get-Content compose.yaml -Raw
Check "env_file declarado en compose.yaml" ($composeTxt -match '(?m)^\s*env_file:')

$binds = @()
foreach ($n in $servicios) {
    foreach ($v in @($cfg.services.$n.volumes)) { if ($v -and $v.type -eq "bind") { $binds += "$n -> $($v.source)" } }
}
Check "Sin bind mounts del código (solo volúmenes con nombre)" ($binds.Count -eq 0) ($binds -join "; ")

if (Get-Command git -ErrorAction SilentlyContinue) {
    $versionado = (git ls-files .env | Out-String).Trim()
    Check ".env NO está versionado en Git" (-not $versionado)
    git check-ignore -q .env 2>$null
    Check ".env está en .gitignore" ($LASTEXITCODE -eq 0)
    Check ".env.example sí está versionado" ((git ls-files .env.example) -ne $null)
} else { Aviso "git no está instalado: no se pudo revisar si .env está versionado" }

# ---------------------------------------------------------------------------
Titulo "C2 · Despliegue limpio: todos los servicios en ejecución y saludables"
Mostrar "docker compose ps" { docker compose ps --format "table {{.Service}}\t{{.State}}\t{{.Status}}\t{{.Ports}}" } | Out-Null
foreach ($s in (Estado-Servicios | Where-Object { $_.Service -ne "tests" })) {
    $salud = if ($s.Health) { $s.Health } else { "sin healthcheck" }
    Check "Servicio $($s.Service)" ($s.State -eq "running" -and ($salud -eq "healthy")) "($($s.State), $salud)"
}

# ---------------------------------------------------------------------------
Titulo "C3 · Build multi-etapa + .dockerignore + tamaño de imagen"
$etapas = @(Get-Content Dockerfile | Where-Object { $_ -match "^\s*FROM\s" })
Write-Host "  Etapas del Dockerfile:"; $etapas | ForEach-Object { Write-Host "    $_" }
Check "Dockerfile multi-etapa (>= 2 FROM)" ($etapas.Count -ge 2) "($($etapas.Count) etapas)"
Check ".dockerignore presente" (Test-Path ".dockerignore")
if (Test-Path ".dockerignore") { Check ".dockerignore excluye .env" ((Get-Content .dockerignore) -contains ".env") }

Mostrar "docker image ls (imágenes del proyecto)" { docker image ls --format "table {{.Repository}}:{{.Tag}}\t{{.Size}}\t{{.CreatedSince}}" | Select-String -Pattern "pedidosya|REPOSITORY" } | Out-Null

function MB([string]$imagen) {
    $bytes = docker image inspect $imagen --format "{{.Size}}" 2>$null
    if (-not $bytes) { return $null }
    return [math]::Round([double]$bytes / 1MB, 1)
}
$antes = MB $ImagenAntes
if ($null -eq $antes -and $ImagenAntes -eq "pedidosya-local:antes") { $ImagenAntes = "pedidosya-local:latest"; $antes = MB $ImagenAntes }
$despues = MB $ImagenDespues
if ($null -ne $despues) { Write-Host "  Después ($ImagenDespues): $despues MB" }
if ($null -ne $antes -and $null -ne $despues) {
    $dif = [math]::Round($antes - $despues, 1)
    $pct = [math]::Round(100 * ($antes - $despues) / $antes, 1)
    Write-Host "  Antes   ($ImagenAntes): $antes MB"
    Write-Host ("  Reducción: {0} MB ({1} %)" -f $dif, $pct) -ForegroundColor Cyan
    Check "La imagen final es más liviana que la del Sprint 6" ($despues -lt $antes)
} else { Aviso "No se encontró la imagen 'antes' ($ImagenAntes). Ver docs/SPRINT7.md, paso 'medir el antes'." }

$apiId = Id $Api
if ($apiId) {
    $sinHerramientas = Mostrar "docker compose exec $Api sh -c 'command -v composer gcc make; ls /var/www/html'" { docker compose exec -T $Api sh -c "command -v composer gcc make || echo '(sin composer, gcc ni make)'; ls /var/www/html" }
    Check "Imagen final sin Composer ni compiladores" ($sinHerramientas -match "sin composer")
    Check "Imagen final sin carpeta tests/" (-not ($sinHerramientas -match "(?m)^tests\s*$"))
}

# ---------------------------------------------------------------------------
Titulo "C4 · Usuario NO root dentro de los contenedores"
foreach ($svc in @($Api, $Worker, "scheduler", $Front)) {
    if ($servicios -notcontains $svc) { continue }
    $quien = Mostrar "docker compose exec $svc sh -c 'whoami; id'" { docker compose exec -T $svc sh -c "whoami; id" }
    Check "$svc corre sin privilegios" (-not ($quien -match "uid=0\(")) ""
}
if ($apiId) {
    $procesos = Mostrar "docker compose exec $Api ps -o user,pid,args" { docker compose exec -T $Api ps -o user,pid,args }
    Check "Ningún proceso de $Api corre como root" (-not ($procesos -match "(?m)^\s*root\s"))
    $cfgUser = docker inspect -f "{{.Config.User}}" $apiId
    Check "La imagen declara USER" ([bool]$cfgUser) "(USER $cfgUser)"
}

# ---------------------------------------------------------------------------
Titulo "C5 · PostgreSQL y Redis sin puertos publicados; conexión interna por DNS"
foreach ($svc in @($Db, $Cache)) {
    Check "$svc sin 'ports' en compose" ($null -eq $cfg.services.$svc.ports)
    $cid = Id $svc
    if ($cid) {
        $mapa = Mostrar "docker inspect -f '{{json .NetworkSettings.Ports}}' $svc" { docker inspect -f "{{json .NetworkSettings.Ports}}" $cid }
        Check "$svc sin puertos enlazados al host (HostPort)" (-not ($mapa -match "HostPort"))
    }
}
Write-Host ""
Write-Host "  Intento de conexión desde el HOST (Windows):"
$publicos = @{ 5432 = "PostgreSQL"; 6379 = "Redis"; 5441 = "PostgreSQL (puerto del Sprint 6)"; 6380 = "Redis (puerto del Sprint 6)"; 9000 = "PHP-FPM" }
foreach ($p in ($publicos.Keys | Sort-Object)) {
    $abierto = Puerto-Abierto "127.0.0.1" $p
    if ($abierto -and ($p -eq 5432 -or $p -eq 6379)) {
        Aviso "localhost:$p responde, pero Docker no lo publica (ver docker inspect arriba): suele ser un $($publicos[$p]) instalado en Windows. Detén ese servicio para la captura."
    } else {
        Check "localhost:$p ($($publicos[$p])) rechaza la conexión" (-not $abierto)
    }
}
$frontAbierto = Puerto-Abierto "127.0.0.1" ([int]([uri]$Url).Port)
Check "El único punto de entrada ($Url) sí responde" $frontAbierto

if ($apiId) {
    $phpDns = @'
foreach (['postgres' => 5432, 'redis' => 6379] as $h => $p) { $c = @fsockopen($h, $p, $en, $es, 3); echo $h, ' -> ', gethostbyname($h), ':', $p, ' ', $c ? 'CONECTA' : 'NO CONECTA', PHP_EOL; }
'@
    if ($Db -ne "postgres" -or $Cache -ne "redis") { $phpDns = $phpDns.Replace("'postgres'", "'$Db'").Replace("'redis'", "'$Cache'") }
    $dns = Mostrar "docker compose exec $Api php -r '<fsockopen a $Db y $Cache por nombre>'" { docker compose exec -T $Api php -r $phpDns }
    Check "$Api llega a $Db por DNS interno" ($dns -match "$Db -> .* CONECTA")
    Check "$Api llega a $Cache por DNS interno" ($dns -match "$Cache -> .* CONECTA")
}
if ($servicios -contains $Worker) {
    $phpNet = @'
$c = @fsockopen('1.1.1.1', 443, $en, $es, 3); echo $c ? 'CON salida a Internet' : 'SIN salida a Internet (red interna)';
'@
    $red = Mostrar "docker compose exec $Worker php -r '<conectar a 1.1.1.1:443>'" { docker compose exec -T $Worker php -r $phpNet }
    if ($cfg.networks.backend.internal) { Check "La red 'backend' es interna: el worker no sale a Internet" ($red -match "SIN salida") }
}
Mostrar "docker exec $Db pg_isready / $Cache redis-cli ping" {
    $u = Leer-Env "DB_USERNAME" "pedidosya"; $d = Leer-Env "DB_DATABASE" "pedidosya"
    docker compose exec -T $Db pg_isready -h 127.0.0.1 -U $u -d $d
    docker compose exec -T $Cache redis-cli ping
} | Out-Null

# ---------------------------------------------------------------------------
Titulo "C7 · Healthchecks reales y depends_on: service_healthy"
foreach ($n in $servicios) {
    $hc = $cfg.services.$n.healthcheck
    if ($hc -and $hc.test) { Write-Host ("  {0,-10} {1}" -f $n, (($hc.test | Select-Object -Skip 1) -join " ")) }
}
Check "PostgreSQL usa pg_isready" ((($cfg.services.$Db.healthcheck.test) -join " ") -match "pg_isready")
Check "Redis usa redis-cli ping" ((($cfg.services.$Cache.healthcheck.test) -join " ") -match "redis-cli.*ping")
Check "La API se prueba con una petición real" ($null -ne $cfg.services.$Api.healthcheck)
foreach ($dep in @($Db, $Cache)) {
    $cond = $cfg.services.$Api.depends_on.$dep.condition
    Check "$Api espera a $dep (service_healthy)" ($cond -eq "service_healthy")
}
Mostrar "docker inspect (estado de salud y política de reinicio)" {
    foreach ($n in $servicios) {
        $cid = Id $n
        if ($cid) { docker inspect -f "{{.Name}}  salud={{if .State.Health}}{{.State.Health.Status}}{{else}}-{{end}}  restart={{.HostConfig.RestartPolicy.Name}}  reinicios={{.RestartCount}}" $cid }
    }
} | Out-Null

# ---------------------------------------------------------------------------
Titulo "C8 · Política de reinicio ante una caída"
foreach ($n in $servicios) {
    $pol = $cfg.services.$n.restart
    if ($n -ne "tests") { Check "$n tiene restart" ($pol -in @("unless-stopped", "always", "on-failure")) "($pol)" }
}
if ($Reinicio) {
    Write-Host ""
    Write-Host "  Se simula una caída matando el proceso principal (PID 1) DESDE DENTRO del contenedor." -ForegroundColor Gray
    Write-Host "  Nota: 'docker kill' / 'docker stop' cuentan como parada manual y Docker NO reinicia en ese caso." -ForegroundColor Gray
    foreach ($svc in @($Worker, $Api)) {
        $cid = Id $svc
        if (-not $cid) { continue }
        $antesR = [int](docker inspect -f "{{.RestartCount}}" $cid)
        Mostrar "docker compose exec $svc kill 1     # caída simulada" { docker compose exec -T $svc kill 1 } | Out-Null
        $t0 = Get-Date
        $recuperado = $false
        do {
            Start-Sleep -Seconds 2
            $estado = docker inspect -f "{{.State.Status}} {{.RestartCount}} {{if .State.Health}}{{.State.Health.Status}}{{else}}healthy{{end}}" $cid
            $partes = "$estado" -split " "
            if ($partes[0] -eq "running" -and [int]$partes[1] -gt $antesR -and $partes[2] -eq "healthy") { $recuperado = $true }
        } while (-not $recuperado -and ((Get-Date) - $t0).TotalSeconds -lt 150)
        $seg = [math]::Round(((Get-Date) - $t0).TotalSeconds, 0)
        Check "$svc se reinició solo y volvió a estar saludable" $recuperado "(reinicios $antesR -> $($partes[1]), $seg s)"
    }
    Mostrar "docker compose ps" { docker compose ps --format "table {{.Service}}\t{{.State}}\t{{.Status}}" } | Out-Null
} else { Write-Host "  (Prueba de caída omitida: agrega -Reinicio o -Todo)" -ForegroundColor DarkGray }

# ---------------------------------------------------------------------------
Titulo "C6 · Persistencia de datos en volúmenes con nombre"
Mostrar "docker volume ls" { docker volume ls --format "table {{.Name}}\t{{.Driver}}" | Select-String -Pattern "pedidosya|VOLUME|NAME" } | Out-Null
if ($Persistencia) {
    $u = Leer-Env "DB_USERNAME" "pedidosya"; $d = Leer-Env "DB_DATABASE" "pedidosya"
    $marca = "sprint7-" + (Get-Date -Format "HHmmss")
    $sqlAntes = (docker compose exec -T $Db psql -U $u -d $d -Atc "select count(*) from orders" 2>&1 | Out-String).Trim()
    docker compose exec -T $Cache redis-cli set persistencia:sprint7 $marca | Out-Null
    Write-Host "  Antes: pedidos en PostgreSQL = $sqlAntes · clave Redis persistencia:sprint7 = $marca"
    Mostrar "docker compose down        # SIN -v: los volúmenes se conservan" { cmd /c "docker compose down 2>&1" } | Out-Null
    Mostrar "docker compose up -d" { cmd /c "docker compose up -d 2>&1" } | Out-Null
    Write-Host "  Esperando a que todo esté saludable..."
    Check "El sistema vuelve a estar saludable tras down/up" (Esperar-Saludable 240)
    $sqlDespues = (docker compose exec -T $Db psql -U $u -d $d -Atc "select count(*) from orders" 2>&1 | Out-String).Trim()
    $redisDespues = (docker compose exec -T $Cache redis-cli get persistencia:sprint7 2>&1 | Out-String).Trim()
    Write-Host "  Después: pedidos en PostgreSQL = $sqlDespues · clave Redis = $redisDespues"
    Check "PostgreSQL conserva los datos (volumen pg_data)" ($sqlAntes -eq $sqlDespues -and $sqlAntes -match "^\d+$")
    Check "Redis conserva los datos (volumen redis_data, AOF)" ($redisDespues -eq $marca)
} else { Write-Host "  (Prueba down/up omitida: agrega -Persistencia o -Todo)" -ForegroundColor DarkGray }

# ---------------------------------------------------------------------------
Titulo "C9 · Flujo E2E: JWT + tenant, crear pedido, cambiar estado, colas en Redis"
if ($E2E) {
    $baseApi = "$Url/api/v1"
    function Api([string]$metodo, [string]$ruta, [string]$token, $cuerpo = $null) {
        $h = @{ Accept = "application/json"; "X-Tenant" = $Tenant }
        if ($token) { $h.Authorization = "Bearer $token" }
        $p = @{ Method = $metodo; Uri = "$baseApi$ruta"; Headers = $h }
        if ($null -ne $cuerpo) { $p.Body = ($cuerpo | ConvertTo-Json -Depth 6); $p.ContentType = "application/json; charset=utf-8" }
        try { return Invoke-RestMethod @p } catch { Write-Host "    $metodo $ruta -> $($_.Exception.Message)" -ForegroundColor Red; return $null }
    }
    function Login([string]$correo) {
        $r = Api "POST" "/auth/login" $null @{ email = $correo; password = "password" }
        if ($r) { return $r.access_token } else { return $null }
    }
    $dom = $Tenant.Replace("-", "")
    $tCliente = Login "cliente@$dom.test"
    Check "Login del cliente devuelve un JWT (tenant $Tenant)" ([bool]$tCliente)
    if ($tCliente) {
        $prod = (Api "GET" "/products?per_page=50" $tCliente).data | Where-Object { $_.in_stock } | Select-Object -First 1
        $dir = (Api "GET" "/addresses" $tCliente).data | Select-Object -First 1
        $pedido = (Api "POST" "/orders" $tCliente @{ address_id = $dir.id; notes = "Prueba E2E Sprint 7"; items = @(@{ product_id = $prod.id; quantity = 2 }) }).data
        Check "POST /orders crea el pedido" ($pedido.status -eq "pendiente") "($($pedido.code), total $($pedido.total))"
        $pagado = (Api "POST" "/orders/$($pedido.id)/pay" $tCliente @{ method = "tarjeta"; card_token = "tok_visa" }).data
        Check "POST /orders/{id}/pay" ($pagado.status -eq "pagado")

        $tCocina = Login "cocina@$dom.test"
        foreach ($e in @("confirmado", "en_preparacion", "listo")) {
            $r = (Api "PUT" "/orders/$($pedido.id)/status" $tCocina @{ status = $e }).data
            Check "PUT /orders/{id}/status -> $e (cocina)" ($r.status -eq $e)
        }
        $tReparto = Login "repartidor@$dom.test"
        foreach ($e in @("en_camino", "entregado")) {
            $r = (Api "PUT" "/orders/$($pedido.id)/status" $tReparto @{ status = $e }).data
            Check "PUT /orders/{id}/status -> $e (repartidor)" ($r.status -eq $e)
        }
        Start-Sleep -Seconds 4
        $logs = Mostrar "docker compose logs --since 2m $Worker   # (en vivo: docker compose logs -f $Worker)" { docker compose logs --since 2m --no-log-prefix $Worker | Select-String -Pattern "RUNNING|DONE|FAIL" | Select-Object -Last 20 }
        Check "El worker procesó jobs desde Redis" ($logs -match "DONE")
        Mostrar "docker compose exec $Cache redis-cli (colas)" { docker compose exec -T $Cache redis-cli --scan --pattern "*queues*" } | Out-Null
        $avisos = Api "GET" "/notifications" $tCliente
        Check "El cliente recibió notificaciones (generadas por la cola)" ($avisos.unread_count -gt 0) "($($avisos.unread_count) sin leer)"
    }
} else { Write-Host "  (Flujo E2E omitido: agrega -E2E o -Todo)" -ForegroundColor DarkGray }

Mostrar "docker stats --no-stream" { docker stats --no-stream --format "table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}\t{{.MemPerc}}\t{{.NetIO}}\t{{.PIDs}}" } | Out-Null

# ---------------------------------------------------------------------------
Titulo "Resumen"
Write-Host ("  OK: {0}   FALLAS: {1}   AVISOS: {2}" -f $script:ok, $script:fail, $script:warn) -ForegroundColor $(if ($script:fail -eq 0) { "Green" } else { "Red" })
Write-Host "  Evidencia guardada en: $archivo"
Stop-Transcript | Out-Null
if ($script:fail -gt 0) { exit 1 }
