<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Database\ProductRepository;
use Tests\Integration\DatabaseTestCase;

final class ApiHttpTest extends DatabaseTestCase
{
    private mixed $serverProcess = null;
    private int $serverPort;
    private string $apiToken;
    private string $serverLog = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->apiToken = bin2hex(random_bytes(32));
        $this->serverPort = $this->findAvailablePort();

        $environment = getenv();

        if (!is_array($environment)) {
            $environment = [];
        }

        $environment = array_merge($environment, [
            'DB_DATABASE' => 'product_feed_importer_test',
            'IMPORT_API_TOKEN' => $this->apiToken,
        ]);

        $logPath = tempnam(sys_get_temp_dir(), 'product_api_');

        if ($logPath === false) {
            self::fail('Could not create temporary server log.');
        }

        $this->serverLog = $logPath;

        $logHandle = fopen($this->serverLog, 'ab');

        if ($logHandle === false) {
            self::fail('Could not open temporary server log.');
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => $logHandle,
            2 => $logHandle,
        ];

        $projectRoot = dirname(__DIR__, 2);

        $this->serverProcess = proc_open(
            [
                PHP_BINARY,
                '-S',
                '127.0.0.1:' . $this->serverPort,
                '-t',
                'public',
                'public/index.php',
            ],
            $descriptors,
            $pipes,
            $projectRoot,
            $environment
        );

        fclose($logHandle);

