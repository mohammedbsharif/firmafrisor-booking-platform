#!/bin/bash

# Firmafrisør Booking Platform - Database Migration Script
# Version: 1.0.0
# Description: Handle database migrations for cPanel deployment

set -euo pipefail

# Configuration
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$HOME/firmafrisor_app"
BACKUP_DIR="$HOME/backups"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")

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

# Check if Laravel app exists
check_app_exists() {
    if [[ ! -d "$APP_DIR" ]]; then
        error "Firmafrisør app not found at $APP_DIR. Please run deployment first."
    fi

    if [[ ! -f "$APP_DIR/artisan" ]]; then
        error "Laravel artisan command not found. Invalid installation."
    fi
}

# Check database connection
check_database_connection() {
    log "Checking database connection..."

    cd "$APP_DIR"

    if php artisan db:show 2>/dev/null; then
        success "Database connection successful"
    else
        error "Database connection failed. Please check your .env configuration."
    fi
}

# Backup database before migration
backup_database() {
    log "Creating database backup..."

    cd "$APP_DIR"
    mkdir -p "$BACKUP_DIR"

    # Get database configuration
    DB_CONNECTION=$(php artisan tinker --execute="echo config('database.default');" 2>/dev/null | tail -n1 || echo "mysql")
    DB_DATABASE=$(php artisan tinker --execute="echo config('database.connections.$DB_CONNECTION.database');" 2>/dev/null | tail -n1 || echo "")
    DB_HOST=$(php artisan tinker --execute="echo config('database.connections.$DB_CONNECTION.host');" 2>/dev/null | tail -n1 || echo "localhost")
    DB_USERNAME=$(php artisan tinker --execute="echo config('database.connections.$DB_CONNECTION.username');" 2>/dev/null | tail -n1 || echo "")
    DB_PASSWORD=$(php artisan tinker --execute="echo config('database.connections.$DB_CONNECTION.password');" 2>/dev/null | tail -n1 || echo "")

    if [[ -n "$DB_DATABASE" ]] && [[ -n "$DB_USERNAME" ]]; then
        if command -v mysqldump &> /dev/null; then
            MYSQL_PWD="$DB_PASSWORD" mysqldump -h "$DB_HOST" -u "$DB_USERNAME" "$DB_DATABASE" > "$BACKUP_DIR/database_backup_$TIMESTAMP.sql" 2>/dev/null || {
                warning "MySQL backup failed. Continuing without backup."
                return
            }
            success "Database backup created: $BACKUP_DIR/database_backup_$TIMESTAMP.sql"
        else
            warning "mysqldump not available. Continuing without backup."
        fi
    else
        warning "Database configuration incomplete. Continuing without backup."
    fi
}

# Run fresh installation
fresh_install() {
    log "Running fresh database installation..."

    cd "$APP_DIR"

    # Install central database
    log "Installing central database..."
    php artisan migrate:fresh --force --path=database/migrations/central

    # Seed central database
    log "Seeding central database..."
    php artisan db:seed --class=CentralDatabaseSeeder --force || {
        warning "Central database seeding failed or no seeder found"
    }

    success "Fresh installation completed"
}

# Run incremental migrations
incremental_migration() {
    log "Running incremental migrations..."

    cd "$APP_DIR"

    # Check migration status
    log "Checking migration status..."
    php artisan migrate:status || true

    # Run central migrations
    log "Running central migrations..."
    php artisan migrate --force --path=database/migrations/central

    # Run tenant migrations
    log "Running tenant migrations..."
    php artisan tenants:migrate --force || {
        warning "Tenant migrations failed or no tenants exist yet"
    }

    success "Incremental migration completed"
}

