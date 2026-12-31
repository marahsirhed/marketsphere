<?php

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$documentIds = app(App\Services\ElasticsearchService::class)
    ->getProductDocumentIds();
$rows = Illuminate\Support\Facades\DB::table('products')
    ->select(['id', 'is_active'])
    ->get();

$activeIds = [];
$inactiveIds = [];

foreach ($rows as $row) {
    $id = (int) $row->id;

    if ((bool) $row->is_active) {
        $activeIds[$id] = true;
    } else {
        $inactiveIds[$id] = true;
    }
}

$documentIdSet = array_fill_keys(array_map('intval', $documentIds), true);
$priorCandidateIds = array_diff_key($documentIdSet, $activeIds);
$candidatesNotInactive = array_diff_key($priorCandidateIds, $inactiveIds);
$inactiveProductsMissingFromIndex = array_diff_key($inactiveIds, $documentIdSet);

printf("mysql_total=%d\n", count($rows));
printf("mysql_active=%d\n", count($activeIds));
printf("mysql_inactive=%d\n", count($inactiveIds));
printf("elasticsearch_product_documents=%d\n", count($documentIdSet));
printf("prior_candidate_count=%d\n", count($priorCandidateIds));
printf("candidate_ids_matching_inactive_products=%d\n", count(
    array_intersect_key($priorCandidateIds, $inactiveIds)
));
printf("candidate_ids_not_inactive=%d\n", count($candidatesNotInactive));
printf("inactive_ids_missing_from_elasticsearch=%d\n", count(
    $inactiveProductsMissingFromIndex
));
printf(
    "prior_candidates_exactly_inactive=%s\n",
    $candidatesNotInactive === []
        && $inactiveProductsMissingFromIndex === []
        ? 'yes'
        : 'no'
);

exit($candidatesNotInactive === [] && $inactiveProductsMissingFromIndex === [] ? 0 : 1);
