<#
 Smoke test del Sprint 3 (catálogo) - PowerShell 5.1+ / 7+
 Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\smoke-sprint3.ps1
 Requiere:  docker compose up -d  y  migrate:fresh --seed
#>
param([string]$BaseUrl = "http://localhost:8000/api/v1")

$script:ok = 0
$script:fail = 0

function Call([string]$Method, [string]$Path, [hashtable]$Headers = @{}, $Body = $null) {
    $h = @{ Accept = "application/json" }
    foreach ($k in $Headers.Keys) { $h[$k] = $Headers[$k] }
    $p = @{ Method = $Method; Uri = "$BaseUrl$Path"; Headers = $h; UseBasicParsing = $true }
    if ($Body) { $p.Body = ($Body | ConvertTo-Json); $p.ContentType = "application/json" }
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

Write-Host "`n== Sprint 3: Catálogo ==" -ForegroundColor Cyan

$admin   = Token "pizza-roma"   "admin@pizzaroma.test"
$cliente = Token "pizza-roma"   "cliente@pizzaroma.test"
$adminB  = Token "burger-house" "admin@burgerhouse.test"

# 1. Lectura según rol
$r = Call "Get" "/products" $admin
Check "Admin ve los 7 productos de Pizza Roma (incl. inactivo)" 7 $r.Body.meta.total

$r = Call "Get" "/products" $cliente
Check "Cliente ve solo los 6 productos activos" 6 $r.Body.meta.total

$r = Call "Get" "/products" $adminB
Check "Admin de Burger House ve sus 8 productos (no los de Pizza Roma)" 8 $r.Body.meta.total

$r = Call "Get" "/categories" $cliente
Check "Cliente ve las 3 categorías activas" 3 $r.Body.data.Count

# 2. Escritura: RBAC
$r = Call "Post" "/products" $cliente @{ name = "Intruso"; price = 1 }
Check "Cliente no puede crear productos => 403" 403 $r.Status

# 3. CRUD admin
$cat = Call "Post" "/categories" $admin @{ name = "Entradas $(Get-Random)"; description = "Para empezar" }
Check "Admin crea categoría => 201" 201 $cat.Status
$catId = $cat.Body.data.id

$prod = Call "Post" "/products" $admin @{ name = "Bruschetta"; price = 3.5; stock = 20; category_id = $catId }
Check "Admin crea producto => 201" 201 $prod.Status
Check "Precio con 2 decimales" "3.50" $prod.Body.data.price
$prodId = $prod.Body.data.id

$r = Call "Patch" "/products/$prodId" $admin @{ price = 4.25 }
Check "Admin actualiza precio => 200" 200 $r.Status
Check "Nuevo precio" "4.25" $r.Body.data.price

$r = Call "Patch" "/products/$prodId/toggle" $admin
Check "Toggle desactiva el producto" $false $r.Body.data.is_active

$r = Call "Get" "/products/$prodId" $cliente
Check "Cliente no ve un producto inactivo => 404" 404 $r.Status

# 4. Validaciones
$r = Call "Post" "/products" $admin @{ name = "Malo"; price = -5 }
Check "Precio negativo => 422" 422 $r.Status

# 5. Aislamiento
$r = Call "Get" "/products/$prodId" $adminB
Check "Admin de otro tenant no ve el producto por ID => 404" 404 $r.Status

$r = Call "Delete" "/products/$prodId" $adminB
Check "Admin de otro tenant no puede borrarlo => 404" 404 $r.Status

$r = Call "Post" "/products" $adminB @{ name = "Cruce"; price = 2; category_id = $catId }
Check "Categoría de otro tenant en un producto => 422" 422 $r.Status

# 6. Eliminación
$r = Call "Delete" "/categories/$catId" $admin
Check "Categoría con productos no se elimina => 409" 409 $r.Status

$r = Call "Delete" "/products/$prodId" $admin
Check "Admin elimina producto (soft delete) => 204" 204 $r.Status

$r = Call "Delete" "/categories/$catId" $admin
Check "Categoría vacía se elimina => 204" 204 $r.Status

Write-Host "`nResultado: $script:ok OK, $script:fail FAIL" -ForegroundColor Cyan
if ($script:fail -gt 0) { exit 1 }
