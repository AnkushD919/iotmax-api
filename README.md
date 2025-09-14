IoTMax API
A stateless PHP MVC API that powers authentication for the IoTMax UI. It implements unified auth flows (LOGIN, VERIFY_OTP, CHANGE_PASSWORD), password history checks, account lockouts, and full audit logging.

Features

Unified /auth endpoint with actions:

LOGIN, VERIFY_OTP, CHANGE_PASSWORD

JWT-based auth (stateless)

2FA (OTP)

Forced password change

Password history (no reuse of last 6)

Account lock after 5 failed attempts

Audit logs: adm_loginhistory, adm_dbchangehistory

CORS with explicit OPTIONS preflight handling

Requirements

PHP 8.0+ (extensions: pdo, pdo_mysql, openssl, json, mbstring)

Composer

MySQL 5.7+ / MariaDB 10.3+

Nginx or Apache (examples below use Nginx)

OpenSSL for JWT signing

Project Structure (key files)

index.php Entry point + CORS

routes/api.php Route definitions

app/controllers/AuthController.php

app/models/User.php, Otp.php, PasswordHistory.php, AuditLog.php

app/middleware/AuthMiddleware.php

config/Database.php

.env Environment vars (not committed)

Database
Required tables:

adm_account (users)

adm_password_history (id, user_id, password_hash, created_on default CURRENT_TIMESTAMP)

adm_loginhistory

adm_dbchangehistory

two_factor_authentication_details (or equivalent for OTP)

Installation

IoTMax API

A stateless PHP MVC API that powers authentication and data services for the IoTMax UI. It implements unified auth flows, password history checks, account lockouts, full audit logging, and provides access to device and customer data.

## API Features

*   **Authentication:**
    *   Unified `/auth` endpoint with actions: `LOGIN`, `VERIFY_OTP`, `CHANGE_PASSWORD`.
    *   JWT-based stateless authentication.
    *   Two-Factor Authentication (OTP).
    *   Forced password change policy.
    *   Password history to prevent reuse of last 6 passwords.
    *   Account lockout after 5 failed login attempts.
*   **Customer Management:**
    *   CRUD operations for customers.
    *   ACL-based permission management for customers.
*   **Account Management:**
    *   CRUD operations for accounts.
    *   ACL-based permission management for accounts.
*   **Device Management:**
    *   Get device modem status list with advanced filtering and pagination.
*   **Auditing:**
    *   Comprehensive audit logging for login events and database changes.
*   **Timezone Handling:**
    *   Automatic conversion of date and time fields to the customer's timezone.

## Recent Changes

*   **New Device Modem Status API:** A new endpoint `/device/modem-status` has been added to retrieve a paginated list of device modem statuses with advanced filtering and sorting capabilities.
*   **Timezone Handling:** The API now automatically converts all date and time fields to the customer's specified timezone.
*   **Refactored for Scalability:** The device modem status API has been refactored to use a more scalable pagination method.

## Deployment

For detailed deployment instructions, please see the [DEPLOY.md](DEPLOY.md) file.

## Postman Collection

A Postman collection is available to help you test and interact with the API. You can import the collection from the [postman_collection.json](postman_collection.json) file.

## Requirements

*   PHP 8.0+ (extensions: pdo, pdo_mysql, openssl, json, mbstring)
*   Composer
*   MySQL 5.7+ / MariaDB 10.3+
*   Nginx or Apache
*   OpenSSL for JWT signing

## Project Structure (key files)

*   `index.php`: Entry point + CORS
*   `routes/api.php`: Route definitions
*   `app/controllers/`: Contains the controllers for handling API requests.
*   `app/models/`: Contains the models for interacting with the database.
*   `app/middleware/`: Contains the authentication middleware.
*   `config/Database.php`: Database configuration.
*   `.env`: Environment variables (not committed).

## Database

Required tables:

*   `adm_account` (users)
*   `adm_customer` (customers)
*   `adm_password_history`
*   `adm_loginhistory`
*   `adm_dbchangehistory`
*   `acl_modules`
*   `acl_permissions`
*   `device_info`
*   `two_factor_authentication_details` (or equivalent for OTP)

## Installation

1.  Clone the repository.
2.  Run `composer install`.
3.  Create a `.env` file and configure your database and JWT secret.
4.  Import the database schema.

For detailed installation instructions, see the [DEPLOY.md](DEPLOY.md) file.

## Core Endpoints

*   `POST /v1/auth`: Authenticate a user.
*   `POST /v1/logout`: Log out a user.
*   `GET /v1/customers`: Get a list of customers.
*   `GET /v1/customers/{id}`: Get a single customer by ID.
*   `GET /v1/accounts`: Get a list of accounts.
*   `GET /v1/accounts/{id}`: Get a single account by ID.
*   `GET /v1/device/modem-status`: Get a list of device modem statuses.

