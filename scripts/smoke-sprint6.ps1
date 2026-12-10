<#
 Smoke test del Sprint 6 (PostgreSQL, pagos, colas, dashboard, latencia) - PowerShell 5.1+ / 7+
 Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\smoke-sprint6.ps1
 Requiere:  php artisan migrate:fresh --seed  y  el servidor en marcha (artisan serve o docker compose)
 Opcional:  un worker en otra terminal (php artisan queue:work) para ver la factura en 200
#>
param([string]$BaseUrl = "http://localhost:8000/api/v1")

$script:ok = 0
$script:fail = 0

function Call([string]$Method, [string]$Path, [hashtable]$Headers = @{}, $Body = $null) {
    $h = @{ Accept = "application/json" }
    foreach ($k in $Headers.Keys) { $h[$k] = $Headers[$k] }
    $p = @{ Method = $Method; Uri = "$BaseUrl$Path"; Headers = $h; UseBasicParsing = $true }
    if ($Body) { $p.Body = ($Body | ConvertTo-Json -Depth 6); $p.ContentType = "application/json" }
    try {
        $r = Invoke-WebRequest @p
        $json = $null
        if ($r.Content -and $r.Headers["Content-Type"] -like "*json*") { $json = $r.Content | ConvertFrom-Json }
        return @{ Status = [int]$r.StatusCode; Body = $json; Headers = $r.Headers }
    } catch {
        $code = 0
        if ($_.Exception.Response) { $code = [int]$_.Exception.Response.StatusCode }
        return @{ Status = $code; Body = $null; Headers = @{} }
    }
}

function Check([string]$Name, $Expected, $Actual) {
    if ($Expected -eq $Actual) {
        Write-Host "  [OK]   $Name" -ForegroundColor Green
        $script:ok++
    } else {
        Write-Host "  [FAIL] $Name  (esperado: $Expected, recibido: $Actual)" -ForegroundColor Red
        $script:fail++
    }
}

function Token([string]$Tenant, [string]$Email) {
    $r = Call "Post" "/auth/login" @{ "X-Tenant" = $Tenant } @{ email = $Email; password = "password" }
    return @{ Authorization = "Bearer $($r.Body.access_token)" }
}

Write-Host "`n== Sprint 6: PostgreSQL, pagos, colas y latencia ==" -ForegroundColor Cyan

# ---------- Salud ----------
$ready = Call "Get" "/health/ready"
Check "readiness responde 200" 200 $ready.Status
Check "la base de datos es PostgreSQL" $true ($ready.Body.checks.database.engine -like "PostgreSQL*")

$cliente = Token "pizza-roma"   "cliente@pizzaroma.test"
$admin   = Token "pizza-roma"   "admin@pizzaroma.test"
$cocina  = Token "pizza-roma"   "cocina@pizzaroma.test"
$repart  = Token "pizza-roma"   "repartidor@pizzaroma.test"
$adminB  = Token "burger-house" "admin@burgerhouse.test"

$addressId = (Call "Get" "/addresses" $cliente).Body.data[0].id

# ---------- Catálogo: ILIKE + etiquetas N:M ----------
$search = Call "Get" "/products?search=MARGA" $cliente
Check "búsqueda ILIKE sin distinguir mayúsculas" 1 $search.Body.meta.total
$productId = $search.Body.data[0].id
$popular = Call "Get" "/products?tag=popular" $cliente
Check "filtro por etiqueta (tabla puente)" $true ($popular.Body.meta.total -ge 1)

# ---------- Pedido + pago ----------
$order = Call "Post" "/orders" $cliente @{ address_id = $addressId; items = @( @{ product_id = $productId; quantity = 2 } ) }
Check "crear pedido -> 201" 201 $order.Status
Check "nace pendiente de pago" "pendiente" $order.Body.data.status
Check "envío del negocio (settings JSONB)" "1.50" $order.Body.data.delivery_fee
$id = $order.Body.data.id

