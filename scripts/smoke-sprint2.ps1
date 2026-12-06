<#
 Smoke test del Sprint 2 (PowerShell 5.1+ / 7+).
 Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\smoke-sprint2.ps1
 Requiere:  docker compose up -d  y  migrate:fresh --seed
#>
param([string]$BaseUrl = "http://localhost:8000/api/v1")

$script:ok = 0
$script:fail = 0

function Call([string]$Method, [string]$Path, [hashtable]$Headers = @{}, $Body = $null) {
    $h = @{ Accept = "application/json" }
    foreach ($k in $Headers.Keys) { $h[$k] = $Headers[$k] }
    $p = @{ Method = $Method; Uri = "$BaseUrl$Path"; Headers = $h; ContentType = "application/json" }
    if ($Body) { $p.Body = ($Body | ConvertTo-Json) }
    try {
        $r = Invoke-RestMethod @p
        return @{ Status = 200; Body = $r }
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

function Login([string]$Tenant, [string]$Email) {
    return Call "Post" "/auth/login" @{ "X-Tenant" = $Tenant } @{ email = $Email; password = "password" }
}

Write-Host "`n== Sprint 2: Autenticación y aislamiento ==" -ForegroundColor Cyan

# 1. Login y /me
$admin = Login "pizza-roma" "admin@pizzaroma.test"
Check "Login admin Pizza Roma" 200 $admin.Status
$tokenAdmin = $admin.Body.access_token
$authAdmin = @{ Authorization = "Bearer $tokenAdmin" }

$me = Call "Get" "/auth/me" $authAdmin
Check "GET /auth/me con token" 200 $me.Status
Check "El rol del usuario es admin" "admin" $me.Body.user.role

# 2. Sin tenant / sin token / password incorrecto
$r = Call "Post" "/auth/login" @{} @{ email = "admin@pizzaroma.test"; password = "password" }
Check "Login sin X-Tenant => 400" 400 $r.Status

$r = Call "Get" "/auth/me"
Check "GET /auth/me sin token => 401" 401 $r.Status

$r = Call "Post" "/auth/login" @{ "X-Tenant" = "pizza-roma" } @{ email = "admin@pizzaroma.test"; password = "mala" }
Check "Login con password incorrecto => 401" 401 $r.Status

# 3. Aislamiento
$r = Call "Get" "/auth/me" @{ Authorization = "Bearer $tokenAdmin"; "X-Tenant" = "burger-house" }
Check "Token de Pizza Roma + X-Tenant Burger House => 403" 403 $r.Status

$users = Call "Get" "/users" $authAdmin
Check "Admin lista usuarios => 200" 200 $users.Status
Check "Admin ve solo los 4 usuarios de su tenant" 4 $users.Body.data.Count

$burger = Login "burger-house" "admin@burgerhouse.test"
$burgerUserId = $burger.Body.user.id
$r = Call "Get" "/users/$burgerUserId" $authAdmin
Check "Usuario de OTRO tenant por ID => 404" 404 $r.Status

# 4. RBAC
$cliente = Login "pizza-roma" "cliente@pizzaroma.test"
$r = Call "Get" "/users" @{ Authorization = "Bearer $($cliente.Body.access_token)" }
Check "Cliente en /users => 403" 403 $r.Status

# 5. Refresh y logout
$ref = Call "Post" "/auth/refresh" $authAdmin
Check "Refresh => 200" 200 $ref.Status
$newAuth = @{ Authorization = "Bearer $($ref.Body.access_token)" }

$r = Call "Post" "/auth/logout" $newAuth
Check "Logout => 200" 200 $r.Status

$r = Call "Get" "/auth/me" $newAuth
Check "Token tras logout => 401" 401 $r.Status

Write-Host "`nResultado: $script:ok OK, $script:fail FAIL" -ForegroundColor Cyan
if ($script:fail -gt 0) { exit 1 }
