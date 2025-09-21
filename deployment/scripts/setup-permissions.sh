#!/bin/bash

# Firmafrisør Booking Platform - Permissions Setup Script
# Version: 1.0.0
# Description: Configure file and directory permissions for cPanel hosting

set -euo pipefail

# Configuration
APP_DIR="$HOME/firmafrisor_app"
PUBLIC_DIR="$HOME/public_html/firmafrisor"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

log() {
    echo -e "${BLUE}[$(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

error() {
    echo -e "${RED}[ERROR $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
    exit 1
}

warning() {
    echo -e "${YELLOW}[WARNING $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

success() {
    echo -e "${GREEN}[SUCCESS $(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

# Check if directories exist
check_directories() {
    log "Checking directory structure..."

    if [[ ! -d "$APP_DIR" ]]; then
        error "Application directory not found: $APP_DIR"
    fi

    if [[ ! -d "$PUBLIC_DIR" ]]; then
        error "Public directory not found: $PUBLIC_DIR"
    fi

    success "Directory structure validated"
}

# Set application directory permissions
set_app_permissions() {
    log "Setting application directory permissions..."

    cd "$APP_DIR"

    # Set default permissions for all files and directories
    find . -type f -exec chmod 644 {} \;
    find . -type d -exec chmod 755 {} \;

    # Set executable permissions for artisan and scripts
    chmod 755 artisan 2>/dev/null || true
    chmod 755 *.sh 2>/dev/null || true

    # Special permissions for storage directories
    if [[ -d "storage" ]]; then
        log "Setting storage directory permissions..."
        chmod -R 755 storage
        find storage -type f -exec chmod 644 {} \;
        find storage -type d -exec chmod 755 {} \;
    fi

    # Special permissions for bootstrap/cache
    if [[ -d "bootstrap/cache" ]]; then
        log "Setting bootstrap cache permissions..."
        chmod -R 755 bootstrap/cache
        find bootstrap/cache -type f -exec chmod 644 {} \;
    fi

    # Protect sensitive files
    chmod 600 .env 2>/dev/null || true
    chmod 644 .env.example 2>/dev/null || true

    success "Application permissions configured"
}

# Set public directory permissions
set_public_permissions() {
    log "Setting public directory permissions..."

    cd "$PUBLIC_DIR"

    # Set permissions for web-accessible files
    find . -type f -exec chmod 644 {} \;
    find . -type d -exec chmod 755 {} \;

    # Ensure index.php is readable
    chmod 644 index.php 2>/dev/null || true

    # Set .htaccess permissions
    chmod 644 .htaccess 2>/dev/null || true

    success "Public directory permissions configured"
}

# Secure sensitive files and directories
secure_sensitive_files() {
    log "Securing sensitive files..."

    cd "$APP_DIR"

    # Protect configuration files
    find config -name "*.php" -exec chmod 644 {} \; 2>/dev/null || true

    # Protect database files
    find database -name "*.php" -exec chmod 644 {} \; 2>/dev/null || true

    # Protect route files
    find routes -name "*.php" -exec chmod 644 {} \; 2>/dev/null || true

    # Ensure vendor directory is properly secured
    if [[ -d "vendor" ]]; then
        find vendor -type f -exec chmod 644 {} \;
        find vendor -type d -exec chmod 755 {} \;
    fi

    # Protect composer files
    chmod 644 composer.json composer.lock 2>/dev/null || true

    success "Sensitive files secured"
}

# Create .htaccess files for directory protection
create_protection_htaccess() {
    log "Creating directory protection files..."

    # Protect storage directory from web access
    if [[ -d "$APP_DIR/storage" ]]; then
        cat > "$APP_DIR/storage/.htaccess" << 'EOF'
# Deny all web access to storage directory
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
EOF
        chmod 644 "$APP_DIR/storage/.htaccess"
    fi

    # Protect bootstrap/cache directory
    if [[ -d "$APP_DIR/bootstrap/cache" ]]; then
        cat > "$APP_DIR/bootstrap/cache/.htaccess" << 'EOF'
# Deny all web access to cache directory
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
EOF
        chmod 644 "$APP_DIR/bootstrap/cache/.htaccess"
    fi

    # Protect vendor directory
    if [[ -d "$APP_DIR/vendor" ]]; then
        cat > "$APP_DIR/vendor/.htaccess" << 'EOF'
# Deny all web access to vendor directory
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
EOF
        chmod 644 "$APP_DIR/vendor/.htaccess"
    fi

    # Protect config directory
    if [[ -d "$APP_DIR/config" ]]; then
        cat > "$APP_DIR/config/.htaccess" << 'EOF'
# Deny all web access to config directory
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
EOF
        chmod 644 "$APP_DIR/config/.htaccess"
    fi

    success "Directory protection files created"
}

# Set ownership (if needed and possible)
set_ownership() {
    log "Checking file ownership..."

    # Get current user
    CURRENT_USER=$(whoami)

    # Check if we need to change ownership
    APP_OWNER=$(stat -c %U "$APP_DIR" 2>/dev/null || stat -f %Su "$APP_DIR" 2>/dev/null || echo "$CURRENT_USER")
    PUBLIC_OWNER=$(stat -c %U "$PUBLIC_DIR" 2>/dev/null || stat -f %Su "$PUBLIC_DIR" 2>/dev/null || echo "$CURRENT_USER")

    if [[ "$APP_OWNER" != "$CURRENT_USER" ]] || [[ "$PUBLIC_OWNER" != "$CURRENT_USER" ]]; then
        warning "File ownership may need adjustment. Current user: $CURRENT_USER, App owner: $APP_OWNER, Public owner: $PUBLIC_OWNER"
        log "You may need to contact your hosting provider to adjust file ownership"
    else
        success "File ownership is correct"
    fi
}

# Create permission check script
create_permission_checker() {
    log "Creating permission checker script..."

    cat > "$APP_DIR/check_permissions.sh" << 'EOF'
#!/bin/bash

# Permission Checker for Firmafrisør
# Run this to verify all permissions are correct

APP_DIR="$HOME/firmafrisor_app"
PUBLIC_DIR="$HOME/public_html/firmafrisor"

echo "Checking Firmafrisør permissions..."
echo "=================================="

# Check critical directories
echo ""
echo "Critical Directories:"
echo "-------------------"

if [[ -d "$APP_DIR/storage" ]]; then
    STORAGE_PERM=$(stat -c %a "$APP_DIR/storage" 2>/dev/null || stat -f %A "$APP_DIR/storage" 2>/dev/null)
    echo "Storage directory: $STORAGE_PERM (should be 755)"
fi

if [[ -d "$APP_DIR/bootstrap/cache" ]]; then
    CACHE_PERM=$(stat -c %a "$APP_DIR/bootstrap/cache" 2>/dev/null || stat -f %A "$APP_DIR/bootstrap/cache" 2>/dev/null)
    echo "Bootstrap cache: $CACHE_PERM (should be 755)"
fi

if [[ -f "$APP_DIR/.env" ]]; then
    ENV_PERM=$(stat -c %a "$APP_DIR/.env" 2>/dev/null || stat -f %A "$APP_DIR/.env" 2>/dev/null)
    echo ".env file: $ENV_PERM (should be 600)"
fi

# Check public directory
echo ""
echo "Public Directory:"
echo "----------------"
if [[ -f "$PUBLIC_DIR/index.php" ]]; then
    INDEX_PERM=$(stat -c %a "$PUBLIC_DIR/index.php" 2>/dev/null || stat -f %A "$PUBLIC_DIR/index.php" 2>/dev/null)
    echo "index.php: $INDEX_PERM (should be 644)"
fi

if [[ -f "$PUBLIC_DIR/.htaccess" ]]; then
    HTACCESS_PERM=$(stat -c %a "$PUBLIC_DIR/.htaccess" 2>/dev/null || stat -f %A "$PUBLIC_DIR/.htaccess" 2>/dev/null)
    echo ".htaccess: $HTACCESS_PERM (should be 644)"
fi

# Check for potential security issues
echo ""
echo "Security Check:"
echo "--------------"

# Check if sensitive directories are web-accessible
ISSUES=0

if [[ -d "$PUBLIC_DIR/storage" ]]; then
    echo "WARNING: Storage directory found in public area"
    ((ISSUES++))
fi

if [[ -d "$PUBLIC_DIR/config" ]]; then
    echo "WARNING: Config directory found in public area"
    ((ISSUES++))
fi

if [[ -f "$PUBLIC_DIR/.env" ]]; then
    echo "WARNING: .env file found in public area"
    ((ISSUES++))
fi

if [[ $ISSUES -eq 0 ]]; then
    echo "No security issues detected"
else
    echo "Found $ISSUES potential security issues"
fi

echo ""
echo "Permission check completed at $(date)"
EOF

    chmod +x "$APP_DIR/check_permissions.sh"
    success "Permission checker created: $APP_DIR/check_permissions.sh"
}

# Fix common permission issues
fix_common_issues() {
    log "Fixing common permission issues..."

    cd "$APP_DIR"

    # Ensure log directory exists and is writable
    mkdir -p storage/logs
    chmod 755 storage/logs

    # Ensure session directory exists and is writable
    mkdir -p storage/framework/sessions
    chmod 755 storage/framework/sessions

    # Ensure cache directory exists and is writable
    mkdir -p storage/framework/cache
    chmod 755 storage/framework/cache

    # Ensure views cache directory exists
    mkdir -p storage/framework/views
    chmod 755 storage/framework/views

    # Ensure app directory exists in storage
    mkdir -p storage/app
    chmod 755 storage/app

    # Create public storage symlink if it doesn't exist
    if [[ ! -L "$PUBLIC_DIR/storage" ]] && [[ -d "$APP_DIR/storage/app/public" ]]; then
        ln -sf "$APP_DIR/storage/app/public" "$PUBLIC_DIR/storage" 2>/dev/null || {
            warning "Could not create storage symlink. You may need to create it manually."
        }
    fi

    success "Common permission issues fixed"
}

# Generate permission report
generate_permission_report() {
    log "Generating permission report..."

    local report_file="$APP_DIR/permission_report.txt"

    cat > "$report_file" << EOF
Firmafrisør Permission Report
============================
Generated: $(date)

Application Directory: $APP_DIR
Public Directory: $PUBLIC_DIR

Directory Structure:
EOF

    # Add directory listing with permissions
    {
        echo ""
        echo "Application Files:"
        echo "-----------------"
        find "$APP_DIR" -maxdepth 3 -type d -exec ls -ld {} \; 2>/dev/null | head -20

        echo ""
        echo "Public Files:"
        echo "------------"
        find "$PUBLIC_DIR" -maxdepth 2 -exec ls -ld {} \; 2>/dev/null

        echo ""
        echo "Critical Files Permissions:"
        echo "--------------------------"
        ls -la "$APP_DIR"/.env 2>/dev/null || echo ".env file not found"
        ls -la "$APP_DIR"/artisan 2>/dev/null || echo "artisan file not found"
        ls -la "$PUBLIC_DIR"/index.php 2>/dev/null || echo "index.php not found"
        ls -la "$PUBLIC_DIR"/.htaccess 2>/dev/null || echo ".htaccess not found"

    } >> "$report_file"

    success "Permission report generated: $report_file"
}

# Display usage
usage() {
    echo "Usage: $0 [setup|check|fix|report]"
    echo ""
    echo "Commands:"
    echo "  setup   - Configure all permissions (default)"
    echo "  check   - Check current permissions"
    echo "  fix     - Fix common permission issues"
    echo "  report  - Generate detailed permission report"
    echo ""
    echo "Examples:"
    echo "  $0 setup   # Set up all permissions"
    echo "  $0 check   # Check current permissions"
    echo "  $0 fix     # Fix common issues"
}

# Main function
main() {
    local command="${1:-setup}"

    case "$command" in
        "setup")
            check_directories
            set_app_permissions
            set_public_permissions
            secure_sensitive_files
            create_protection_htaccess
            set_ownership
            fix_common_issues
            create_permission_checker
            generate_permission_report
            ;;
        "check")
            check_directories
            if [[ -f "$APP_DIR/check_permissions.sh" ]]; then
                bash "$APP_DIR/check_permissions.sh"
            else
                warning "Permission checker not found. Run 'setup' first."
            fi
            ;;
        "fix")
            check_directories
            fix_common_issues
            set_app_permissions
            set_public_permissions
            ;;
        "report")
            check_directories
            generate_permission_report
            ;;
        *)
            usage
            exit 1
            ;;
    esac

    success "Permission operation completed successfully!"
}

# Run main function
main "$@"