# Setup tenant databases
setup_tenants() {
    log "Setting up tenant databases..."

    cd "$APP_DIR"

    # Check if any tenants exist
    TENANT_COUNT=$(php artisan tinker --execute="echo \App\Models\Tenant::count();" 2>/dev/null | tail -n1 || echo "0")

    if [[ "$TENANT_COUNT" -gt 0 ]]; then
        log "Found $TENANT_COUNT tenants. Running tenant migrations..."
        php artisan tenants:migrate --force
        success "Tenant databases updated"
    else
        log "No tenants found. Tenant setup will be handled when tenants are created."
    fi
}

# Verify migration integrity
verify_migrations() {
    log "Verifying migration integrity..."

    cd "$APP_DIR"

    # Check for pending migrations
    if php artisan migrate:status | grep -q "Pending"; then
        warning "Some migrations are still pending. Please review manually."
        php artisan migrate:status
    else
        success "All migrations completed successfully"
    fi

    # Check database tables exist
    TABLES=$(php artisan tinker --execute="echo count(DB::select('SHOW TABLES'));" 2>/dev/null | tail -n1 || echo "0")
    if [[ "$TABLES" -gt 0 ]]; then
        success "Database contains $TABLES tables"
    else
        error "Database appears to be empty after migration"
    fi
}

# Optimize database
optimize_database() {
    log "Optimizing database..."

    cd "$APP_DIR"

    # Clear various caches
    php artisan cache:clear || true
    php artisan config:clear || true
    php artisan route:clear || true
    php artisan view:clear || true

    # Rebuild caches
    php artisan config:cache || true
    php artisan route:cache || true
    php artisan view:cache || true

    success "Database optimization completed"
}

# Create database maintenance script
create_maintenance_script() {
    log "Creating database maintenance script..."

    cat > "$APP_DIR/db_maintenance.sh" << 'EOF'
#!/bin/bash

# Database Maintenance Script for Firmafrisør
# Run this weekly for optimal performance

APP_DIR="$HOME/firmafrisor_app"
cd "$APP_DIR"

echo "Starting database maintenance..."

# Optimize tables
php artisan db:monitor || echo "DB monitor command not available"

# Clear old logs
find storage/logs -name "*.log" -mtime +30 -delete 2>/dev/null || true

# Clear cache
php artisan cache:clear
php artisan config:clear

# Rebuild cache
php artisan config:cache
php artisan route:cache

echo "Database maintenance completed at $(date)"
EOF

    chmod +x "$APP_DIR/db_maintenance.sh"
    success "Database maintenance script created at $APP_DIR/db_maintenance.sh"
}

# Display usage
usage() {
    echo "Usage: $0 [fresh|migrate|status|backup|optimize]"
    echo ""
    echo "Commands:"
    echo "  fresh     - Fresh installation (WARNING: destroys existing data)"
    echo "  migrate   - Run incremental migrations (safe for production)"
    echo "  status    - Show migration status"
    echo "  backup    - Create database backup only"
    echo "  optimize  - Optimize database and clear caches"
    echo ""
    echo "Examples:"
    echo "  $0 migrate    # Run migrations on existing database"
    echo "  $0 fresh      # Fresh install (new deployments only)"
    echo "  $0 status     # Check what migrations are pending"
}

# Main function
main() {
    local command="${1:-migrate}"

    check_app_exists

    case "$command" in
        "fresh")
            warning "This will destroy all existing data. Continue? (y/N)"
            read -r response
            if [[ "$response" =~ ^[Yy]$ ]]; then
                check_database_connection
                backup_database
                fresh_install
                setup_tenants
                verify_migrations
                optimize_database
                create_maintenance_script
            else
                log "Fresh installation cancelled"
            fi
            ;;
        "migrate")
            check_database_connection
            backup_database
            incremental_migration
            setup_tenants
            verify_migrations
            optimize_database
            ;;
        "status")
            check_database_connection
            cd "$APP_DIR"
            php artisan migrate:status
            ;;
        "backup")
            check_database_connection
            backup_database
            ;;
        "optimize")
            check_database_connection
            optimize_database
            ;;
        *)
            usage
            exit 1
            ;;
    esac

    success "Database operation completed successfully!"
}

# Run main function
main "$@"