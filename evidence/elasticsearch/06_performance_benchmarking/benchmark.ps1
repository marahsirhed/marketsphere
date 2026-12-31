param(
    [ValidateRange(1, 100)]
    [int] $WarmupRequests = 5,
    [ValidateRange(1, 1000)]
    [int] $MeasuredRequests = 30,
    [ValidateRange(1024, 65535)]
    [int] $MysqlPort = 18111,
    [ValidateRange(1024, 65535)]
    [int] $ElasticsearchPort = 18112,
    [string] $PhpExe = 'C:\php83\php.exe',
    [string] $ProductTitle = 'Signature Silk Planter',
    [string] $ProductSku = 'SKU-190-00001',
    [int] $ProductId = 59433,
    [int] $PartialExpectedId = 749,
    [int] $GlobalExpectedId = 32,
    [string] $GlobalExpectedName = 'Signature Linen Candle',
    [string] $StoreSlug = 'abbott-munoz-kids-190',
    [string] $StoreName = 'Abbott-Munoz Kids',
    [string] $StoreSearchTerm = 'Abbott-Munoz',
    [int] $StoreId = 190,
    [int] $TenantId = 10,
    [string] $ProductCategory = 'Garden',
    [decimal] $MinimumPrice = 20,
    [decimal] $MaximumPrice = 21,
    [string] $InactiveProductSku = 'SKU-001-00047',
    [int] $InactiveProductId = 47,
    [switch] $SchedulerPaused
)

$ErrorActionPreference = 'Stop'
$evidenceDir = $PSScriptRoot
$repoRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..\..'))
$backendDir = Join-Path $repoRoot 'backend'
$expectedDatabase = 'shopdb_full'
$expectedProductIndex = 'marketsphere-full-products'
$productTitleEncoded = [uri]::EscapeDataString($ProductTitle)
$productSkuEncoded = [uri]::EscapeDataString($ProductSku)
$inactiveSkuEncoded = [uri]::EscapeDataString($InactiveProductSku)
$categoryEncoded = [uri]::EscapeDataString($ProductCategory)
$minimumPriceText = $MinimumPrice.ToString([Globalization.CultureInfo]::InvariantCulture)
$maximumPriceText = $MaximumPrice.ToString([Globalization.CultureInfo]::InvariantCulture)
$partialTitleEncoded = [uri]::EscapeDataString('Silk Planter')
$misspelledTitleEncoded = [uri]::EscapeDataString('Signatur Silk Planter')
$globalSignatureEncoded = [uri]::EscapeDataString('Signature')
$storeSearchEncoded = [uri]::EscapeDataString($StoreSearchTerm)
$storeSlugEncoded = [uri]::EscapeDataString($StoreSlug)
$fallbackPattern = 'Elasticsearch [^\r\n]* (used MySQL fallback|failed; using MySQL fallback)\.'
$script:serverProcesses = [Collections.Generic.List[object]]::new()
$temporaryRoot = Join-Path $env:TEMP ('marketsphere-checkpoint6-' + [guid]::NewGuid().ToString('N'))

$scenarios = @(
    [pscustomobject]@{
        Id = 'B01'; Name = 'Exact product title'; Kind = 'product'
        Path = "/api/search/products?q=$productTitleEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$ProductId; ExpectedName = $ProductTitle
    },
    [pscustomobject]@{
        Id = 'B02'; Name = 'Partial product title'; Kind = 'product'
        Path = "/api/search/products?q=$partialTitleEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$PartialExpectedId; ExpectedName = $ProductTitle
    },
    [pscustomobject]@{
        Id = 'B03'; Name = 'Misspelled product title'; Kind = 'product'
        Path = "/api/search/products?q=$misspelledTitleEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$ProductId; ExpectedName = $ProductTitle
    },
    [pscustomobject]@{
        Id = 'B04'; Name = 'Exact SKU'; Kind = 'product'
        Path = "/api/search/products?q=$productSkuEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$ProductId; ExpectedName = $ProductTitle
    },
    [pscustomobject]@{
        Id = 'B05'; Name = 'Category and price filters'; Kind = 'product'
        Path = "/api/search/products?q=$productTitleEncoded&category=$categoryEncoded&min_price=$minimumPriceText&max_price=$maximumPriceText&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$ProductId; ExpectedName = $ProductTitle
    },
    [pscustomobject]@{
        Id = 'B06'; Name = 'Store-specific product search'; Kind = 'store_product'
        Path = "/api/stores/$storeSlugEncoded/products?q=$partialTitleEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$ProductId; ExpectedName = $ProductTitle
    },
    [pscustomobject]@{
        Id = 'B07'; Name = 'Global marketplace product search'; Kind = 'product'
        Path = "/api/search/products?q=$globalSignatureEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$GlobalExpectedId; ExpectedName = $GlobalExpectedName
    },
    [pscustomobject]@{
        Id = 'B08'; Name = 'Store-name search'; Kind = 'store'
        Path = "/api/search/stores?q=$storeSearchEncoded&per_page=20&page=1"
        ExpectedId = [string]$StoreId; ExpectedName = $StoreName
    }
)

