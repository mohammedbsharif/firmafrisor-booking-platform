#!/bin/bash

# Firmafrisør Booking Platform - cPanel Deployment Script
# Version: 1.0.0
# Description: Main deployment script for cPanel shared hosting

set -euo pipefail

# Configuration
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$(dirname "$SCRIPT_DIR")")"
DEPLOYMENT_LOG="/tmp/deployment.log"
BACKUP_DIR="$HOME/backups"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Logging function
log() {
    echo -e "${BLUE}[$(date '+%Y-%m-%d %H:%M:%S')]${NC} $1" | tee -a "$DEPLOYMENT_LOG"
}

error() {
    echo -e "${RED}[ERROR $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1" | tee -a "$DEPLOYMENT_LOG"
    exit 1
}

warning() {
    echo -e "${YELLOW}[WARNING $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1" | tee -a "$DEPLOYMENT_LOG"
}

success() {
    echo -e "${GREEN}[SUCCESS $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1" | tee -a "$DEPLOYMENT_LOG"
}

# Check if we're in a cPanel environment
check_cpanel_environment() {
    log "Checking cPanel environment..."

    if [[ ! -d "$HOME/public_html" ]]; then
        error "public_html directory not found. This script is designed for cPanel hosting."
    fi

    # Check PHP version
    PHP_VERSION=$(php -r "echo PHP_VERSION;" 2>/dev/null || echo "unknown")
    if [[ ! "$PHP_VERSION" =~ ^8\.[2-9] ]]; then
        warning "PHP version $PHP_VERSION detected. PHP 8.2+ recommended."
    fi

    success "cPanel environment validated"
}

# Create backup before deployment
create_backup() {
    log "Creating backup..."

    mkdir -p "$BACKUP_DIR"

    # Backup current files if they exist
    if [[ -d "$HOME/public_html/firmafrisor" ]]; then
        tar -czf "$BACKUP_DIR/firmafrisor_files_$TIMESTAMP.tar.gz" -C "$HOME/public_html" firmafrisor 2>/dev/null || true
    fi

    # Backup current app if it exists
    if [[ -d "$HOME/firmafrisor_app" ]]; then
        tar -czf "$BACKUP_DIR/firmafrisor_app_$TIMESTAMP.tar.gz" -C "$HOME" firmafrisor_app 2>/dev/null || true
    fi

    success "Backup created: $BACKUP_DIR/*_$TIMESTAMP.tar.gz"
}

# Setup directory structure
setup_directories() {
    log "Setting up directory structure..."

    # Create main application directory outside web root
    mkdir -p "$HOME/firmafrisor_app"
    mkdir -p "$HOME/firmafrisor_app/storage"/{app,framework,logs}
    mkdir -p "$HOME/firmafrisor_app/storage/framework"/{cache,sessions,views}
    mkdir -p "$HOME/firmafrisor_app/bootstrap/cache"

    # Create public directory structure
    mkdir -p "$HOME/public_html/firmafrisor"

    success "Directory structure created"
}

# Copy application files
copy_files() {
    log "Copying application files..."

    # Copy app files (exclude public directory)
    rsync -av --exclude='public' --exclude='node_modules' --exclude='.git' \
        --exclude='storage/logs' --exclude='bootstrap/cache' \
        "$PROJECT_ROOT/" "$HOME/firmafrisor_app/"

    # Copy public files to web accessible directory
    rsync -av "$PROJECT_ROOT/public/" "$HOME/public_html/firmafrisor/"

    success "Application files copied"
}

# Setup environment configuration
setup_environment() {
    log "Setting up environment configuration..."

    cd "$HOME/firmafrisor_app"

    # Copy environment file if it doesn't exist
    if [[ ! -f ".env" ]]; then
        if [[ -f ".env.cpanel" ]]; then
            cp ".env.cpanel" ".env"
        elif [[ -f ".env.example" ]]; then
            cp ".env.example" ".env"
            warning "Using .env.example as template. Please configure database and other settings."
        else
            error ".env file not found and no template available"
        fi
    fi

    success "Environment configuration ready"
}

# Install dependencies
install_dependencies() {
    log "Installing dependencies..."

    cd "$HOME/firmafrisor_app"

    # Check if composer is available
    if command -v composer &> /dev/null; then
        composer install --no-dev --optimize-autoloader
    elif [[ -f "composer.phar" ]]; then
        php composer.phar install --no-dev --optimize-autoloader
    else
        warning "Composer not found. Dependencies may need to be installed manually."
        return
    fi

    success "Dependencies installed"
}

# Setup file permissions
setup_permissions() {
    log "Setting up file permissions..."

    # Application directory permissions
    find "$HOME/firmafrisor_app" -type f -exec chmod 644 {} \;
    find "$HOME/firmafrisor_app" -type d -exec chmod 755 {} \;

    # Storage and cache directories need write permissions
    chmod -R 755 "$HOME/firmafrisor_app/storage"
    chmod -R 755 "$HOME/firmafrisor_app/bootstrap/cache"

    # Public directory permissions
    find "$HOME/public_html/firmafrisor" -type f -exec chmod 644 {} \;
    find "$HOME/public_html/firmafrisor" -type d -exec chmod 755 {} \;

    success "File permissions set"
}