$r = Call "Get" "/orders/$id" $cocina
Check "la cocina no ve pedidos sin pagar" 404 $r.Status

$r = Call "Post" "/orders/$id/pay" $cliente @{ method = "tarjeta"; card_token = "tok_rechazada" }
Check "tarjeta rechazada -> 402" 402 $r.Status

$r = Call "Post" "/orders/$id/pay" $cliente @{ method = "tarjeta"; card_token = "tok_visa" }
Check "pago aprobado -> 200" 200 $r.Status
Check "pedido pagado" "pagado" $r.Body.data.status

$r = Call "Post" "/orders/$id/pay" $cliente @{ method = "efectivo" }
Check "no se cobra dos veces -> 409" 409 $r.Status

$r = Call "Get" "/orders/$id/payments" $cliente
Check "historial de intentos de pago" 2 $r.Body.data.Count

# ---------- Flujo con PUT /status genérico ----------
$r = Call "Put" "/orders/$id/status" $cocina @{ status = "confirmado" }
Check "PUT /status confirmado (cocina)" "confirmado" $r.Body.data.status
$r = Call "Put" "/orders/$id/status" $cocina @{ status = "entregado" }
Check "saltar estados -> 422" 422 $r.Status
$r = Call "Put" "/orders/$id/status" $cliente @{ status = "en_preparacion" }
Check "cliente no cocina -> 403" 403 $r.Status
$r = Call "Put" "/orders/$id/status" $admin @{ status = "pagado" }
Check "'pagado' solo cobrando -> 422" 422 $r.Status

$r = Call "Get" "/orders/$id" $adminB
Check "admin de otro negocio -> 404 (TenantScope + RLS)" 404 $r.Status

# ---------- Cancelar pagado = reembolso ----------
$o2 = (Call "Post" "/orders" $cliente @{ address_id = $addressId; items = @( @{ product_id = $productId; quantity = 1 } ) }).Body.data.id
Call "Post" "/orders/$o2/pay" $cliente @{ method = "transferencia"; reference = "TRX-001" } | Out-Null
$r = Call "Patch" "/orders/$o2/cancel" $cliente @{ reason = "Me equivoqué" }
Check "cliente cancela pagado antes de confirmar" "cancelado" $r.Body.data.status
$st = (Call "Get" "/orders/$o2/payments" $cliente).Body.data[0].status
Check "pago en reembolso (o ya reembolsado por el worker)" $true ($st -eq "reembolso_pendiente" -or $st -eq "reembolsado")

# ---------- Factura (job en cola) ----------
$r = Call "Get" "/orders/$id/invoice" $cliente
Check "factura: 200 (worker activo) o 202 (en cola)" $true ($r.Status -eq 200 -or $r.Status -eq 202)

# ---------- Notificaciones ----------
$r = Call "Get" "/notifications" $cliente
Check "endpoint de notificaciones" 200 $r.Status

# ---------- Dashboard + latencia ----------
$r = Call "Get" "/dashboard" $admin
Check "dashboard admin -> 200" 200 $r.Status
Check "serie de 7 días" 7 $r.Body.data.last_7_days.Count
Check "cabecera Server-Timing presente" $true ([bool]$r.Headers["Server-Timing"])
Write-Host "        Server-Timing: $($r.Headers['Server-Timing'])" -ForegroundColor DarkGray
$r = Call "Get" "/dashboard" $cocina
Check "dashboard cocina -> 403" 403 $r.Status

# ---------- Configuración del negocio ----------
$r = Call "Patch" "/tenant" $admin @{ settings = @{ opening_hours = @{ dom = "cerrado" } } }
Check "PATCH /tenant settings" "cerrado" $r.Body.data.settings.opening_hours.dom

Write-Host "`nResultado: $script:ok OK, $script:fail FAIL" -ForegroundColor ($(if ($script:fail -eq 0) { "Green" } else { "Red" }))
if ($script:fail -gt 0) { exit 1 }
