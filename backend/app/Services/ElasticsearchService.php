<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ElasticsearchService
{
    public function productIndexExists(): bool
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->get($this->productIndexPath()),
            'Checking the product index'
        );

        if ($response->status() === 404) {
            return false;
        }

        $this->assertSuccessful($response, 'Checking the product index');

        return true;
    }

    public function createProductIndex(array $definition): void
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->put(
                $this->productIndexPath(),
                $definition
            ),
            'Creating the product index'
        );
        $body = $this->assertSuccessful($response, 'Creating the product index');

        if (($body['acknowledged'] ?? false) !== true) {
            throw new RuntimeException(
                'Elasticsearch did not acknowledge product index creation.'
            );
        }
    }

    public function validateProductIndex(array $definition): void
    {
        $index = $this->productIndexName();
        $mappingResponse = $this->send(
            fn (PendingRequest $request) => $request->get(
                $this->productIndexPath().'/_mapping'
            ),
            'Reading the product index mapping'
        );
        $mappingBody = $this->assertSuccessful(
            $mappingResponse,
            'Reading the product index mapping'
        );
        $actualMapping = $mappingBody[$index]['mappings'] ?? null;
        $expectedMapping = $definition['mappings'] ?? null;

        if (!is_array($actualMapping)
            || !is_array($expectedMapping)
            || $this->normalizeMapping($actualMapping)
                !== $this->normalizeMapping($expectedMapping)) {
            throw new RuntimeException(
                'The existing product index mapping does not match product-mapping.json.'
            );
        }

        $settingsResponse = $this->send(
            fn (PendingRequest $request) => $request->get(
                $this->productIndexPath().'/_settings',
                ['flat_settings' => 'true']
            ),
            'Reading the product index settings'
        );
        $settingsBody = $this->assertSuccessful(
            $settingsResponse,
            'Reading the product index settings'
        );
        $actualSettings = $settingsBody[$index]['settings'] ?? [];
        $expectedSettings = $definition['settings'] ?? [];

        foreach (['number_of_shards', 'number_of_replicas'] as $setting) {
            if ((string) ($actualSettings["index.$setting"] ?? '')
                !== (string) ($expectedSettings[$setting] ?? '')) {
                throw new RuntimeException(
                    "The existing product index setting '$setting' does not match product-mapping.json."
                );
            }
        }
    }

    public function bulk(string $ndjson): array
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request
                ->withBody($ndjson, 'application/x-ndjson')
                ->post('_bulk'),
            'Sending the product bulk request'
        );
        $body = $this->assertSuccessful(
            $response,
            'Sending the product bulk request'
        );

        if (!isset($body['items']) || !is_array($body['items'])) {
            throw new RuntimeException(
                'Elasticsearch returned an invalid bulk response without item results.'
            );
        }

        return $body;
    }

    private function send(callable $operation, string $description): Response
    {
        try {
            return $operation($this->request());
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                "$description failed because Elasticsearch could not be reached.",
                0,
                $exception
            );
        }
    }

    private function request(): PendingRequest
    {
        $url = rtrim((string) config('elasticsearch.url'), '/');
        $timeout = (int) config('elasticsearch.timeout');

        if ($url === '' || $timeout < 1) {
            throw new RuntimeException(
                'Configure a valid Elasticsearch URL and positive request timeout.'
            );
        }

        $request = Http::baseUrl($url)
            ->timeout($timeout)
            ->acceptJson();
        $username = config('elasticsearch.username');
        $password = config('elasticsearch.password');

        if (filled($username) !== filled($password)) {
            throw new RuntimeException(
                'Configure both ELASTICSEARCH_USERNAME and ELASTICSEARCH_PASSWORD, or leave both empty.'
            );
        }

        if (filled($username) && filled($password)) {
            $request = $request->withBasicAuth($username, $password);
        }

        return $request;
    }

    private function assertSuccessful(Response $response, string $description): array
    {
        if (!$response->successful()) {
            $reason = $response->json('error.reason');
            $message = "$description failed with HTTP {$response->status()}";

            if (is_string($reason) && $reason !== '') {
                $message .= ": $reason";
            }

            throw new RuntimeException($message.'.');
        }

        $body = $response->json();

        if (!is_array($body)) {
            throw new RuntimeException(
                "$description returned an invalid JSON response."
            );
        }

        return $body;
    }

    private function productIndexName(): string
    {
        $index = (string) config('elasticsearch.product_index');

        if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/', $index)) {
            throw new RuntimeException(
                'The configured Elasticsearch product index name is invalid.'
            );
        }

        return $index;
    }

    private function productIndexPath(): string
    {
        return '/'.rawurlencode($this->productIndexName());
    }

    private function normalizeMapping(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->normalizeMapping($item);
            }
        }

        if (($value['type'] ?? null) === 'scaled_float'
            && (is_int($value['scaling_factor'] ?? null)
                || is_float($value['scaling_factor'] ?? null))) {
            // Elasticsearch returns scaled_float scaling_factor as a float.
            $value['scaling_factor'] = (float) $value['scaling_factor'];
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