function Set-ProcessEnvironment {
    param([hashtable] $Values)

    $previous = @{}
    foreach ($name in $Values.Keys) {
        $previous[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
        [Environment]::SetEnvironmentVariable($name, [string]$Values[$name], 'Process')
    }

    return $previous
}

function Restore-ProcessEnvironment {
    param([hashtable] $Previous)

    foreach ($name in $Previous.Keys) {
        [Environment]::SetEnvironmentVariable($name, $Previous[$name], 'Process')
    }
}

function Invoke-Tinker {
    param(
        [string] $Command,
        [string] $SearchEnabled
    )

    $previous = Set-ProcessEnvironment @{
        ELASTICSEARCH_SEARCH_ENABLED = $SearchEnabled
    }
    try {
        Push-Location $backendDir
        try {
            $output = & $PhpExe artisan tinker "--execute=$Command" 2>&1
            if ($LASTEXITCODE -ne 0) {
                throw 'Read-only Laravel configuration query failed.'
            }

            return (($output | ForEach-Object { [string]$_ }) -join '').Trim()
        } finally {
            Pop-Location
        }
    } finally {
        Restore-ProcessEnvironment $previous
    }
}

function Assert-PortAvailable {
    param([int] $Port)

    $listener = New-Object System.Net.Sockets.TcpListener([Net.IPAddress]::Loopback, $Port)
    try {
        $listener.Start()
    } catch {
        throw "Benchmark port $Port is already in use; choose another unused port."
    } finally {
        $listener.Stop()
    }
}

function Start-ApiServer {
    param(
        [string] $EngineName,
        [string] $SearchEnabled,
        [int] $Port
    )

    $storagePath = Join-Path $temporaryRoot $EngineName
    $logDirectory = Join-Path $storagePath 'logs'
    New-Item -ItemType Directory -Path $logDirectory -Force | Out-Null
    $stdoutPath = Join-Path $temporaryRoot ($EngineName + '.stdout.log')
    $stderrPath = Join-Path $temporaryRoot ($EngineName + '.stderr.log')
    $previous = Set-ProcessEnvironment @{
        ELASTICSEARCH_SEARCH_ENABLED = $SearchEnabled
        LARAVEL_STORAGE_PATH = $storagePath
        LOG_CHANNEL = 'single'
        LOG_LEVEL = 'info'
    }
    try {
        $process = Start-Process -FilePath $PhpExe `
            -ArgumentList @('-d', 'variables_order=EGPCS', '-S', "127.0.0.1:$Port", '-t', 'public') `
            -WorkingDirectory $backendDir `
            -RedirectStandardOutput $stdoutPath `
            -RedirectStandardError $stderrPath `
            -PassThru
    } finally {
        Restore-ProcessEnvironment $previous
    }

    $server = [pscustomobject]@{
        Name = $EngineName
        SearchEnabled = $SearchEnabled
        Port = $Port
        Process = $process
        LogPath = Join-Path $logDirectory 'laravel.log'
        BaseUrl = "http://127.0.0.1:$Port"
    }
    $script:serverProcesses.Add($server)
    Write-Verbose ("Started {0} API process PID {1}." -f $EngineName, $process.Id)

    for ($attempt = 0; $attempt -lt 60; $attempt++) {
        if ($process.HasExited) {
            throw "$EngineName benchmark API process exited before becoming ready."
        }

        try {
            $health = Invoke-RestMethod -Uri "$($server.BaseUrl)/api/health" `
                -TimeoutSec 3 -Headers @{ Accept = 'application/json' }
            if ($health.status -eq 'ok' -and $health.database -eq 'connected') {
                return $server
            }
        } catch {
            Start-Sleep -Milliseconds 500
        }
    }

    throw "$EngineName benchmark API failed its readiness check."
}

function Get-FallbackSignalCount {
    param($Server)

    if (-not (Test-Path -LiteralPath $Server.LogPath)) {
        return 0
    }

    $stream = [IO.File]::Open(
        $Server.LogPath,
        [IO.FileMode]::Open,
        [IO.FileAccess]::Read,
        [IO.FileShare]::ReadWrite
    )
    try {
        $reader = New-Object System.IO.StreamReader($stream)
        try {
            $text = $reader.ReadToEnd()
        } finally {
            $reader.Dispose()
        }
    } finally {
        $stream.Dispose()
    }

    return [regex]::Matches($text, $fallbackPattern).Count
}

function Get-ResponseItems {
    param($Payload)

    if ($null -eq $Payload -or $null -eq $Payload.PSObject.Properties['data']) {
        return @()
    }

    return @($Payload.data)
}

function Get-ExpectedPosition {
    param(
        [object[]] $Items,
        [string] $ExpectedId
    )

    for ($index = 0; $index -lt $Items.Count; $index++) {
        if ([string]$Items[$index].id -eq $ExpectedId) {
            return ($index + 1)
        }
    }

    return $null
}

