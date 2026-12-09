<#
 Smoke test del Sprint 5 (máquina de estados) - PowerShell 5.1+ / 7+
 Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\smoke-sprint5.ps1
 Requiere:  docker compose up -d  y  migrate:fresh --seed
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
        if ($r.Content) { $json = $r.Content | ConvertFrom-Json }
        return @{ Status = [int]$r.StatusCode; Body = $json }
    } catch {
        $code = 0
        if ($_.Exception.Response) { $code = [int]$_.Exception.Response.StatusCode }
        return @{ Status = $code; Body = $null }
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

Write-Host "`n== Sprint 5: Máquina de estados ==" -ForegroundColor Cyan

$cliente = Token "pizza-roma"   "cliente@pizzaroma.test"
$admin   = Token "pizza-roma"   "admin@pizzaroma.test"
$cocina  = Token "pizza-roma"   "cocina@pizzaroma.test"
$repart  = Token "pizza-roma"   "repartidor@pizzaroma.test"
$adminB  = Token "burger-house" "admin@burgerhouse.test"

$addressId = (Call "Get" "/addresses" $cliente).Body.data[0].id
$productId = (Call "Get" "/products?search=Margarita" $cliente).Body.data[0].id

function NewOrder() {
    $r = Call "Post" "/orders" $cliente @{ address_id = $addressId; items = @( @{ product_id = $productId; quantity = 1 } ) }
    return $r.Body.data.id
}

# ---------- Flujo completo ----------
$id = NewOrder
Check "Pedido creado (pendiente)" $true ($id -gt 0)

$r = Call "Get" "/orders/$id" $cocina
Check "Cocina ve 'confirmado' y 'cancelado' como acciones" "confirmado,cancelado" ($r.Body.data.available_transitions -join ",")

$r = Call "Patch" "/orders/$id/ready" $cocina
Check "Saltar estados (pendiente -> listo) => 422" 422 $r.Status

$r = Call "Patch" "/orders/$id/confirm" $cliente
Check "Cliente no puede confirmar => 403" 403 $r.Status

$r = Call "Patch" "/orders/$id/confirm" $cocina
Check "Cocina confirma => 200" 200 $r.Status
Check "Estado confirmado" "confirmado" $r.Body.data.status

$r = Call "Patch" "/orders/$id/confirm" $cocina
Check "Confirmar dos veces => 422" 422 $r.Status

$r = Call "Patch" "/orders/$id/preparing" $cocina
Check "Cocina: en preparación => 200" 200 $r.Status

$r = Call "Patch" "/orders/$id/ready" $cocina
Check "Cocina: listo => 200" 200 $r.Status

$r = Call "Patch" "/orders/$id/on-the-way" $cocina
Check "Cocina no despacha => 403" 403 $r.Status

$r = Call "Patch" "/orders/$id/on-the-way" $repart
Check "Repartidor toma el pedido => 200" 200 $r.Status
Check "Estado en_camino" "en_camino" $r.Body.data.status
Check "Pedido asignado al repartidor" $true ($null -ne $r.Body.data.courier_id)

$r = Call "Patch" "/orders/$id/delivered" $repart
Check "Repartidor entrega => 200" 200 $r.Status
Check "Estado entregado" "entregado" $r.Body.data.status

$r = Call "Get" "/orders/$id/history" $cliente
Check "Historial: 6 registros (creación + 5 cambios)" 6 $r.Body.data.Count

$r = Call "Patch" "/orders/$id/cancel" $cliente
Check "Un pedido entregado no se cancela => 422" 422 $r.Status

# ---------- Cancelaciones ----------
$id2 = NewOrder
$r = Call "Patch" "/orders/$id2/cancel" $cliente @{ reason = "Me equivoqué" }
Check "Cliente cancela su pedido pendiente => 200" 200 $r.Status
Check "Estado cancelado" "cancelado" $r.Body.data.status

$id3 = NewOrder
$r = Call "Patch" "/orders/$id3/cancel" $admin
Check "Admin cancela sin motivo => 422" 422 $r.Status
$r = Call "Patch" "/orders/$id3/cancel" $admin @{ reason = "Cliente no responde" }
Check "Admin cancela con motivo => 200" 200 $r.Status

$id4 = NewOrder
Call "Patch" "/orders/$id4/confirm" $cocina | Out-Null
$r = Call "Patch" "/orders/$id4/cancel" $cliente
Check "Cliente no cancela un pedido ya confirmado => 403" 403 $r.Status

# ---------- Aislamiento ----------
$r = Call "Patch" "/orders/$id4/cancel" $adminB @{ reason = "intruso" }
Check "Admin de otro tenant => 404" 404 $r.Status

$r = Call "Get" "/orders/$id4/history" $adminB
Check "Historial de otro tenant => 404" 404 $r.Status

Write-Host "`nResultado: $script:ok OK, $script:fail FAIL" -ForegroundColor Cyan
if ($script:fail -gt 0) { exit 1 }
