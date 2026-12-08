<#
 Smoke test del Sprint 4 (direcciones y pedidos) - PowerShell 5.1+ / 7+
 Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\smoke-sprint4.ps1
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

function ProductId($Headers, [string]$Search, [string]$Extra = "") {
    $r = Call "Get" "/products?search=$Search$Extra" $Headers
    return $r.Body.data[0].id
}

Write-Host "`n== Sprint 4: Direcciones y pedidos ==" -ForegroundColor Cyan

$cliente  = Token "pizza-roma"   "cliente@pizzaroma.test"
$admin    = Token "pizza-roma"   "admin@pizzaroma.test"
$cocina   = Token "pizza-roma"   "cocina@pizzaroma.test"
$repart   = Token "pizza-roma"   "repartidor@pizzaroma.test"
$clienteB = Token "burger-house" "cliente@burgerhouse.test"
$adminB   = Token "burger-house" "admin@burgerhouse.test"

# 1. Direcciones
$addr = Call "Post" "/addresses" $cliente @{ label = "Trabajo $(Get-Random)"; address_line = "Calle 10 y Av. 4"; phone = "0987654321" }
Check "Cliente crea dirección => 201" 201 $addr.Status

$r = Call "Get" "/addresses" $admin
Check "Admin no gestiona direcciones => 403" 403 $r.Status

$list = Call "Get" "/addresses" $cliente
$addressId = $list.Body.data[0].id

# 2. Crear pedido
$margarita = ProductId $cliente "Margarita"
$order = Call "Post" "/orders" $cliente @{
    address_id = $addressId
    notes = "Sin cebolla"
    items = @( @{ product_id = $margarita; quantity = 2 } )
}
Check "Cliente crea pedido => 201" 201 $order.Status
Check "Estado inicial pendiente" "pendiente" $order.Body.data.status
Check "Total = 2 x 8.50 (envío 0)" "17.00" $order.Body.data.total
$orderId = $order.Body.data.id

# 3. Reglas de negocio
$agua = ProductId $cliente "Agua"
$r = Call "Post" "/orders" $cliente @{ address_id = $addressId; items = @( @{ product_id = $agua; quantity = 1 } ) }
Check "Producto sin stock => 422" 422 $r.Status

$hawaiana = ProductId $admin "Hawaiana" "&is_active=0"
$r = Call "Post" "/orders" $cliente @{ address_id = $addressId; items = @( @{ product_id = $hawaiana; quantity = 1 } ) }
Check "Producto inactivo => 422" 422 $r.Status

$r = Call "Post" "/orders" $admin @{ address_id = $addressId; items = @( @{ product_id = $margarita; quantity = 1 } ) }
Check "Admin no crea pedidos => 403" 403 $r.Status

$r = Call "Post" "/orders" $cliente @{ address_id = $addressId; items = @() }
Check "Pedido sin productos => 422" 422 $r.Status

# 4. Visibilidad por rol
$r = Call "Get" "/orders" $cliente
Check "Cliente ve sus pedidos (>= 1)" $true ($r.Body.meta.total -ge 1)

$r = Call "Get" "/orders/$orderId" $cliente
Check "Cliente ve el detalle de su pedido => 200" 200 $r.Status

$r = Call "Get" "/orders/$orderId" $admin
Check "Admin ve el pedido => 200" 200 $r.Status

$r = Call "Get" "/orders/$orderId" $clienteB
Check "Cliente de otro tenant no lo ve => 404" 404 $r.Status

$r = Call "Get" "/orders/$orderId" $adminB
Check "Admin de otro tenant no lo ve => 404" 404 $r.Status

$r = Call "Get" "/orders" $cocina
$allowed = @("pendiente", "confirmado", "en_preparacion")
$bad = @($r.Body.data | Where-Object { $allowed -notcontains $_.status }).Count
Check "Cocina solo ve pendiente/confirmado/en_preparacion" 0 $bad

$r = Call "Get" "/orders" $repart
$allowed = @("listo", "en_camino")
$bad = @($r.Body.data | Where-Object { $allowed -notcontains $_.status }).Count
Check "Repartidor solo ve listo/en_camino" 0 $bad

$r = Call "Get" "/orders?status=inventado" $admin
Check "Filtro de estado inválido => 422" 422 $r.Status

Write-Host "`nResultado: $script:ok OK, $script:fail FAIL" -ForegroundColor Cyan
if ($script:fail -gt 0) { exit 1 }
