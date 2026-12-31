<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SearchReconcileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'elasticsearch.product_index' => 'marketsphere-test-products',
            'elasticsearch.store_index' => 'marketsphere-test-stores',
        ]);

        Schema::create('products', function ($table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->boolean('is_active');
        });
        Schema::create('stores', function ($table): void {
            $table->unsignedBigInteger('id')->primary();
        });
    }

    public function test_dry_run_does_not_classify_inactive_products_as_obsolete(): void
    {
        DB::table('products')->insert([
            ['id' => 1, 'is_active' => true],
            ['id' => 2, 'is_active' => false],
        ]);
        DB::table('stores')->insert(['id' => 5]);

        Http::fake(function (ClientRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/marketsphere-test-products/_search') {
                return Http::response(['hits' => ['hits' => [
                    ['_id' => '1'],
                    ['_id' => '2'],
                    ['_id' => '99'],
                ]]]);
            }

            if ($path === '/marketsphere-test-stores/_search') {
                return Http::response(['hits' => ['hits' => [
                    ['_id' => '5'],
                    ['_id' => '99'],
                ]]]);
            }

            return Http::response(['error' => 'unexpected_request'], 500);
        });

        $this->artisan('marketsphere:search-reconcile', [
            '--batch-size' => 2,
            '--dry-run' => true,
        ])
            ->expectsOutput('DRY-RUN: obsolete product 99')
            ->expectsOutput('DRY-RUN: obsolete store 99')
            ->doesntExpectOutput('DRY-RUN: obsolete product 2')
            ->expectsOutputToContain('deleted 2, failed 0.')
            ->assertExitCode(0);

        Http::assertNotSent(
            fn (ClientRequest $request): bool => in_array(
                $request->method(),
                ['PUT', 'DELETE'],
                true
            )
        );
    }

    public function test_disabled_sync_prevents_reconciliation_writes(): void
    {
        config(['elasticsearch.sync_enabled' => false]);

        $this->artisan('marketsphere:search-reconcile', [
            '--batch-size' => 2,
        ])
            ->expectsOutput(
                'Elasticsearch synchronization is disabled; reconciliation writes were not attempted.'
            )
            ->assertExitCode(1);

        Http::assertNothingSent();
    }
}
