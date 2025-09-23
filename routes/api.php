<?php
// Autoload all classes
spl_autoload_register(function ($class_name) {
    $paths = [
        __DIR__ . '/../app/controllers/',
        __DIR__ . '/../app/models/',
        __DIR__ . '/../config/',
        __DIR__ . '/../middleware/',
        __DIR__ . '/../helpers/'
    ];
    foreach ($paths as $path) {
        $file = $path . $class_name . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

// Create a single, shared database connection instance
try {
    $database = Database::fromEnv();
} catch (PDOException $e) {
    // If database connection fails, stop everything and return a clear error.
    header('Content-Type: application/json');
    http_response_code(503); // Service Unavailable
    echo json_encode([
        'status' => 'error',
        'message' => 'Database connection failed. Please check configuration.',
        'error' => $e->getMessage()
    ]);
    exit;
}


$router->get('/', function() {
    echo json_encode(["message" => "Hello from the IoTMax API!"]);
});

$router->get('/db_test', function() use ($database) {
    try {
        $conn = $database->getPdo();
        $server_info = $conn->getAttribute(PDO::ATTR_SERVER_VERSION);
        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'message' => 'Database connection successful.',
            'db_server_version' => $server_info
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database query failed: ' . $e->getMessage()]);
    }
});



// API Version 1 Group
$router->mount('/v1', function () use ($router, $database) {

    // Public routes (no authentication required for these within v1)
    $router->post('/auth', function() use ($database) {
        (new AuthController($database))->authenticate();
    });
   
    $router->options('/auth', function() {
        http_response_code(200);
    });

    // Protected routes
    $router->before('GET|POST|PUT|DELETE', '/v1/logout|/v1/account.*|/v1/force-password-change|/v1/customers.*|/v1/acl.*|/v1/accounts.*|/v1/audit-logs.*|/v1/device.*', function() {
        AuthMiddleware::protect();
    });

    // Generic OPTIONS handler for all protected routes
    $router->options('/(.*)', function() {
        http_response_code(200);
    });

    $router->post('/logout', function() use ($database) {
        (new AuthController($database))->logout();
    });
    $router->get('/account/details', function() use ($database) {
        (new AuthController($database))->getAccountDetails();
    });
    $router->post('/force-password-change', function() use ($database) {
        (new AuthController($database))->forceChangePassword();
    });

    // Customer routes
    $router->get('/customers', function() use ($database) {
        (new CustomerController($database))->getAll();
    });
    $router->get('/customers/{id}', function($id) use ($database) {
        (new CustomerController($database))->getById($id);
    });
    $router->post('/customers', function() use ($database) {
        (new CustomerController($database))->create();
    });
    $router->put('/customers/{id}', function($id) use ($database) {
        (new CustomerController($database))->update($id);
    });
    $router->delete('/customers/{id}', function($id) use ($database) {
        (new CustomerController($database))->delete($id);
    });
    $router->post('/customers/{id}/permissions', function($id) use ($database) {
        (new CustomerController($database))->updatePermissions($id);
    });

    // Account routes
    $router->get('/accounts', function() use ($database) {
        (new AccountController($database))->getAll();
    });
    $router->get('/accounts/{id}', function($id) use ($database) {
        (new AccountController($database))->getById($id);
    });
    $router->post('/accounts', function() use ($database) {
        (new AccountController($database))->create();
    });
    $router->put('/accounts/{id}', function($id) use ($database) {
        (new AccountController($database))->update($id);
    });
    $router->delete('/accounts/{id}', function($id) use ($database) {
        (new AccountController($database))->delete($id);
    });
    $router->post('/accounts/{id}/permissions', function($id) use ($database) {
        (new AccountController($database))->updatePermissions($id);
    });

    // Audit Log routes
    $router->get('/audit-logs', function() use ($database) {
        (new AuditLogController($database))->getAll();
    });

    // Device routes
    $router->get('/device/modem-status', function() use ($database) {
        (new DeviceController($database))->getModemStatus();
    });

    $router->get('/device/events', function() use ($database) {
        (new DeviceController($database))->getDeviceEvents();
    });

    $router->get('/devices/{id}', function($id) use ($database) {
        (new DeviceController($database))->getDeviceById($id);
    });

});



// Custom 404 Handler
$router->set404(function() {
    header('HTTP/1.1 404 Not Found');
    header('Content-Type: application/json');
    echo json_encode(['message' => 'The requested resource was not found.']);
});

// Global error handler
set_exception_handler(function($exception) {
    header('Content-Type: application/json');
    http_response_code(500); // Internal Server Error
    error_log($exception->getMessage() . ' in ' . $exception->getFile() . ' on line ' . $exception->getLine());
    echo json_encode([
        'error' => [
            'message' => 'An internal server error occurred.',
            'detail' => $exception->getMessage(), // Uncomment for development debugging
        ]
    ]);
});