param(
    [string] $BaseUrl = 'http://127.0.0.1:8000',
    [string] $StoreSlug = 'abbott-munoz-kids-190',
    [int] $ProductId = 59433,
    [string] $ProductSku = 'SKU-190-00001',
    [string] $ProductTitle = 'Signature Silk Planter',
    [string] $InactiveProductTitle = 'Limited Recycled Puzzle'
)

$ErrorActionPreference = 'Stop'
$BaseUrl = $BaseUrl.TrimEnd('/')
$encodedSlug = [uri]::EscapeDataString($StoreSlug)
$storePath = "/api/stores/$encodedSlug"
$store = Invoke-RestMethod -Uri "$BaseUrl$storePath"

$cases = @(
    @{ name = 'title'; query = 'q=Signature%20Silk%20Planter' },
    @{ name = 'fuzzy_title'; query = 'q=Signatre%20Silk%20Planter' },
    @{ name = 'exact_sku'; query = 'q=SKU-190-00001' },
    @{ name = 'partial_sku'; query = 'q=190-00001' },
    @{ name = 'category_id_alias'; query = 'q=Planter&category_id=Garden' },
    @{ name = 'price_range'; query = 'q=Planter&min_price=20&max_price=21' },
    @{ name = 'price_sort'; query = 'q=Cushion&sort=price_asc' },
    @{ name = 'pagination_page_1'; query = 'q=Planter&page=1&per_page=1' },
    @{ name = 'pagination_page_2'; query = 'q=Planter&page=2&per_page=1' },
    @{ name = 'empty_query'; query = 'q=' },
    @{ name = 'no_results'; query = 'q=QXZ-UNLIKELY-TERMLEX' },
    @{ name = 'inactive_product'; query = 'q=Limited%20Recycled%20Puzzle' },
    @{ name = 'client_scope_override'; query = 'q=Signature%20Silk%20Planter&tenant_id=999999999&store_id=999999999' }
)

$responses = @{}
$capturedRequests = @()

foreach ($case in $cases) {
    $path = "$storePath/products?$($case.query)"
    $response = Invoke-RestMethod -Uri "$BaseUrl$path"
    $responses[$case.name] = $response
    $capturedRequests += [ordered]@{
        method = 'GET'
        path = $path
        response = $response
    }

    $responseFields = @($response.PSObject.Properties.Name)
    foreach ($field in @('store', 'data', 'page', 'per_page', 'total')) {
        if ($responseFields -notcontains $field) {
            throw "The $($case.name) response is missing API field '$field'."
        }
    }
}

$titleResponse = $responses.title
if ($titleResponse.data.Count -ne 1 -or $titleResponse.data[0].id -ne $ProductId -or $titleResponse.data[0].sku -ne $ProductSku -or $titleResponse.data[0].title -ne $ProductTitle) {
    throw 'The known-title search did not return the expected actual product.'
}

foreach ($caseName in @('fuzzy_title', 'exact_sku', 'partial_sku')) {
    if ($responses[$caseName].data.Count -lt 1 -or $responses[$caseName].data[0].id -ne $ProductId) {
        throw "The $caseName case did not return the expected actual product."
    }
}

$categoryMismatches = @($responses.category_id_alias.data | Where-Object { $_.category -ne 'Garden' })
if ($responses.category_id_alias.data.Count -lt 1 -or $categoryMismatches.Count -ne 0) {
    throw 'Category filtering did not return only Garden products.'
}

$invalidPriceRanges = @($responses.price_range.data | Where-Object {
    [decimal]$_.price -lt 20 -or [decimal]$_.price -gt 21
})
if ($invalidPriceRanges.Count -ne 0) {
    throw 'The price-range response contains a product outside the requested range.'
}

$sortedPrices = @($responses.price_sort.data | ForEach-Object { [decimal]$_.price })
$actualPriceOrder = ($sortedPrices -join ',')
$expectedPriceOrder = (@($sortedPrices | Sort-Object) -join ',')
if ($expectedPriceOrder -ne $actualPriceOrder) {
    throw 'Explicit ascending-price sorting was not preserved.'
}

$firstPage = $responses.pagination_page_1
$secondPage = $responses.pagination_page_2
if ($firstPage.total -lt 2 -or $firstPage.total -ne $secondPage.total -or $firstPage.data.Count -ne 1 -or $secondPage.data.Count -ne 1 -or $firstPage.data[0].id -eq $secondPage.data[0].id) {
    throw 'Pagination or exact total counts did not match across pages.'
}

if ($responses.no_results.total -ne 0 -or $responses.no_results.data.Count -ne 0) {
    throw 'The no-result search did not return an empty page and zero total.'
}

$inactiveResponse = $responses.inactive_product
if ($inactiveResponse.data.Count -ne 0 -or $inactiveResponse.total -ne 0) {
    throw 'The inactive product search returned an inactive product.'
}

$scopeResponse = $responses.client_scope_override
if ($scopeResponse.store.id -ne $store.id -or $scopeResponse.store.tenant_id -ne $store.tenant_id -or $scopeResponse.data.Count -ne 1 -or $scopeResponse.data[0].id -ne $ProductId) {
    throw 'Client-supplied tenant/store parameters changed the trusted store scope.'
}

$payload = [ordered]@{
    captured_at_utc = [datetime]::UtcNow.ToString('o')
    base_url = $BaseUrl
    store_lookup = [ordered]@{
        method = 'GET'
        path = $storePath
        response = $store
    }
    requests = $capturedRequests
}

$payload | ConvertTo-Json -Depth 12 |
    Set-Content -Path (Join-Path $PSScriptRoot '03_live_api_requests_responses.json') -Encoding UTF8

$summary = @(
    "Captured at UTC: $($payload.captured_at_utc)"
    "Store: $($store.slug) (store_id=$($store.id), tenant_id=$($store.tenant_id))"
    "Active product count from empty-query MySQL path: $($responses.empty_query.total)"
    "Title, fuzzy, exact SKU and partial SKU returned product ID $ProductId."
    "Category matches: $($responses.category_id_alias.total); price-range matches: $($responses.price_range.total)."
    "Cushion price-sort result count: $($responses.price_sort.total); prices verified ascending."
    "Planter page totals: $($firstPage.total) / $($secondPage.total); page IDs: $($firstPage.data[0].id), $($secondPage.data[0].id)."
    "No-result total: $($responses.no_results.total); inactive-title total: $($responses.inactive_product.total)."
    "Client scope override retained store_id=$($store.id) and tenant_id=$($store.tenant_id)."
    "All 13 live API cases passed."
)
$summary | Set-Content -Path (Join-Path $PSScriptRoot '04_live_api_assertions.txt') -Encoding UTF8
$summary