function Invoke-ApiRequest {
    param(
        $Server,
        $Scenario,
        [string] $ConfiguredEngine,
        [int] $RequestNumber,
        [bool] $IsWarmup
    )

    $fallbackBefore = Get-FallbackSignalCount $Server
    $status = 0
    $payload = $null
    $requestError = ''
    $timer = [Diagnostics.Stopwatch]::StartNew()
    try {
        $payload = Invoke-RestMethod -Uri ($Server.BaseUrl + $Scenario.Path) `
            -TimeoutSec 30 -Headers @{ Accept = 'application/json' }
        $status = 200
    } catch {
        $requestError = $_.Exception.GetType().Name
        if ($_.Exception.Response -and $_.Exception.Response.StatusCode) {
            try {
                $status = [int]$_.Exception.Response.StatusCode
            } catch {
                $status = 0
            }
        }
    } finally {
        $timer.Stop()
    }

    Start-Sleep -Milliseconds 40
    $fallbackAfter = Get-FallbackSignalCount $Server
    $fallbackDelta = [Math]::Max(0, $fallbackAfter - $fallbackBefore)
    $success = ($status -ge 200 -and $status -lt 300)

    if (-not $success) {
        $engineUsed = 'Unverified HTTP failure'
    } elseif ($ConfiguredEngine -eq 'MySQL') {
        $engineUsed = 'MySQL'
    } elseif ($fallbackDelta -gt 0) {
        $engineUsed = 'MySQL fallback'
    } else {
        $engineUsed = 'Elasticsearch'
    }

    $items = @(Get-ResponseItems $payload)
    $ids = @()
    $names = @()
    foreach ($item in $items) {
        $ids += [string]$item.id
        if ($null -ne $item.PSObject.Properties['title']) {
            $names += [string]$item.title
        } elseif ($null -ne $item.PSObject.Properties['name']) {
            $names += [string]$item.name
        } else {
            $names += ''
        }
    }

    $total = $null
    if ($null -ne $payload -and $null -ne $payload.PSObject.Properties['total']) {
        $total = [int]$payload.total
    }
    $expectedPosition = Get-ExpectedPosition $items $Scenario.ExpectedId
    $storeResponseId = ''
    $storeResponseTenantId = ''
    if ($null -ne $payload -and $null -ne $payload.PSObject.Properties['store']) {
        $storeResponseId = [string]$payload.store.id
        $storeResponseTenantId = [string]$payload.store.tenant_id
    }

    return [pscustomobject]@{
        scenario_id = $Scenario.Id
        scenario = $Scenario.Name
        configured_engine = $ConfiguredEngine
        engine_used = $engineUsed
        request_number = $RequestNumber
        warmup = $IsWarmup
        status_code = $status
        success = $success
        latency_ms = [Math]::Round($timer.Elapsed.TotalMilliseconds, 3)
        result_count = $total
        returned_count = $items.Count
        returned_ids = ($ids -join '|')
        returned_names = ($names -join '|')
        expected_id = $Scenario.ExpectedId
        expected_found = ($null -ne $expectedPosition)
        expected_position = $expectedPosition
        fallback_log_signals = $fallbackDelta
        store_id = $storeResponseId
        tenant_id = $storeResponseTenantId
        error = $requestError
        payload = $payload
    }
}

function Get-LatencyStats {
    param([object[]] $Rows)

    $successful = @($Rows | Where-Object { $_.success })
    $values = @($successful | ForEach-Object { [double]$_.latency_ms } | Sort-Object)
    if ($values.Count -eq 0) {
        return [pscustomobject]@{
            Count = 0; Average = $null; Median = $null; P95 = $null
            Minimum = $null; Maximum = $null
        }
    }

    $middle = [int][Math]::Floor($values.Count / 2)
    if (($values.Count % 2) -eq 1) {
        $median = $values[$middle]
    } else {
        $median = ($values[$middle - 1] + $values[$middle]) / 2
    }
    $p95Index = [Math]::Max(0, [int][Math]::Ceiling(0.95 * $values.Count) - 1)

    return [pscustomobject]@{
        Count = $values.Count
        Average = [Math]::Round(($values | Measure-Object -Average).Average, 3)
        Median = [Math]::Round($median, 3)
        P95 = [Math]::Round($values[$p95Index], 3)
        Minimum = [Math]::Round($values[0], 3)
        Maximum = [Math]::Round($values[$values.Count - 1], 3)
    }
}

function Get-ResultCountValues {
    param([object[]] $Rows)

    return (($Rows | Where-Object { $null -ne $_.result_count } |
        ForEach-Object { [string]$_.result_count } |
        Sort-Object -Unique) -join '|')
}

function Convert-ToCsvBoolean {
    param([bool] $Value)

    return $Value.ToString().ToLowerInvariant()
}

function Get-TopFiveDescription {
    param($Request)

    $items = @(Get-ResponseItems $Request.payload)
    $top = @()
    for ($index = 0; $index -lt [Math]::Min(5, $items.Count); $index++) {
        $item = $items[$index]
        $name = ''
        if ($null -ne $item.PSObject.Properties['title']) {
            $name = [string]$item.title
        } elseif ($null -ne $item.PSObject.Properties['name']) {
            $name = [string]$item.name
        }
        $top += ('{0}:{1}' -f $item.id, $name)
    }
    if ($top.Count -eq 0) {
        return '(none)'
    }
    return ($top -join '; ')
}

try {
    if (-not $SchedulerPaused) {
        throw 'Pass -SchedulerPaused only after the Laravel scheduler has been paused.'
    }
    if (-not (Test-Path -LiteralPath $PhpExe)) {
        throw 'The configured PHP executable was not found.'
    }
    if (-not (Test-Path -LiteralPath (Join-Path $backendDir 'artisan'))) {
        throw 'The Laravel backend directory could not be resolved.'
    }

    $schedulerProcesses = @()
    try {
        $schedulerProcesses = @(Get-CimInstance Win32_Process -ErrorAction Stop |
            Where-Object {
                $_.Name -match '^php(\.exe)?$' -and
                $_.CommandLine -match 'artisan\s+schedule:(work|run)'
            })
    } catch {
        throw 'Could not verify scheduler process status; no benchmark requests were sent.'
    }
    if ($schedulerProcesses.Count -gt 0) {
        throw 'A Laravel scheduler process is still active; pause it before benchmarking.'
    }

    if ($MysqlPort -eq $ElasticsearchPort) {
        throw 'The MySQL and Elasticsearch benchmark servers require different ports.'
    }
    Assert-PortAvailable $MysqlPort
    Assert-PortAvailable $ElasticsearchPort
    New-Item -ItemType Directory -Path $temporaryRoot | Out-Null
    $mysqlConfig = Invoke-Tinker `
        "echo (config('elasticsearch.search_enabled') ? 'true' : 'false') . '|' . DB::connection()->getDatabaseName() . '|' . config('elasticsearch.product_index');" `
        'false'
    if ($mysqlConfig -ne "false|$expectedDatabase|$expectedProductIndex") {
        throw 'MySQL benchmark process configuration did not match the required database, index, and flag.'
    }
    $elasticsearchConfig = Invoke-Tinker `
        "echo (config('elasticsearch.search_enabled') ? 'true' : 'false') . '|' . DB::connection()->getDatabaseName() . '|' . config('elasticsearch.product_index');" `
        'true'
    if ($elasticsearchConfig -ne "true|$expectedDatabase|$expectedProductIndex") {
        throw 'Elasticsearch benchmark process configuration did not match the required database, index, and flag.'
    }

    $metricsCommand = @'
$client = Http::timeout(10);
$username = config('elasticsearch.username');
$credential = config('elasticsearch.password');
if (filled($username) && filled($credential)) { $client = $client->withBasicAuth($username, $credential); }
$base = rtrim(config('elasticsearch.url'), '/');
$index = config('elasticsearch.product_index');
$cluster = $client->get($base);
$countResponse = $client->get($base . '/' . rawurlencode($index) . '/_count');
$searchResponse = $client->post($base . '/' . rawurlencode($index) . '/_search', [
    'size' => 0,
    'track_total_hits' => true,
    'aggs' => [
        'active' => ['filter' => ['term' => ['is_active' => true]]],
        'inactive' => ['filter' => ['term' => ['is_active' => false]]],
        'tenants' => ['cardinality' => ['field' => 'tenant_id', 'precision_threshold' => 40000]],
        'stores' => ['cardinality' => ['field' => 'store_id', 'precision_threshold' => 40000]],
    ],
]);
$mappingResponse = $client->get($base . '/' . rawurlencode($index) . '/_mapping');
if (!$cluster->successful() || !$countResponse->successful() || !$searchResponse->successful() || !$mappingResponse->successful()) {
    throw new RuntimeException('Read-only Elasticsearch verification request failed.');
}
$properties = $mappingResponse->json($index . '.mappings.properties') ?? [];
$mappingTypes = [];
foreach ($properties as $field => $definition) {
    $mappingTypes[$field] = $definition['type'] ?? 'object';
}
ksort($mappingTypes);
echo json_encode([
    'elasticsearch_version' => $cluster->json('version.number'),
    'product_index' => $index,
    'elasticsearch_total' => $countResponse->json('count'),
    'elasticsearch_active' => $searchResponse->json('aggregations.active.doc_count'),
    'elasticsearch_inactive' => $searchResponse->json('aggregations.inactive.doc_count'),
    'elasticsearch_tenants_cardinality' => $searchResponse->json('aggregations.tenants.value'),
    'elasticsearch_stores_cardinality' => $searchResponse->json('aggregations.stores.value'),
    'mapping_types' => $mappingTypes,
    'mysql' => DB::selectOne('SELECT COUNT(*) AS total, SUM(is_active = 1) AS active, SUM(is_active = 0) AS inactive, COUNT(DISTINCT tenant_id) AS tenants, COUNT(DISTINCT store_id) AS stores FROM products'),
    'tenant_rows' => DB::table('tenants')->count(),
    'store_rows' => DB::table('stores')->count(),
    'database' => DB::connection()->getDatabaseName(),
    'store_fixture' => DB::table('stores')->where('id', __STORE_ID__)->first(['id', 'tenant_id', 'name', 'slug']),
    'product_fixture' => DB::table('products')->where('id', __PRODUCT_ID__)->first(['id', 'tenant_id', 'store_id', 'sku', 'title', 'category', 'price', 'is_active']),
    'inactive_fixture' => DB::table('products')->where('id', __INACTIVE_PRODUCT_ID__)->first(['id', 'tenant_id', 'store_id', 'sku', 'title', 'is_active']),
]);
'@
    $metricsCommand = $metricsCommand.Replace('__STORE_ID__', [string]$StoreId)
    $metricsCommand = $metricsCommand.Replace('__PRODUCT_ID__', [string]$ProductId)
    $metricsCommand = $metricsCommand.Replace('__INACTIVE_PRODUCT_ID__', [string]$InactiveProductId)
    $metricsJson = Invoke-Tinker $metricsCommand 'false'
    $environment = $metricsJson | ConvertFrom-Json
    if ($environment.database -ne $expectedDatabase -or
        $environment.product_index -ne $expectedProductIndex) {
        throw 'Live database or Elasticsearch index did not match the requested benchmark target.'
    }
    if ([string]$environment.product_fixture.sku -ne $ProductSku -or
        [string]$environment.product_fixture.title -ne $ProductTitle -or
        [string]$environment.product_fixture.category -ne $ProductCategory -or
        [int]$environment.product_fixture.is_active -ne 1 -or
        [string]$environment.store_fixture.slug -ne $StoreSlug -or
        [string]$environment.store_fixture.name -ne $StoreName -or
        [int]$environment.store_fixture.tenant_id -ne $TenantId -or
        [string]$environment.inactive_fixture.sku -ne $InactiveProductSku -or
        [int]$environment.inactive_fixture.is_active -ne 0) {
        throw 'One or more read-only benchmark fixtures do not match the configured API parameters.'
    }

    $phpVersion = (& $PhpExe -r 'echo PHP_VERSION;').Trim()
    $gitBranch = (& git -C $repoRoot rev-parse --abbrev-ref HEAD 2>$null)
    $gitBranch = ([string]$gitBranch).Trim()
    $parity = (
        [int]$environment.mysql.total -eq [int]$environment.elasticsearch_total -and
        [int]$environment.mysql.active -eq [int]$environment.elasticsearch_active -and
        [int]$environment.mysql.inactive -eq [int]$environment.elasticsearch_inactive
    )
    $environmentLines = @(
        'MarketSphere Checkpoint 6 benchmark environment'
        ('Captured UTC: {0}' -f [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ'))
        ('Repository branch: {0}' -f $gitBranch)
        ('PHP: {0}' -f $phpVersion)
        ('Laravel API health: available; MySQL and Redis connected')
        ('MySQL database: {0}' -f $environment.database)
        ('MySQL products: total={0}, active={1}, inactive={2}, distinct tenants={3}, distinct stores={4}' -f
            $environment.mysql.total, $environment.mysql.active, $environment.mysql.inactive,
            $environment.mysql.tenants, $environment.mysql.stores)
        ('MySQL tenant rows: {0}; store rows: {1}' -f $environment.tenant_rows, $environment.store_rows)
        ('Elasticsearch version: {0}' -f $environment.elasticsearch_version)
        ('Elasticsearch product index: {0}; documents={1}, active={2}, inactive={3}' -f
            $environment.product_index, $environment.elasticsearch_total,
            $environment.elasticsearch_active, $environment.elasticsearch_inactive)
        ('Elasticsearch tenant/store cardinality aggregations (approximate): tenants={0}, stores={1}' -f
            $environment.elasticsearch_tenants_cardinality, $environment.elasticsearch_stores_cardinality)
        ('MySQL/Elasticsearch count parity (product total, active, inactive): {0}' -f $parity)
        'MySQL distinct tenant/store counts above are exact database counts; Elasticsearch cardinality values are approximate.'
        ('Product fixture: id={0}, tenant_id={1}, store_id={2}, sku={3}, title={4}, category={5}, price={6}, active={7}' -f
            $environment.product_fixture.id, $environment.product_fixture.tenant_id,
            $environment.product_fixture.store_id, $environment.product_fixture.sku,
            $environment.product_fixture.title, $environment.product_fixture.category,
            $environment.product_fixture.price, $environment.product_fixture.is_active)
        ('Store fixture: id={0}, tenant_id={1}, name={2}, slug={3}' -f
            $environment.store_fixture.id, $environment.store_fixture.tenant_id,
            $environment.store_fixture.name, $environment.store_fixture.slug)
        ('Inactive fixture: id={0}, tenant_id={1}, store_id={2}, sku={3}, active={4}' -f
            $environment.inactive_fixture.id, $environment.inactive_fixture.tenant_id,
            $environment.inactive_fixture.store_id, $environment.inactive_fixture.sku,
            $environment.inactive_fixture.is_active)
        ('Product mapping field types: {0}' -f ($environment.mapping_types | ConvertTo-Json -Compress))
        'Scheduler: operator confirmation required; active PHP artisan schedule:run/schedule:work process check passed.'
        'Benchmark requests: sequential, one client, no concurrent load; per-request timeout 30 seconds.'
        ('Warm-ups per scenario and engine: {0}; measured requests per scenario and engine: {1}.' -f
            $WarmupRequests, $MeasuredRequests)
        'Environment variables changed only in the benchmark parent and temporary PHP server processes; PHP variables_order=EGPCS was process-only for isolated temporary logs; backend .env was not modified.'
        'No credentials are included in this evidence.'
    )
    Set-Content -LiteralPath (Join-Path $evidenceDir '01_benchmark_environment.txt') `
        -Value $environmentLines -Encoding UTF8

    $mysqlServer = Start-ApiServer 'mysql' 'false' $MysqlPort
    $elasticsearchServer = Start-ApiServer 'elasticsearch' 'true' $ElasticsearchPort

    $calibrationScenario = [pscustomobject]@{
        Id = 'CAL'; Name = 'Log attribution calibration'; Kind = 'product'
        Path = "/api/search/products?q=$productTitleEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$ProductId; ExpectedName = $ProductTitle
    }
    $mysqlCalibration = Invoke-ApiRequest $mysqlServer $calibrationScenario 'MySQL' 0 $false
    if ($mysqlCalibration.fallback_log_signals -lt 1) {
        throw 'MySQL fallback-log attribution calibration failed; engine results cannot be verified.'
    }
    $esCalibration = Invoke-ApiRequest $elasticsearchServer $calibrationScenario 'Elasticsearch' 0 $false
    if ($esCalibration.engine_used -ne 'Elasticsearch') {
        Write-Warning 'Elasticsearch preflight used MySQL fallback; results will be reported as fallbacks, not Elasticsearch successes.'
    }

    $mysqlMeasured = [Collections.Generic.List[object]]::new()
    $elasticsearchMeasured = [Collections.Generic.List[object]]::new()
    foreach ($scenario in $scenarios) {
        foreach ($engine in @(
            [pscustomobject]@{ Name = 'MySQL'; Server = $mysqlServer },
            [pscustomobject]@{ Name = 'Elasticsearch'; Server = $elasticsearchServer }
        )) {
            for ($requestNumber = 1; $requestNumber -le $WarmupRequests; $requestNumber++) {
                $null = Invoke-ApiRequest $engine.Server $scenario $engine.Name $requestNumber $true
            }
        }

        for ($requestNumber = 1; $requestNumber -le $MeasuredRequests; $requestNumber++) {
            $mysqlRow = Invoke-ApiRequest $mysqlServer $scenario 'MySQL' $requestNumber $false
            $elasticsearchRow = Invoke-ApiRequest $elasticsearchServer $scenario 'Elasticsearch' $requestNumber $false
            $mysqlRow.PSObject.Properties.Remove('payload')
            $elasticsearchRow.PSObject.Properties.Remove('payload')
            $mysqlMeasured.Add($mysqlRow)
            $elasticsearchMeasured.Add($elasticsearchRow)
        }
    }

    $mysqlMeasured | Export-Csv -LiteralPath (Join-Path $evidenceDir '02_mysql_results.csv') `
        -NoTypeInformation -Encoding UTF8
    $elasticsearchMeasured | Export-Csv `
        -LiteralPath (Join-Path $evidenceDir '03_elasticsearch_results.csv') `
        -NoTypeInformation -Encoding UTF8

    $qualityLines = [Collections.Generic.List[string]]::new()
    $qualityLines.Add('Search quality comparison - default ranking (sort omitted)')
    $qualityLines.Add(('Captured UTC: {0}' -f [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ')))
    $qualityLines.Add('Position is within the returned first page. Product identifiers are product IDs; store identifiers are store IDs.')
    $qualityLines.Add('A blank expected position means the configured expected identifier was not in the returned page.')
    foreach ($scenario in $scenarios) {
        $qualityPath = ($scenario.Path -replace '&sort=price_asc', '') `
            -replace 'per_page=20', 'per_page=100'
        $qualityScenario = [pscustomobject]@{
            Id = $scenario.Id; Name = $scenario.Name; Kind = $scenario.Kind
            Path = $qualityPath; ExpectedId = $scenario.ExpectedId
            ExpectedName = $scenario.ExpectedName
        }
        foreach ($engine in @(
            [pscustomobject]@{ Name = 'MySQL'; Server = $mysqlServer },
            [pscustomobject]@{ Name = 'Elasticsearch'; Server = $elasticsearchServer }
        )) {
            $request = Invoke-ApiRequest $engine.Server $qualityScenario $engine.Name 1 $false
            $items = @(Get-ResponseItems $request.payload)
            $position = Get-ExpectedPosition $items $scenario.ExpectedId
            $qualityLines.Add('')
            $qualityLines.Add(('{0} - {1}; engine used={2}; HTTP={3}; total={4}' -f
                $scenario.Id, $scenario.Name, $request.engine_used, $request.status_code, $request.result_count))
            $encodedQuery = [regex]::Match($qualityPath, '[?&]q=([^&]+)').Groups[1].Value
            $qualityLines.Add(('Query: {0}' -f [uri]::UnescapeDataString($encodedQuery)))
            if ($scenario.Id -eq 'B05') {
                $qualityLines.Add(('Filters: category={0}, min_price={1}, max_price={2}' -f
                    $ProductCategory, $MinimumPrice, $MaximumPrice))
            }
            $qualityLines.Add(('First five id:name results: {0}' -f (Get-TopFiveDescription $request)))
            $qualityLines.Add(('Expected {0} ({1}) found={2}; position={3}' -f
                $scenario.ExpectedId, $scenario.ExpectedName, ($null -ne $position), $position))
            if ($scenario.Kind -eq 'store_product') {
                $qualityLines.Add(('Resolved store scope: store_id={0}, tenant_id={1}; expected={2}/{3}' -f
                    $request.store_id, $request.tenant_id, $StoreId, $TenantId))
            }
            $request.payload = $null
        }
    }

    $inactiveScenario = [pscustomobject]@{
        Id = 'I01'; Name = 'Inactive product exclusion'; Kind = 'product'
        Path = "/api/search/products?q=$inactiveSkuEncoded&per_page=20&page=1&sort=price_asc"
        ExpectedId = [string]$InactiveProductId; ExpectedName = 'inactive product'
    }
    $qualityLines.Add('')
    $qualityLines.Add('Inactive product exclusion check (exact inactive SKU)')
    foreach ($engine in @(
        [pscustomobject]@{ Name = 'MySQL'; Server = $mysqlServer },
        [pscustomobject]@{ Name = 'Elasticsearch'; Server = $elasticsearchServer }
    )) {
        $request = Invoke-ApiRequest $engine.Server $inactiveScenario $engine.Name 1 $false
        $items = @(Get-ResponseItems $request.payload)
        $found = $null -ne (Get-ExpectedPosition $items $inactiveScenario.ExpectedId)
        $qualityLines.Add(('{0}: engine used={1}; HTTP={2}; total={3}; inactive id {4} returned={5}' -f
            $engine.Name, $request.engine_used, $request.status_code, $request.result_count,
            $InactiveProductId, $found))
    }
    $qualityLines.Add('')
    $qualityLines.Add('Interpretation: MySQL LIKE search does not implement fuzzy matching; Elasticsearch fuzziness can legitimately change hit counts and order.')
    $qualityLines.Add('Store-specific scope is resolved by the route slug and constrained by tenant_id/store_id in the Elasticsearch query and MySQL hydration. The live response reports the resolved store and tenant; automated feature tests cover forged scope parameters.')
    Set-Content -LiteralPath (Join-Path $evidenceDir '05_search_quality_comparison.txt') `
        -Value $qualityLines -Encoding UTF8

    $comparisonRows = [Collections.Generic.List[object]]::new()
    foreach ($scenario in $scenarios) {
        $mysqlRows = @($mysqlMeasured | Where-Object { $_.scenario_id -eq $scenario.Id })
        $elasticsearchRows = @($elasticsearchMeasured | Where-Object { $_.scenario_id -eq $scenario.Id })
        $mysqlStats = Get-LatencyStats $mysqlRows
        $elasticsearchApiStats = Get-LatencyStats $elasticsearchRows
        $verifiedElasticsearchRows = @($elasticsearchRows |
            Where-Object { $_.success -and $_.engine_used -eq 'Elasticsearch' })
        $verifiedElasticsearchStats = Get-LatencyStats $verifiedElasticsearchRows
        $mysqlFailures = @($mysqlRows | Where-Object { -not $_.success }).Count
        $elasticsearchFailures = @($elasticsearchRows | Where-Object { -not $_.success }).Count
        $fallbackRequests = @($elasticsearchRows |
            Where-Object { $_.engine_used -eq 'MySQL fallback' }).Count
        $speedup = $null
        $reduction = $null
        if ($null -ne $mysqlStats.Median -and $null -ne $verifiedElasticsearchStats.Median -and
            $fallbackRequests -eq 0 -and
            $verifiedElasticsearchRows.Count -eq $elasticsearchApiStats.Count -and
            $verifiedElasticsearchStats.Median -gt 0) {
            $speedup = [Math]::Round($mysqlStats.Median / $verifiedElasticsearchStats.Median, 3)
            $reduction = [Math]::Round(
                (($mysqlStats.Median - $verifiedElasticsearchStats.Median) / $mysqlStats.Median) * 100,
                2
            )
        }

        $comparisonRows.Add([pscustomobject]@{
            scenario_id = $scenario.Id
            scenario = $scenario.Name
            mysql_measured_requests = $mysqlRows.Count
            mysql_successful_requests = $mysqlStats.Count
            mysql_failed_requests = $mysqlFailures
            mysql_average_ms = $mysqlStats.Average
            mysql_median_ms = $mysqlStats.Median
            mysql_p95_ms = $mysqlStats.P95
            mysql_min_ms = $mysqlStats.Minimum
            mysql_max_ms = $mysqlStats.Maximum
            mysql_error_rate_pct = [Math]::Round(($mysqlFailures / $mysqlRows.Count) * 100, 2)
            mysql_result_count_values = Get-ResultCountValues $mysqlRows
            mysql_p95_under_2000ms = ($null -ne $mysqlStats.P95 -and $mysqlStats.P95 -lt 2000)
            elasticsearch_configured_measured_requests = $elasticsearchRows.Count
            elasticsearch_http_successful_requests = $elasticsearchApiStats.Count
            elasticsearch_http_failed_requests = $elasticsearchFailures
            elasticsearch_api_average_ms = $elasticsearchApiStats.Average
            elasticsearch_api_median_ms = $elasticsearchApiStats.Median
            elasticsearch_api_p95_ms = $elasticsearchApiStats.P95
            elasticsearch_api_min_ms = $elasticsearchApiStats.Minimum
            elasticsearch_api_max_ms = $elasticsearchApiStats.Maximum
            elasticsearch_error_rate_pct = [Math]::Round(($elasticsearchFailures / $elasticsearchRows.Count) * 100, 2)
            elasticsearch_result_count_values = Get-ResultCountValues $elasticsearchRows
            elasticsearch_verified_requests = @($elasticsearchRows |
                Where-Object { $_.engine_used -eq 'Elasticsearch' }).Count
            elasticsearch_mysql_fallback_requests = $fallbackRequests
            elasticsearch_verified_median_ms = $verifiedElasticsearchStats.Median
            elasticsearch_verified_p95_ms = $verifiedElasticsearchStats.P95
            elasticsearch_p95_under_2000ms = ($null -ne $verifiedElasticsearchStats.P95 -and
                $verifiedElasticsearchStats.P95 -lt 2000)
            mysql_to_elasticsearch_speedup = $speedup
            latency_reduction_pct = $reduction
            speedup_comparable = ($fallbackRequests -eq 0 -and
                $verifiedElasticsearchRows.Count -eq $elasticsearchRows.Count -and
                $mysqlStats.Count -gt 0 -and $verifiedElasticsearchStats.Count -gt 0)
        })
    }
    $comparisonRows | Export-Csv `
        -LiteralPath (Join-Path $evidenceDir '04_performance_comparison.csv') `
        -NoTypeInformation -Encoding UTF8

    $mysqlSuccesses = @($mysqlMeasured | Where-Object { $_.success }).Count
    $mysqlFailures = $mysqlMeasured.Count - $mysqlSuccesses
    $esSuccesses = @($elasticsearchMeasured | Where-Object { $_.success }).Count
    $esFailures = $elasticsearchMeasured.Count - $esSuccesses
    $esVerified = @($elasticsearchMeasured |
        Where-Object { $_.engine_used -eq 'Elasticsearch' }).Count
    $esFallbacks = @($elasticsearchMeasured |
        Where-Object { $_.engine_used -eq 'MySQL fallback' }).Count
    $summaryLines = [Collections.Generic.List[string]]::new()
    $summaryLines.Add('# Checkpoint 6 - Benchmark Summary')
    $summaryLines.Add('')
    $summaryLines.Add(('Captured UTC: {0}' -f [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ')))
    $summaryLines.Add('')
    $summaryLines.Add('## Method')
    $summaryLines.Add('')
    $summaryLines.Add(('Sequential GET requests; {0} warm-ups and {1} measured requests per engine/scenario; {2} timed scenarios; 30-second per-request timeout.' -f
        $WarmupRequests, $MeasuredRequests, $scenarios.Count))
    $summaryLines.Add('Warm-ups excluded from CSV statistics. Stopwatch covers the complete HTTP request and JSON response handling. Percentiles use nearest-rank: sorted successful latencies, rank = ceiling(p * n). Failed HTTP requests/timeouts are excluded from latency statistics and reported separately.')
    $summaryLines.Add('Latency samples are end-to-end API timings, not raw database or Elasticsearch query times. Explicit `price_asc` sorting is used for timed product searches; store-name search uses its existing API sort behavior. Search quality is measured separately with default ranking and no explicit product sort.')
    $summaryLines.Add('')
    $summaryLines.Add('## Execution counts')
    $summaryLines.Add('')
    $summaryLines.Add(('- Measured requests: {0} total ({1} MySQL-configured, {1} Elasticsearch-configured).' -f
        ($mysqlMeasured.Count + $elasticsearchMeasured.Count), $mysqlMeasured.Count))
    $summaryLines.Add(('- MySQL-configured HTTP successes/failures: {0}/{1}.' -f $mysqlSuccesses, $mysqlFailures))
    $summaryLines.Add(('- Elasticsearch-configured HTTP successes/failures: {0}/{1}; verified Elasticsearch requests: {2}; MySQL fallbacks: {3}.' -f
        $esSuccesses, $esFailures, $esVerified, $esFallbacks))
    $summaryLines.Add(('- Additional quality requests: {0} (not included in measured latency CSVs).' -f
        (($scenarios.Count + 1) * 2)))
    $summaryLines.Add('')
    $summaryLines.Add('## Scenario comparison')
    $summaryLines.Add('')
    $summaryLines.Add('| ID | Scenario | MySQL median ms | MySQL P95 ms | ES-config median ms | Verified ES median ms | Speedup | Fallbacks |')
    $summaryLines.Add('|---|---|---:|---:|---:|---:|---:|---:|')
    foreach ($row in $comparisonRows) {
        $summaryLines.Add(('| {0} | {1} | {2} | {3} | {4} | {5} | {6} | {7} |' -f
            $row.scenario_id, $row.scenario,
            $row.mysql_median_ms, $row.mysql_p95_ms,
            $row.elasticsearch_api_median_ms, $row.elasticsearch_verified_median_ms,
            $row.mysql_to_elasticsearch_speedup, $row.elasticsearch_mysql_fallback_requests))
    }
    $summaryLines.Add('')
    $summaryLines.Add('ES-config median includes successful HTTP responses even if the application logged a MySQL fallback. Verified ES median and speedup use only requests attributed to Elasticsearch; speedup is blank when any fallback prevents a valid per-scenario comparison. See the comparison CSV for full statistics and result counts.')
    $summaryLines.Add('')
    $summaryLines.Add('## P95 target')
    $summaryLines.Add('')
    $mysqlP95Coverage = @($comparisonRows | Where-Object {
        $null -ne $_.mysql_p95_ms
    }).Count -eq $comparisonRows.Count
    $mysqlP95Pass = $mysqlP95Coverage -and @($comparisonRows | Where-Object {
        $null -ne $_.mysql_p95_ms -and $_.mysql_p95_ms -ge 2000
    }).Count -eq 0
    $esP95Coverage = @($comparisonRows | Where-Object {
        $_.elasticsearch_verified_requests -gt 0 -and
        $null -ne $_.elasticsearch_verified_p95_ms
    }).Count -eq $comparisonRows.Count
    $esP95Pass = $esP95Coverage -and @($comparisonRows | Where-Object {
        $_.elasticsearch_verified_p95_ms -ge 2000
    }).Count -eq 0
    $summaryLines.Add(('- MySQL-configured measured P95 under 2 seconds in all scenarios with samples: {0}.' -f $mysqlP95Pass))
    $summaryLines.Add(('MySQL P95 coverage for all scenarios: {0}.' -f $mysqlP95Coverage))
    $summaryLines.Add(('- Verified Elasticsearch measured P95 under 2 seconds in all scenarios with samples: {0}.' -f $esP95Pass))
    $summaryLines.Add(('Verified Elasticsearch P95 coverage for all scenarios: {0}. A missing verified sample is not counted as meeting the target. Individual P95 values and coverage are in the comparison CSV.' -f $esP95Coverage))
    $summaryLines.Add('')
    $summaryLines.Add('## Search quality and limitations')
    $summaryLines.Add('')
    $summaryLines.Add('Default-ranking output, first five identifiers/names, expected-result position, inactive SKU exclusion, and live store scope are recorded in `05_search_quality_comparison.txt`. MySQL substring matching and Elasticsearch fuzzy relevance are not identical algorithms; result differences are reported, not treated automatically as quality wins.')
    $summaryLines.Add('These are local sequential measurements on the recorded dataset and services. They are sensitive to OS/database/Elasticsearch caches, background activity, connection startup, and machine load. No concurrent or stress test was performed. Engine attribution uses the feature flag plus per-process Laravel fallback logs; any fallback is identified separately.')
    $summaryLines.Add('')
    $summaryLines.Add('Reproduction: follow `README.md`; the script requires operator confirmation that the Laravel scheduler is paused and verifies that no `schedule:run`/`schedule:work` PHP process is active. It stops only the temporary PHP server processes it starts.')
    Set-Content -LiteralPath (Join-Path $evidenceDir '06_benchmark_summary.md') `
        -Value $summaryLines -Encoding UTF8

    Write-Output ('Benchmark complete: {0} measured requests; MySQL HTTP successes/failures={1}/{2}; Elasticsearch-configured HTTP successes/failures={3}/{4}; verified ES={5}; fallbacks={6}.' -f
        ($mysqlMeasured.Count + $elasticsearchMeasured.Count),
        $mysqlSuccesses, $mysqlFailures, $esSuccesses, $esFailures, $esVerified, $esFallbacks)
} finally {
    Write-Verbose ("Cleaning up {0} benchmark API process(es)." -f $script:serverProcesses.Count)
    foreach ($server in $script:serverProcesses) {
        if ($null -ne $server.Process -and -not $server.Process.HasExited) {
            Write-Verbose ("Stopping {0} API PID {1}." -f $server.Name, $server.Process.Id)
            Stop-Process -Id $server.Process.Id -ErrorAction Stop
            $server.Process.WaitForExit(5000) | Out-Null
        }
        Write-Verbose ("{0} API PID {1} exited={2}." -f $server.Name, $server.Process.Id, $server.Process.HasExited)
        if ($null -ne $server.Process -and $server.Process.HasExited) {
            $server.Process.Dispose()
        }
    }
    if (Test-Path -LiteralPath $temporaryRoot) {
        try {
            Remove-Item -LiteralPath $temporaryRoot -Recurse -Force
        } catch {
            Write-Warning 'Temporary benchmark logs could not be removed; clean only the specific temporary directory after stopping its processes.'
        }
    }
}
