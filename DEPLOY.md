# Deployment Guide

This guide provides instructions for deploying the IoTMax API to a production server.

## 1. Server Requirements

Before you begin, ensure your server meets the following requirements:

*   **Operating System:** A Linux-based distribution (e.g., Ubuntu 22.04, CentOS 9) is recommended.
*   **Web Server:** Nginx is the recommended web server.
*   **PHP:** Version 8.0 or newer.
*   **MySQL:** Version 8.0 or newer.
*   **Composer:** The latest version of Composer for dependency management.
*   **Git:** For cloning the application repository.

### PHP Extensions

Ensure the following PHP extensions are installed and enabled:

*   `pdo_mysql` (for MySQL database connection)
*   `mbstring` (for multibyte string support)
*   `ctype` (for character type checking)
*   `json` (for JSON support)
*   `openssl` (for cryptographic operations)

You can typically install these extensions using your system's package manager. For example, on Ubuntu:

```bash
sudo apt-get update
sudo apt-get install php8.0-fpm php8.0-mysql php8.0-mbstring php8.0-ctype php8.0-xml
```

## 2. Installation

Follow these steps to install the application on your production server.

### Step 2.1: Clone the Repository

Clone the application repository from your version control system (e.g., GitHub, GitLab) into your web server's document root.

```bash
# Navigate to your web server's document root
cd /var/www

# Clone the repository
git clone https://your-repository-url.com/iotmax-api.git

# Navigate into the project directory
cd iotmax-api
```

### Step 2.2: Install Dependencies with Composer

Install the required PHP dependencies using Composer.

```bash
# Install dependencies
composer install --no-dev --optimize-autoloader
```

This command installs only the production dependencies and optimizes the autoloader for performance.

### Step 2.3: Set File Permissions

Ensure the web server has the necessary permissions to write to the log files and any other directories that require write access.

```bash
# Set ownership to the web server user (e.g., www-data for Nginx on Ubuntu)
sudo chown -R www-data:www-data /var/www/iotmax-api

# Set appropriate permissions for directories and files
sudo find /var/www/iotmax-api -type d -exec chmod 755 {} \;
sudo find /var/www/iotmax-api -type f -exec chmod 644 {} \;

# If you have a specific log directory, give the web server write access
# For example, if logs are in a 'logs' directory:
# sudo chown -R www-data:www-data /var/www/iotmax-api/logs
# sudo chmod -R 755 /var/www/iotmax-api/logs
```

## 3. Configuration

The application is configured using environment variables. Create a `.env` file in the root of the project directory.

### Step 3.1: Create the `.env` File

Create a `.env` file by copying the example file (if one exists) or by creating a new file.

```bash
# Create the .env file
cp .env.example .env
```

If `.env.example` does not exist, create the `.env` file manually:

```bash
nano .env
```

### Step 3.2: Configure Environment Variables

Add the following configuration to your `.env` file, replacing the placeholder values with your actual production settings.

```ini
# ---------------------------------
# DATABASE CONFIGURATION
# ---------------------------------
DB_HOST=your_database_host
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_username
DB_PASSWORD=your_database_password

# ---------------------------------
# JWT CONFIGURATION
# ---------------------------------
# Generate a strong, random key for JWT signing.
# You can use an online generator or a command-line tool.
# Example using OpenSSL: openssl rand -base64 32
JWT_SECRET_KEY=your_super_secret_jwt_key

# ---------------------------------
# APPLICATION SETTINGS
# ---------------------------------
# Set to 'production' for production environments
APP_ENV=production

# Set to 'false' to disable detailed error messages in production
APP_DEBUG=false
```

**Important:**
*   **`JWT_SECRET_KEY`**: This must be a strong, randomly generated secret key. Do not use a weak or easily guessable key.
*   **`DB_PASSWORD`**: Use a strong, unique password for your database user.

## 4. Nginx Configuration

Configure your Nginx web server to properly serve the application.

### Step 4.1: Create an Nginx Server Block

Create a new Nginx server block configuration file for your application.

```bash
sudo nano /etc/nginx/sites-available/iotmax-api
```

### Step 4.2: Add the Server Block Configuration

Add the following configuration to the file, replacing `your_domain.com` with your actual domain name and adjusting the `root` and `fastcgi_pass` directives as needed.

```nginx
server {
    listen 80;
    server_name your_domain.com;
    root /var/www/iotmax-api;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php8.0-fpm.sock; # Adjust for your PHP version
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

### Step 4.3: Enable the Server Block

Enable the new server block by creating a symbolic link to the `sites-enabled` directory.

```bash
sudo ln -s /etc/nginx/sites-available/iotmax-api /etc/nginx/sites-enabled/
```

### Step 4.4: Test and Reload Nginx

Test your Nginx configuration for syntax errors and then reload Nginx to apply the changes.

```bash
# Test the configuration
sudo nginx -t

# Reload Nginx
sudo systemctl reload nginx
```

## 5. Final Steps

### Step 5.1: Database Migration

If you have database migrations, run them to set up the database schema.

*(Note: The project does not currently have a formal migration system. You will need to manually import the database schema if one is provided.)*

### Step 5.2: Secure Your Server

This guide provides the basic steps for deployment. For a production environment, you should also:

*   **Set up a firewall** (e.g., UFW).
*   **Configure HTTPS** with a free SSL certificate from Let's Encrypt.
*   **Regularly back up** your database and application files.
*   **Keep your server and software updated.**

---

This deployment guide should provide a solid foundation for getting your IoTMax API running in a production environment.
