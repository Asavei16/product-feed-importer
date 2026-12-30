<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Integration\DatabaseTestCase;

final class DashboardHttpTest extends DatabaseTestCase
{
    private mixed $serverProcess = null;
    private int $serverPort;
    private string $dashboardPassword = 'test-dashboard-password';
    private string $csrfToken = '';
    private string $sessionCookie = '';
    private string $uploadedFilename = '';
    private string $serverLog = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->serverPort = $this->findAvailablePort();
        $environment = getenv();
        $environment = is_array($environment) ? $environment : [];
        $environment = array_merge($environment, [
            'DB_DATABASE' => 'product_feed_importer_test',
            'IMPORT_API_TOKEN' => bin2hex(random_bytes(32)),
            'DASHBOARD_PASSWORD' => $this->dashboardPassword,
        ]);

        $logPath = tempnam(sys_get_temp_dir(), 'dashboard_api_');
        if ($logPath === false) {
            self::fail('Could not create temporary server log.');
        }
        $this->serverLog = $logPath;
        $logHandle = fopen($this->serverLog, 'ab');
        if ($logHandle === false) {
            self::fail('Could not open temporary server log.');
        }

        $projectRoot = dirname(__DIR__, 2);
        $this->serverProcess = proc_open(
            [
                PHP_BINARY, '-S', '127.0.0.1:' . $this->serverPort,
                '-t', 'public', 'public/index.php',
            ],
            [
                0 => ['pipe', 'r'],
                1 => $logHandle,
                2 => $logHandle,
            ],
            $pipes,
            $projectRoot,
            $environment
        );
        fclose($logHandle);

        if (!is_resource($this->serverProcess)) {
            self::fail('Could not start dashboard test server.');
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        $this->waitForServer();
    }

    protected function tearDown(): void
    {
        $this->stopServer();

        if ($this->uploadedFilename !== '') {
            $path = dirname(__DIR__, 2) . '/storage/uploads/' . $this->uploadedFilename;
            if (is_file($path)) {
                unlink($path);
            }
        }

        if ($this->serverLog !== '' && is_file($this->serverLog)) {
            unlink($this->serverLog);
        }

        parent::tearDown();
    }

    private function findAvailablePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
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
            $socket = @fsockopen('127.0.0.1', $this->serverPort, $errorCode, $errorMessage, 0.1);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(100_000);
        }
        $log = is_file($this->serverLog) ? file_get_contents($this->serverLog) : '';
        $this->stopServer();
        self::fail("Dashboard test server did not start.\n" . $log);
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
        string $body = '',
        array $headers = []
    ): array {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body,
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
            'headers' => $http_response_header ?? [],
        ];
    }

    private function decode(array $response): array
    {
        $decoded = json_decode($response['body'], true);
        self::assertIsArray($decoded, 'Expected JSON response: ' . $response['body']);
        return $decoded;
    }

    public function testDashboardLoginUploadDryRunAndFrontendAssets(): void
    {
        $home = $this->request('/');
        self::assertSame(200, $home['status']);
        self::assertStringContainsString('Product Feed Importer', $home['body']);

        $css = $this->request('/assets/styles.css');
        self::assertSame(200, $css['status']);
        self::assertStringContainsString('.sidebar', $css['body']);

        $wrongLogin = $this->request(
            '/api/auth/login',
            'POST',
            json_encode(['password' => 'wrong-password'], JSON_THROW_ON_ERROR),
            ['Content-Type: application/json']
        );
        self::assertSame(401, $wrongLogin['status']);

        $login = $this->request(
            '/api/auth/login',
            'POST',
            json_encode(['password' => $this->dashboardPassword], JSON_THROW_ON_ERROR),
            ['Content-Type: application/json']
        );
        self::assertSame(200, $login['status']);
        $loginData = $this->decode($login);
        $this->csrfToken = $loginData['csrf_token'];

        foreach ($login['headers'] as $header) {
            if (stripos($header, 'Set-Cookie: PHPSESSID=') === 0) {
                $this->sessionCookie = explode(';', substr($header, strlen('Set-Cookie: ')))[0];
                break;
            }
        }
        self::assertNotSame('', $this->sessionCookie, 'Login must set a session cookie.');

        $csv = "sku,name,price,stock\nDASH-001,Dashboard Test Product,19.99,7\n";
        $boundary = '---------------------------' . bin2hex(random_bytes(12));
        $multipart = "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"feed\"; filename=\"dashboard-test.csv\"\r\n"
            . "Content-Type: text/csv\r\n\r\n"
            . $csv . "\r\n"
            . "--{$boundary}--\r\n";

        $upload = $this->request(
            '/api/upload',
            'POST',
            $multipart,
            [
                'Content-Type: multipart/form-data; boundary=' . $boundary,
                'Cookie: ' . $this->sessionCookie,
                'X-CSRF-Token: ' . $this->csrfToken,
            ]
        );
        self::assertSame(201, $upload['status'], $upload['body']);
        $uploadData = $this->decode($upload);
        $this->uploadedFilename = $uploadData['data']['filename'];
        self::assertSame(1, $uploadData['data']['rows']);

        $dryRun = $this->request(
            '/api/import',
            'POST',
            json_encode([
                'filename' => $this->uploadedFilename,
                'dry_run' => true,
            ], JSON_THROW_ON_ERROR),
            [
                'Content-Type: application/json',
                'Cookie: ' . $this->sessionCookie,
                'X-CSRF-Token: ' . $this->csrfToken,
            ]
        );
        self::assertSame(200, $dryRun['status'], $dryRun['body']);
        $dryRunData = $this->decode($dryRun);
        self::assertSame('dry_run', $dryRunData['data']['status']);
        self::assertSame(1, $dryRunData['data']['would_insert']);
        self::assertSame(0, $dryRunData['data']['inserted']);

        $products = $this->request('/api/products');
        self::assertSame(200, $products['status']);
        self::assertSame(0, $this->decode($products)['count']);
    }

    public function testUploadRequiresDashboardSession(): void
    {
        $response = $this->request('/api/upload', 'POST');
        self::assertSame(401, $response['status']);
    }
}
