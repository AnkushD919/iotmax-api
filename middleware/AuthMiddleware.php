<?php
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;

class AuthMiddleware {
    /**
     * Store the decoded token payload to make it accessible to controllers.
     */
    private static $decoded_token;

    /**
     * A helper function to send a JSON error response and stop execution.
     * @param int $statusCode The HTTP status code.
     * @param string $message The error message.
     */
    private static function sendError($statusCode, $message) {
        http_response_code($statusCode);
        echo json_encode(['message' => $message]);
        exit();
    }

    /**
     * This is the main protection method. It checks for a valid JWT.
     */
    public static function protect() {
        // 1. Get the secret key from environment variables
        $secret_key = $_ENV['JWT_SECRET_KEY'];
        if (empty($secret_key)) {
            self::sendError(500, 'JWT secret key is not configured on the server.');
        }
        
        // 2. Look for the Authorization header
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
        if (!$authHeader) {
            self::sendError(401, 'Access denied. No authentication token was provided.');
        }

        // 3. Extract the token from the "Bearer" scheme
        if (!preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            self::sendError(401, 'Access denied. The token is malformed.');
        }
        $jwt = $matches[1];
        error_log("DEBUG: JWT extracted: " . $jwt);

        // 4. Try to decode and verify the token
        try {
            $decoded = JWT::decode($jwt, new Key($secret_key, 'HS256'));
            // Store the decoded payload so controllers can access it
            self::$decoded_token = $decoded;
        
        } catch (ExpiredException $e) {
            self::sendError(401, 'Access denied. The provided token has expired.');
        } catch (SignatureInvalidException $e) {
            self::sendError(401, 'Access denied. The provided token has an invalid signature.');
        } catch (Exception $e) {
            // Catch any other general exception from the JWT library
            self::sendError(401, 'Access denied. Invalid token.');
        }
    }

    /**
     * A public static method to allow controllers to get the authenticated user's data.
     * @return object|null The decoded token payload.
     */
    public static function getDecodedToken() {
        return self::$decoded_token;
    }
}