# Generate application key
generate_app_key() {
    log "Generating application key..."

    cd "$HOME/firmafrisor_app"

    if php artisan key:generate --ansi; then
        success "Application key generated"
    else
        warning "Failed to generate application key. Please run 'php artisan key:generate' manually."
    fi
}

# Update index.php to point to correct paths
update_index_php() {
    log "Updating index.php paths..."

    cat > "$HOME/public_html/firmafrisor/index.php" << 'EOF'
<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
|--------------------------------------------------------------------------
| Check If The Application Is Under Maintenance
|--------------------------------------------------------------------------
|
| If the application is in maintenance / demo mode via the "down" command
| we will load this file so that any pre-rendered content can be shown
| instead of starting the framework, which could cause an exception.
|
*/

if (file_exists($maintenance = __DIR__.'/../../firmafrisor_app/storage/framework/maintenance.php')) {
    require $maintenance;
}

/*
|--------------------------------------------------------------------------
| Register The Auto Loader
|--------------------------------------------------------------------------
|
| Composer provides a convenient, automatically generated class loader for
| this application. We just need to utilize it! We'll simply require it
| into the script here so we don't need to manually load our classes.
|
*/

require __DIR__.'/../../firmafrisor_app/vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| Run The Application
|--------------------------------------------------------------------------
|
| Once we have the application, we can handle the incoming request using
| the application's HTTP kernel. Then, we will send the response back
| to this client's browser, allowing them to enjoy our application.
|
*/

$app = require_once __DIR__.'/../../firmafrisor_app/bootstrap/app.php';

$kernel = $app->make(Kernel::class);

$response = $kernel->handle(
    $request = Request::capture()
)->send();

$kernel->terminate($request, $response);
EOF

    success "index.php updated with correct paths"
}

# Clear and optimize caches
optimize_application() {
    log "Optimizing application..."

    cd "$HOME/firmafrisor_app"

    # Clear caches
    php artisan cache:clear || true
    php artisan config:clear || true
    php artisan route:clear || true
    php artisan view:clear || true

    # Optimize for production
    php artisan config:cache || true
    php artisan route:cache || true
    php artisan view:cache || true

    success "Application optimized"
}

# Create .htaccess for security and redirects
create_htaccess() {
    log "Creating .htaccess file..."

    cat > "$HOME/public_html/firmafrisor/.htaccess" << 'EOF'
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Redirect Trailing Slashes If Not A Folder...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Send Requests To Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>

# Security headers
<IfModule mod_headers.c>
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-XSS-Protection "1; mode=block"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "geolocation=(), microphone=(), camera=()"
</IfModule>

# Prevent access to sensitive files
<FilesMatch "\.(env|log|htaccess|htpasswd|ini|sh|sql|conf)$">
    Order allow,deny
    Deny from all
</FilesMatch>

# Cache static assets
<IfModule mod_expires.c>
    ExpiresActive on
    ExpiresByType text/css "access plus 1 year"
    ExpiresByType application/javascript "access plus 1 year"
    ExpiresByType image/png "access plus 1 year"
    ExpiresByType image/jpg "access plus 1 year"
    ExpiresByType image/jpeg "access plus 1 year"
    ExpiresByType image/gif "access plus 1 year"
    ExpiresByType image/svg+xml "access plus 1 year"
</IfModule>

# Gzip compression
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/plain
    AddOutputFilterByType DEFLATE text/html
    AddOutputFilterByType DEFLATE text/xml
    AddOutputFilterByType DEFLATE text/css
    AddOutputFilterByType DEFLATE application/xml
    AddOutputFilterByType DEFLATE application/xhtml+xml
    AddOutputFilterByType DEFLATE application/rss+xml
    AddOutputFilterByType DEFLATE application/javascript
    AddOutputFilterByType DEFLATE application/x-javascript
</IfModule>
EOF

    success ".htaccess file created"
}

# Display post-deployment instructions
post_deployment_instructions() {
    success "Deployment completed successfully!"

    echo ""
    echo "=========================================="
    echo "POST-DEPLOYMENT CHECKLIST"
    echo "=========================================="
    echo ""
    echo "1. Configure your database settings in:"
    echo "   $HOME/firmafrisor_app/.env"
    echo ""
    echo "2. Run database migrations:"
    echo "   cd $HOME/firmafrisor_app && php artisan migrate"
    echo ""
    echo "3. Setup cron jobs using the provided configuration"
    echo ""
    echo "4. Configure your domain to point to:"
    echo "   $HOME/public_html/firmafrisor"
    echo ""
    echo "5. Setup SSL certificate in cPanel"
    echo ""
    echo "6. Test the application:"
    echo "   https://yourdomain.com/firmafrisor"
    echo ""
    echo "=========================================="
    echo "IMPORTANT FILES:"
    echo "=========================================="
    echo "Application: $HOME/firmafrisor_app"
    echo "Web files: $HOME/public_html/firmafrisor"
    echo "Logs: $HOME/firmafrisor_app/storage/logs"
    echo "Backup: $BACKUP_DIR/*_$TIMESTAMP.tar.gz"
    echo "=========================================="
}

# Main deployment function
main() {
    log "Starting Firmafrisør deployment..."

    check_cpanel_environment
    create_backup
    setup_directories
    copy_files
    setup_environment
    install_dependencies
    setup_permissions
    generate_app_key
    update_index_php
    create_htaccess
    optimize_application

    post_deployment_instructions
}

# Run main function
main "$@"