<?php

declare(strict_types=1);

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestPath = is_string($requestPath) ? $requestPath : '/';

if ($requestPath === '/') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/dashboard.html');
    exit;
}

if (str_starts_with($requestPath, '/assets/')) {
    $assetRoot = realpath(__DIR__ . '/assets');
    $assetPath = realpath(__DIR__ . $requestPath);

    if (
        $assetRoot !== false
        && $assetPath !== false
        && str_starts_with($assetPath, $assetRoot . DIRECTORY_SEPARATOR)
        && is_file($assetPath)
    ) {
        return false;
    }
}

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

$startSession = static function (): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
        'path' => '/',
    ]);

    session_start();
};

$dashboardAuthenticated = static function () use ($startSession): bool {
    $startSession();
    return isset($_SESSION['dashboard_authenticated'])
        && $_SESSION['dashboard_authenticated'] === true;
};

$requireDashboardAuth = static function () use ($dashboardAuthenticated, $respond): void {
    if (!$dashboardAuthenticated()) {
        $respond(['success' => false, 'message' => 'Authentication required.'], 401);
    }
};

$requireCsrf = static function () use ($respond): void {
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($provided)
        || !is_string($expected)
        || $expected === ''
        || !hash_equals($expected, $provided)
    ) {
        $respond(['success' => false, 'message' => 'Invalid CSRF token.'], 403);
    }
};

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $path = rtrim((string) $path, '/') ?: '/';

    $config = require dirname(__DIR__) . '/config/database.php';
    $connection = Connection::create($config);

    $repository = new ProductRepository($connection);
    $logger = new ImportLogger($connection);

    // GET /api/auth/status
    if ($method === 'GET' && $path === '/api/auth/status') {
        if (!$dashboardAuthenticated()) {
            $respond(['success' => true, 'authenticated' => false]);
        }

        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $respond([
            'success' => true,
            'authenticated' => true,
            'csrf_token' => $_SESSION['csrf_token'],
        ]);
    }

    // POST /api/auth/login
    if ($method === 'POST' && $path === '/api/auth/login') {
        $dashboardPassword = getenv('DASHBOARD_PASSWORD');
        if ($dashboardPassword === false || $dashboardPassword === '') {
            $respond([
                'success' => false,
                'message' => 'Dashboard authentication is not configured.',
            ], 503);
        }

        $payload = json_decode(file_get_contents('php://input') ?: '', true);
        $password = is_array($payload) ? ($payload['password'] ?? null) : null;

        if (!is_string($password) || !hash_equals($dashboardPassword, $password)) {
            usleep(250000);
            $respond(['success' => false, 'message' => 'Invalid password.'], 401);
        }

        $startSession();
        session_regenerate_id(true);
        $_SESSION['dashboard_authenticated'] = true;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $respond([
            'success' => true,
            'authenticated' => true,
            'csrf_token' => $_SESSION['csrf_token'],
        ]);
    }

    // POST /api/auth/logout
    if ($method === 'POST' && $path === '/api/auth/logout') {
        $requireDashboardAuth();
        $requireCsrf();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Strict',
            ]);
        }

        session_destroy();
        $respond(['success' => true]);
    }

    // GET /api/dashboard/stats
    if ($method === 'GET' && $path === '/api/dashboard/stats') {
        $productCount = $repository->count();
        $importCount = (int) $connection->query('SELECT COUNT(*) FROM import_logs')->fetchColumn();
        $successfulImports = (int) $connection->query(
            "SELECT COUNT(*) FROM import_logs WHERE status IN ('completed', 'completed_with_errors')"
        )->fetchColumn();
        $failedImports = (int) $connection->query(
            "SELECT COUNT(*) FROM import_logs WHERE status = 'failed'"
        )->fetchColumn();
        $latestImport = $connection->query(
            'SELECT filename, total_rows, imported_rows, failed_rows, status, created_at
             FROM import_logs ORDER BY id DESC LIMIT 1'
        )->fetch();

        $respond([
            'success' => true,
            'data' => [
                'products' => $productCount,
                'imports' => $importCount,
                'successful_imports' => $successfulImports,
                'failed_imports' => $failedImports,
                'latest_import' => $latestImport === false ? null : $latestImport,
            ],
        ]);
    }

    // POST /api/upload (dashboard session + CSRF)
    if ($method === 'POST' && $path === '/api/upload') {
        $requireDashboardAuth();
        $requireCsrf();

        if (!isset($_FILES['feed']) || !is_array($_FILES['feed'])) {
            $respond(['success' => false, 'message' => 'Select a CSV or XML file.'], 400);
        }

        $upload = $_FILES['feed'];
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $message = match ((int) $upload['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File exceeds the upload size limit.',
                UPLOAD_ERR_PARTIAL => 'File upload was incomplete.',
                UPLOAD_ERR_NO_FILE => 'No file was selected.',
                default => 'File upload failed.',
            };
            $respond(['success' => false, 'message' => $message], 400);
        }

        $maxBytes = 10 * 1024 * 1024;
        if (!isset($upload['size']) || (int) $upload['size'] < 1 || (int) $upload['size'] > $maxBytes) {
            $respond(['success' => false, 'message' => 'File must be between 1 byte and 10 MB.'], 413);
        }

        $originalName = is_string($upload['name'] ?? null) ? $upload['name'] : 'feed';
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, ['csv', 'xml'], true)) {
            $respond(['success' => false, 'message' => 'Only CSV and XML files are supported.'], 422);
        }

        $temporaryPath = $upload['tmp_name'] ?? '';
        if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
            $respond(['success' => false, 'message' => 'Invalid uploaded file.'], 400);
        }

        $reader = $extension === 'csv' ? new CsvReader() : new XmlReader();

        try {
            $parsedProducts = $reader->read($temporaryPath);
        } catch (Throwable $exception) {
            $respond([
                'success' => false,
                'message' => 'Feed could not be parsed: ' . $exception->getMessage(),
            ], 422);
        }

        $uploadDirectory = dirname(__DIR__) . '/storage/uploads';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0770, true) && !is_dir($uploadDirectory)) {
            $respond(['success' => false, 'message' => 'Upload storage is unavailable.'], 500);
        }

        $storedFilename = 'feed_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $storedFilename;

        if (!move_uploaded_file($temporaryPath, $destination)) {
            $respond(['success' => false, 'message' => 'Could not store uploaded file.'], 500);
        }

        $respond([
            'success' => true,
            'data' => [
                'filename' => $storedFilename,
                'original_filename' => basename($originalName),
                'rows' => count($parsedProducts),
                'size_bytes' => (int) $upload['size'],
            ],
        ], 201);
    }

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
        $providedToken = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        $bearerAuthenticated = false;

        if (
            $configuredToken !== false
            && $configuredToken !== ''
            && str_starts_with($providedToken, 'Bearer ')
        ) {
            $bearerAuthenticated = hash_equals(
                $configuredToken,
                substr($providedToken, 7)
            );
        }

        $sessionAuthenticated = $dashboardAuthenticated();
        if (!$bearerAuthenticated && !$sessionAuthenticated) {
            $respond(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        if (!$bearerAuthenticated) {
            $requireCsrf();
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

        $filename = $payload['filename'] ?? $payload['file'] ?? null;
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

        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/', $filename)) {
            $respond(['success' => false, 'message' => 'Invalid feed filename.'], 400);
        }

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($extension, ['csv', 'xml'], true)) {
            $respond([
                'success' => false,
                'message' => 'Unsupported file format. Use CSV or XML.',
            ], 422);
        }

        $candidateDirectories = [
            dirname(__DIR__) . '/storage/uploads',
            dirname(__DIR__) . '/data',
        ];

        $filePath = false;
        foreach ($candidateDirectories as $candidateDirectory) {
            $realDirectory = realpath($candidateDirectory);
            if ($realDirectory === false) {
                continue;
            }

            $candidate = realpath($realDirectory . DIRECTORY_SEPARATOR . $filename);
            if (
                $candidate !== false
                && dirname($candidate) === $realDirectory
                && is_file($candidate)
                && is_readable($candidate)
            ) {
                $filePath = $candidate;
                break;
            }
        }

        if ($filePath === false) {
            $respond(['success' => false, 'message' => 'Feed file not found or inaccessible.'], 404);
        }

        // $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        // $reader = match ($extension) {
        //     'csv' => new CsvReader(),
        //     'xml' => new XmlReader(),
        //     default => null,
        // };

        // if ($reader === null) {
        //     $respond([
        //         'success' => false,
        //         'message' => 'Unsupported file format. Use CSV or XML.',
        //     ], 422);
        // }

        $reader = match ($extension) {
            'csv' => new CsvReader(),
            'xml' => new XmlReader(),
        };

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