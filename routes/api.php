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



// Group for protected routes
$router->before('GET|POST|OPTIONS|DELETE', '/api/.*', function() {
    AuthMiddleware::protect();
});

$router->options('/auth', function() {
    // The CORS headers are already set in index.php, but we can ensure a 200 status code
    http_response_code(200);
});

// Define routes and map them to controller methods
$router->post('/auth', 'AuthController@authenticate');
$router->post('/api/logout', 'AuthController@logout');
$router->get('/api/profile', 'AuthController@getProfile');

// Route for handling the forced password change
$router->post('/force-password-change', 'AuthController@forceChangePassword');