For a complete list of endpoints and parameters, please refer to the [Postman collection](postman_collection.json).


composer install

Create .env in project root:
DB_HOST=localhost
DB_NAME=iotmax_db
DB_USER=root
DB_PASS=your_password
JWT_SECRET_KEY=your_long_random_secret_key

Create database and import schema for the tables above

CORS and Preflight (critical)
Place this at the top of index.php (before any output/autoload/router):

Define allowed origins:
$allowed_origins = [
"http://localhost:3000",
"http://iotmax-react.com:9066",
"http://ui.iotmax-react.com:9066"
];

Reflect origin if allowed:
if (isset($_SERVER['HTTP_ORIGIN']) && in_array($_SERVER['HTTP_ORIGIN'], $allowed_origins)) {
header("Access-Control-Allow-Origin: {$_SERVER['HTTP_ORIGIN']}");
}

Headers:
header("Access-Control-Allow-Methods: POST, GET, OPTIONS, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Max-Age: 86400");

OPTIONS preflight short‑circuit:
if (strtoupper($_SERVER['REQUEST_METHOD']) == 'OPTIONS') { http_response_code(200); exit(); }

Nginx (Windows) config

hosts entries (as Administrator in C:\Windows\System32\drivers\etc\hosts):
127.0.0.1 api-dev.iotmax.com

Nginx server block:
server {
listen 9099;
server_name api-dev.iotmax.com;
root C:/Users/ankus/code/iotmax-api;
index index.php;

access_log C:/nginx/logs/iotmax-api-access.log;
error_log C:/nginx/logs/iotmax-api-error.log debug;

set $cors_origin "";
if ($http_origin ~* ^http://(localhost:3000|iotmax-react.com:9066|ui.iotmax-react.com:9066)$) {
set $cors_origin $http_origin;
}
add_header Access-Control-Allow-Origin $cors_origin always;
add_header Access-Control-Allow-Methods "GET, POST, OPTIONS, PUT, DELETE" always;
add_header Access-Control-Allow-Headers "Content-Type, Authorization, X-Requested-With" always;
add_header Access-Control-Allow-Credentials "true" always;
add_header Access-Control-Max-Age 86400 always;

if ($request_method = OPTIONS) { return 204; }

location / { try_files $uri /index.php$is_args$args; }

location ~ .php$ {
include fastcgi_params;
fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
fastcgi_param PATH_INFO $fastcgi_path_info;
fastcgi_pass 127.0.0.1:9000; # adjust to your PHP handler
}

location ~* .(log|sql|env|ini|sh|bat)$ { deny all; }
}

Running

PHP built‑in (dev quick test): php -S 0.0.0.0:9099 index.php

Nginx/PHP‑FPM: restart services/start scripts

Verify:

http://api-dev.iotmax.com:9099/ => { "message":"Hello from the IoTMax API!" }

http://api-dev.iotmax.com:9099/db_test => DB status JSON

Core Endpoints

POST /auth
Login:
{ "action":"LOGIN", "username":"user@example.com", "password":"secret" }
OTP:
{ "action":"VERIFY_OTP", "username":"user@example.com", "otp":"123456" }
Change password:
{ "action":"CHANGE_PASSWORD", "username":"user@example.com", "current_password":"old", "new_password":"NewStrongP@ss" }
Responses:
{ "status":"success", "token":"<JWT>" } or
{ "next_action":"REQUIRE_OTP_VERIFICATION", "message":"..." } or
{ "next_action":"REQUIRE_PASSWORD_CHANGE", "message":"..." } or
{ "message":"error message" }

POST /api/logout (Authorization: Bearer <JWT>) => logs logout

GET /api/profile (Authorization: Bearer <JWT>) => session info

GET / => hello JSON

GET /db_test => DB connection diagnostic

Security Policies

Lock after 5 failed attempts

Enforce change when flagged

Disallow reuse of last 6 passwords

OTP when enabled

JWT expiry configurable (recommend 1h)

Troubleshooting

Preflight fails:

Confirm index.php OPTIONS returns 200 with Access‑Control headers; origin must match exactly

500 errors:

Check PHP/Nginx error logs

Invalid token:

JWT secret mismatch/expired token

Logging notices:

Ensure log payloads include all keys; models include null‑safe defaults

Deployment

Use HTTPS in production

Restrict CORS to production UI

Disable display_errors; enable file logging

Secure JWT secret in env/secret manager

Run DB migrations in CI/CD