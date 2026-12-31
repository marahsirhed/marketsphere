<?php

namespace Tests\Feature;

use App\Http\Controllers\MerchantProductController;
use App\Services\ElasticsearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class MerchantProductSynchronizationTest extends TestCase
{
    private object $account;

    protected function setUp(): void
    {
        parent::setUp();

        DB::connection()->getPdo()->sqliteCreateFunction(
            'NOW',
            static fn (): string => '2026-12-31 10:00:00'
        );

        Schema::create('products', function ($table): void {
            $table->increments('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->string('sku');
            $table->string('title');
            $table->string('category');
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('stock_qty');
            $table->boolean('is_active');
            $table->timestamp('created_at');
        });

        $this->account = (object) [
            'tenant_id' => 7,
            'store_id' => 12,
        ];
    }

    public function test_product_creation_synchronizes_after_commit(): void
    {
        $elasticsearch = \Mockery::mock(ElasticsearchService::class);
        $elasticsearch->shouldReceive('indexProduct')->once()->with(1)->andReturn(true);
        $this->app->instance(ElasticsearchService::class, $elasticsearch);

        $request = Request::create('/merchant/products', 'POST', [
            'sku' => 'SKU-NEW',
            'title' => 'New product',
            'category' => 'Books',
            'price' => '12.30',
            'stock_qty' => 4,
        ]);
        $request->attributes->set('account', $this->account);

        $response = app(MerchantProductController::class)->store($request);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(
            'New product',
            DB::table('products')->where('id', 1)->value('title')
        );
    }

    public function test_update_remains_successful_when_elasticsearch_is_unavailable(): void
    {
        $this->insertProduct();
        $elasticsearch = \Mockery::mock(ElasticsearchService::class);
        $elasticsearch->shouldReceive('indexProduct')
            ->once()
            ->with(1)
            ->andThrow(new RuntimeException('fixture outage'));
        $this->app->instance(ElasticsearchService::class, $elasticsearch);

        $request = $this->updateRequest([
            'title' => 'Updated title',
            'price' => '25.50',
        ]);
        $response = app(MerchantProductController::class)->update($request, 1);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            'Updated title',
            DB::table('products')->where('id', 1)->value('title')
        );
        $this->assertSame(
            25.5,
            (float) DB::table('products')->where('id', 1)->value('price')
        );
    }

    public function test_activation_changes_are_synchronized_without_deleting_the_product(): void
    {
        $this->insertProduct();
        $elasticsearch = \Mockery::mock(ElasticsearchService::class);
        $elasticsearch->shouldReceive('indexProduct')
            ->twice()
            ->with(1)
            ->andReturn(true);
        $this->app->instance(ElasticsearchService::class, $elasticsearch);

        $controller = app(MerchantProductController::class);
        $controller->update($this->updateRequest(['is_active' => false]), 1);
        $controller->update($this->updateRequest(['is_active' => true]), 1);

        $this->assertSame(
            1,
            (int) DB::table('products')->where('id', 1)->value('is_active')
        );
    }

    public function test_stock_adjustment_is_synchronized_after_commit(): void
    {
        $this->insertProduct();
        $elasticsearch = \Mockery::mock(ElasticsearchService::class);
        $elasticsearch->shouldReceive('indexProduct')->once()->with(1)->andReturn(true);
        $this->app->instance(ElasticsearchService::class, $elasticsearch);

        $request = Request::create(
            '/merchant/products/1/stock',
            'PATCH',
            ['adjustment' => 3]
        );
        $request->attributes->set('account', $this->account);
        $response = app(MerchantProductController::class)->stock($request, 1);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            8,
            (int) DB::table('products')->where('id', 1)->value('stock_qty')
        );
    }

    public function test_rolled_back_outer_transaction_does_not_synchronize(): void
    {
        $this->insertProduct();
        $elasticsearch = \Mockery::mock(ElasticsearchService::class);
        $elasticsearch->shouldNotReceive('indexProduct');
        $this->app->instance(ElasticsearchService::class, $elasticsearch);
        $controller = app(MerchantProductController::class);

        try {
            DB::transaction(function () use ($controller): void {
                $controller->update(
                    $this->updateRequest(['title' => 'Must roll back']),
                    1
                );
                throw new RuntimeException('expected rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('expected rollback', $exception->getMessage());
        }

        $this->assertSame(
            'Original title',
            DB::table('products')->where('id', 1)->value('title')
        );
    }

    private function insertProduct(): void
    {
        DB::table('products')->insert([
            'id' => 1,
            'tenant_id' => 7,
            'store_id' => 12,
            'sku' => 'SKU-1',
            'title' => 'Original title',
            'category' => 'Books',
            'price' => '10.00',
            'stock_qty' => 5,
            'is_active' => true,
            'created_at' => '2026-12-31 10:00:00',
        ]);
    }

    private function updateRequest(array $data): Request
    {
        $request = Request::create('/merchant/products/1', 'PATCH', $data);
        $request->attributes->set('account', $this->account);

        return $request;
    }
}