        if (!is_resource($this->serverProcess)) {
            self::fail('Could not start the PHP development server.');
        }

        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        $this->waitForServer();
    }

    protected function tearDown(): void
    {
        $this->stopServer();

        if ($this->serverLog !== '' && is_file($this->serverLog)) {
            unlink($this->serverLog);
        }

        parent::tearDown();
    }

    private function findAvailablePort(): int
    {
        $socket = stream_socket_server(
            'tcp://127.0.0.1:0',
            $errorCode,
            $errorMessage
        );

        if ($socket === false) {
            self::fail('Could not find an available TCP port.');
        }

        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        if ($address === false) {
            self::fail('Could not determine the available TCP port.');
        }

        return (int) substr(strrchr($address, ':'), 1);
    }

    private function waitForServer(): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $socket = @fsockopen(
                '127.0.0.1',
                $this->serverPort,
                $errorCode,
                $errorMessage,
                0.1
            );

            if ($socket !== false) {
                fclose($socket);
                return;
            }

            usleep(100_000);
        }

        $log = is_file($this->serverLog)
            ? file_get_contents($this->serverLog)
            : '';

        $this->stopServer();

        self::fail(
            "PHP development server did not start.\n" . $log
        );
    }

    private function stopServer(): void
    {
        if (is_resource($this->serverProcess)) {
            proc_terminate($this->serverProcess);
            proc_close($this->serverProcess);
            $this->serverProcess = null;
        }
    }

    private function request(
        string $path,
        string $method = 'GET',
        ?string $body = null,
        ?string $token = null
    ): array {
        $headers = [
            'Accept: application/json',
        ];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        if ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body ?? '',
                'ignore_errors' => true,
                'timeout' => 10,
            ],
        ]);

        $responseBody = @file_get_contents(
            'http://127.0.0.1:' . $this->serverPort . $path,
            false,
            $context
        );

        $status = 0;

        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $matches)) {
                $status = (int) $matches[1];
                break;
            }
        }

        return [
            'status' => $status,
            'body' => $responseBody === false ? '' : $responseBody,
        ];
    }

    private function decodeResponse(array $response): array
    {
        $data = json_decode($response['body'], true);

        self::assertIsArray(
            $data,
            'The API response must contain valid JSON. Response: '
            . $response['body']
        );

        return $data;
    }

    public function testHealthAndProductListingEndpoints(): void
    {
        $repository = new ProductRepository($this->connection);

        for ($i = 1; $i <= 3; $i++) {
            $repository->upsert([
                'sku' => sprintf('HTTP-%03d', $i),
                'name' => sprintf('HTTP Test Product %d', $i),
                'price' => '100.00',
                'stock' => '10',
            ]);
        }

        $health = $this->request('/api/health');

        self::assertSame(200, $health['status']);

        $healthData = $this->decodeResponse($health);

        self::assertTrue($healthData['success']);
        self::assertSame('connected', $healthData['database']);

        $products = $this->request('/api/products?page=1&limit=2');

        self::assertSame(200, $products['status']);

        $productsData = $this->decodeResponse($products);

        self::assertTrue($productsData['success']);
        self::assertSame(3, $productsData['count']);
        self::assertCount(2, $productsData['data']);
        self::assertSame(1, $productsData['pagination']['current_page']);
        self::assertSame(2, $productsData['pagination']['per_page']);
        self::assertSame(2, $productsData['pagination']['total_pages']);

        $filtered = $this->request('/api/products?search=HTTP-002');

        self::assertSame(200, $filtered['status']);

        $filteredData = $this->decodeResponse($filtered);

        self::assertSame(1, $filteredData['count']);
        self::assertSame('HTTP-002', $filteredData['data'][0]['sku']);
    }

    public function testProductLookupReturnsProductOr404(): void
    {
        $repository = new ProductRepository($this->connection);

        $repository->upsert([
            'sku' => 'HTTP-LOOKUP',
            'name' => 'Lookup Test Product',
            'price' => '250.00',
            'stock' => '15',
        ]);

        $found = $this->request('/api/products/HTTP-LOOKUP');

        self::assertSame(200, $found['status']);

        $foundData = $this->decodeResponse($found);

        self::assertTrue($foundData['success']);
        self::assertSame('HTTP-LOOKUP', $foundData['data']['sku']);

        $missing = $this->request('/api/products/UNKNOWN-HTTP-SKU');

        self::assertSame(404, $missing['status']);

        $missingData = $this->decodeResponse($missing);

        self::assertFalse($missingData['success']);
        self::assertSame('Product not found.', $missingData['message']);
    }

    public function testInvalidPaginationAndUnknownRoutes(): void
    {
        $invalidRequests = [
            '/api/products?page=0',
            '/api/products?page=abc',
            '/api/products?limit=101',
            '/api/products?page[]=1',
            '/api/products?limit[]=2',
        ];

        foreach ($invalidRequests as $path) {
            $response = $this->request($path);

            self::assertSame(
                400,
                $response['status'],
                'Expected HTTP 400 for ' . $path
            );

            $this->decodeResponse($response);
        }

        $unknown = $this->request('/api/unknown');

        self::assertSame(404, $unknown['status']);

        $unknownData = $this->decodeResponse($unknown);

        self::assertFalse($unknownData['success']);
    }

    public function testImportRequiresAuthenticationAndValidPayload(): void
    {
        $unauthorized = $this->request(
            '/api/import',
            'POST',
            '{"file":"products.csv","dry_run":true}'
        );

        self::assertSame(401, $unauthorized['status']);

        $wrongToken = $this->request(
            '/api/import',
            'POST',
            '{"file":"products.csv","dry_run":true}',
            'invalid-token'
        );

        self::assertSame(401, $wrongToken['status']);

        $invalidJson = $this->request(
            '/api/import',
            'POST',
            '{invalid-json',
            $this->apiToken
        );

        self::assertSame(400, $invalidJson['status']);

        $invalidFilename = $this->request(
            '/api/import',
            'POST',
            '{"file":"../composer.json","dry_run":true}',
            $this->apiToken
        );

        self::assertSame(400, $invalidFilename['status']);

        $invalidDryRun = $this->request(
            '/api/import',
            'POST',
            '{"file":"products.csv","dry_run":"yes"}',
            $this->apiToken
        );

        self::assertSame(400, $invalidDryRun['status']);

        $missingFile = $this->request(
            '/api/import',
            'POST',
            '{"file":"does-not-exist.csv","dry_run":true}',
            $this->apiToken
        );

        self::assertSame(404, $missingFile['status']);

        $unsupportedFile = $this->request(
            '/api/import',
            'POST',
            '{"file":"unsupported.txt","dry_run":true}',
            $this->apiToken
        );

        self::assertSame(422, $unsupportedFile['status']);
    }

    public function testCsvAndXmlDryRunImportsThroughHttp(): void
    {
        $csvResponse = $this->request(
            '/api/import',
            'POST',
            '{"file":"products.csv","dry_run":true}',
            $this->apiToken
        );

        self::assertSame(200, $csvResponse['status']);

        $csvData = $this->decodeResponse($csvResponse);

        self::assertTrue($csvData['success']);
        self::assertSame('dry_run', $csvData['data']['status']);
        self::assertSame(5, $csvData['data']['total']);
        self::assertSame(5, $csvData['data']['would_insert']);
        self::assertSame(0, $csvData['data']['inserted']);

        $xmlResponse = $this->request(
            '/api/import',
            'POST',
            '{"file":"products.xml","dry_run":true}',
            $this->apiToken
        );

        self::assertSame(200, $xmlResponse['status']);

        $xmlData = $this->decodeResponse($xmlResponse);

        self::assertTrue($xmlData['success']);
        self::assertSame('dry_run', $xmlData['data']['status']);
        self::assertSame(3, $xmlData['data']['total']);
        self::assertSame(3, $xmlData['data']['would_insert']);
        self::assertSame(0, $xmlData['data']['inserted']);

        $repository = new ProductRepository($this->connection);

        self::assertSame(
            0,
            $repository->count(),
            'Dry-run imports must not insert products.'
        );

        $logsResponse = $this->request('/api/imports');

        self::assertSame(200, $logsResponse['status']);

        $logsData = $this->decodeResponse($logsResponse);

        self::assertTrue($logsData['success']);
        self::assertSame(2, $logsData['count']);
    }
}