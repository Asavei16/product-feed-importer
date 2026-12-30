<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Database\Connection;
use App\Database\ProductRepository;
use App\Importer\CsvReader;
use App\Importer\ProductImporter;
use App\Importer\XmlReader;
use App\Logger\ImportLogger;
use App\Validator\ProductValidator;

header('Content-Type: application/json; charset=utf-8');

$respond = static function (array $data, int $status = 200): never {
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
};

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $path = rtrim((string) $path, '/') ?: '/';

    $config = require dirname(__DIR__) . '/config/database.php';
    $connection = Connection::create($config);

    $repository = new ProductRepository($connection);
    $logger = new ImportLogger($connection);

    // GET /api/health
    if ($method === 'GET' && $path === '/api/health') {
        $connection->query('SELECT 1');

        $respond([
            'success' => true,
            'message' => 'Product Feed Importer API is running.',
            'database' => 'connected',
        ]);
    }

    // GET /api/products
    if ($method === 'GET' && $path === '/api/products') {
        $page = filter_var(
            $_GET['page'] ?? '1',
            FILTER_VALIDATE_INT
        );

        $limit = filter_var(
            $_GET['limit'] ?? '20',
            FILTER_VALIDATE_INT
        );

        if ($page === false || $page < 1) {
            $respond([
                'success' => false,
                'message' => 'Page must be a positive integer.',
            ], 400);
        }

        if ($limit === false || $limit < 1 || $limit > 100) {
            $respond([
                'success' => false,
                'message' => 'Limit must be an integer between 1 and 100.',
            ], 400);
        }

        $search = $_GET['search'] ?? null;

        if ($search !== null && !is_string($search)) {
            $respond([
                'success' => false,
                'message' => 'Search must be a string.',
            ], 400);
        }

        $search = $search !== null ? trim($search) : null;

        if ($search !== null && mb_strlen($search) > 100) {
            $respond([
                'success' => false,
                'message' => 'Search cannot exceed 100 characters.',
            ], 400);
        }

        if ($search === '') {
            $search = null;
        }

        if ($page > intdiv(PHP_INT_MAX, $limit)) {
            $respond([
                'success' => false,
                'message' => 'Page number is too large.',
            ], 400);
        }

        $offset = ($page - 1) * $limit;
        $total = $repository->countFiltered($search);
        $products = $repository->findPaginated($limit, $offset, $search);

        $respond([
            'success' => true,
            'count' => $total,
            'data' => $products,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => (int) ceil($total / $limit),
            ],
        ]);
    }


    // GET /api/products/{sku}
    if (
        $method === 'GET'
        && preg_match('#^/api/products/([^/]+)$#', $path, $matches)
    ) {
        $sku = rawurldecode($matches[1]);
        $product = $repository->findBySku($sku);

        if ($product === null) {
            $respond([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        }

        $respond([
            'success' => true,
            'data' => $product,
        ]);
    }

    // GET /api/imports
    if ($method === 'GET' && $path === '/api/imports') {
        $limit = filter_var(
            $_GET['limit'] ?? 10,
            FILTER_VALIDATE_INT
        );

        $limit = $limit === false ? 10 : max(1, min($limit, 100));

        $logs = $logger->getRecent($limit);

        $respond([
            'success' => true,
            'count' => count($logs),
            'data' => $logs,
        ]);
    }

    // POST /api/import
    if ($method === 'POST' && $path === '/api/import') {
        $configuredToken = getenv('IMPORT_API_TOKEN');

        if ($configuredToken === false || $configuredToken === '') {
            $respond([
                'success' => false,
                'message' => 'Import API is not configured.',
            ], 503);
        }

        $providedToken = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (!str_starts_with($providedToken, 'Bearer ')) {
            $respond([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 401);
        }

        $providedToken = substr($providedToken, 7);

        if (!hash_equals($configuredToken, $providedToken)) {
            $respond([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 401);
        }

        $payload = json_decode(
            file_get_contents('php://input') ?: '',
            true
        );

        if (!is_array($payload)) {
            $respond([
                'success' => false,
                'message' => 'Request body must contain valid JSON.',
            ], 400);
        }

        $filename = $payload['file'] ?? null;
        $dryRun = $payload['dry_run'] ?? false;

        if (
            !is_string($filename)
            || $filename === ''
            || basename($filename) !== $filename
        ) {
            $respond([
                'success' => false,
                'message' => 'A valid feed filename is required.',
            ], 400);
        }

        if (!is_bool($dryRun)) {
            $respond([
                'success' => false,
                'message' => 'dry_run must be a boolean.',
            ], 400);
        }

        $dataDirectory = realpath(dirname(__DIR__) . '/data');

        if ($dataDirectory === false) {
            $respond([
                'success' => false,
                'message' => 'Feed directory does not exist.',
            ], 500);
        }

        $filePath = realpath(
            $dataDirectory . DIRECTORY_SEPARATOR . $filename
        );

        if (
            $filePath === false
            || dirname($filePath) !== $dataDirectory
            || !is_file($filePath)
            || !is_readable($filePath)
        ) {
            $respond([
                'success' => false,
                'message' => 'Feed file not found or inaccessible.',
            ], 404);
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        $reader = match ($extension) {
            'csv' => new CsvReader(),
            'xml' => new XmlReader(),
            default => null,
        };

        if ($reader === null) {
            $respond([
                'success' => false,
                'message' => 'Unsupported file format. Use CSV or XML.',
            ], 422);
        }

        $importer = new ProductImporter(
            $connection,
            $reader,
            new ProductValidator(),
            $repository,
            $logger
        );

        $result = $importer->import($filePath, $dryRun);

        $respond([
            'success' => true,
            'data' => $result,
        ]);
    }

    $respond([
        'success' => false,
        'message' => 'Endpoint not found.',
    ], 404);

} catch (Throwable $exception) {
    error_log($exception->__toString());

    $respond([
        'success' => false,
        'message' => 'An internal server error occurred.',
    ], 500);
}