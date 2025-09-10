<?php
// Autoload all classes
spl_autoload_register(function ($class_name) {
    $paths = [
        __DIR__ . '/../app/controllers/',
        __DIR__ . '/../app/models/',
        __DIR__ . '/../config/',
        __DIR__ . '/../middleware/'
    ];
    foreach ($paths as $path) {
        $file = $path . $class_name . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

$router->get('/', function() {
    echo json_encode(["message" => "Hello from the IoTMax API!"]);
});

$router->get('/db_test', function() {
    try {
        // Attempt to create a new Database connection
        $database = new Database();
        $conn = $database->connect();
        
        // Check if the connection object is not null
        if ($conn) {
            // You can optionally query the server version to be 100% sure
            $server_info = $conn->getAttribute(PDO::ATTR_SERVER_VERSION);
            http_response_code(200);
            echo json_encode([
                'status' => 'success', 
                'message' => 'Database connection successful.',
                'db_server_version' => $server_info
            ]);
        } else {
            // This case handles if connect() returns null without an exception
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to establish a database connection.']);
        }

    } catch (PDOException $e) {
        // Catch specific database connection errors
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database Connection Failed: ' . $e->getMessage()]);
    } catch (Exception $e) {
        // Catch any other general errors (e.g., if the .env file is missing)
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'An unexpected error occurred: ' . $e->getMessage()]);
    }
});



// API Version 1 Group
$router->mount('/v1', function () use ($router) {

    // Public routes (no authentication required for these within v1)
    $router->post('/auth', 'AuthController@authenticate');
    $router->options('/auth', function() {
        http_response_code(200);
    });

    // Protected routes
    $router->before('GET|POST|PUT|DELETE', 'logout|account.*|force-password-change|customers.*|admins.*', function() {
        AuthMiddleware::protect();
    });

    // Generic OPTIONS handler for all protected routes
    $router->options('/(.*)', function() {
        http_response_code(200);
    });

    $router->post('/logout', 'AuthController@logout');
    $router->get('/account/details', 'AuthController@getAccountDetails'); // Renamed from /profile
    $router->post('/force-password-change', 'AuthController@forceChangePassword');

    // Customer routes
    $router->get('/customers', 'CustomerController@getAll');
    $router->get('/customers/{id}', 'CustomerController@getById');
    $router->post('/customers', 'CustomerController@create');
    $router->put('/customers/{id}', 'CustomerController@update');
    $router->delete('/customers/{id}', 'CustomerController@delete');
    $router->post('/customers/acl', 'CustomerController@updatePermissions');

});

