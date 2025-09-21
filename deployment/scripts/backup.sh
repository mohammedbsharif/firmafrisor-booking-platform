#!/bin/bash

# Firmafrisør Booking Platform - Backup Script
# Version: 1.0.0
# Description: Comprehensive backup solution for cPanel hosting

set -euo pipefail

# Configuration
APP_DIR="$HOME/firmafrisor_app"
PUBLIC_DIR="$HOME/public_html/firmafrisor"
BACKUP_DIR="$HOME/backups"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
DATE_ONLY=$(date +"%Y%m%d")

# Retention settings (days)
DAILY_RETENTION=7
WEEKLY_RETENTION=30
MONTHLY_RETENTION=90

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
    log "Checking backup requirements..."

    if [[ ! -d "$APP_DIR" ]]; then
        error "Application directory not found: $APP_DIR"
    fi

    if [[ ! -d "$PUBLIC_DIR" ]]; then
        error "Public directory not found: $PUBLIC_DIR"
    fi

    # Create backup directory if it doesn't exist
    mkdir -p "$BACKUP_DIR"/{daily,weekly,monthly,database,files}

    success "Backup environment ready"
}

# Get database configuration
get_database_config() {
    local config_file="$APP_DIR/.env"

    if [[ ! -f "$config_file" ]]; then
        warning "Database configuration not found. Skipping database backup."
        return 1
    fi

    # Extract database configuration
    DB_CONNECTION=$(grep "^DB_CONNECTION=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "mysql")
    DB_HOST=$(grep "^DB_HOST=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "localhost")
    DB_PORT=$(grep "^DB_PORT=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "3306")
    DB_DATABASE=$(grep "^DB_DATABASE=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "")
    DB_USERNAME=$(grep "^DB_USERNAME=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "")
    DB_PASSWORD=$(grep "^DB_PASSWORD=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "")

    if [[ -z "$DB_DATABASE" ]] || [[ -z "$DB_USERNAME" ]]; then
        warning "Incomplete database configuration. Skipping database backup."
        return 1
    fi

    return 0
}

# Backup database
backup_database() {
    log "Starting database backup..."

    if ! get_database_config; then
        return
    fi

    local backup_file="$BACKUP_DIR/database/db_backup_$TIMESTAMP.sql"

    # Create database backup using mysqldump
    if command -v mysqldump &> /dev/null; then
        log "Creating MySQL dump..."

        MYSQL_PWD="$DB_PASSWORD" mysqldump \
            -h "$DB_HOST" \
            -P "$DB_PORT" \
            -u "$DB_USERNAME" \
            --single-transaction \
            --routines \
            --triggers \
            --add-drop-table \
            --add-locks \
            --create-options \
            --disable-keys \
            --extended-insert \
            "$DB_DATABASE" > "$backup_file" 2>/dev/null || {
            warning "MySQL dump failed. Trying alternative method."
            return
        }

        # Compress the backup
        if command -v gzip &> /dev/null; then
            gzip "$backup_file"
            backup_file="$backup_file.gz"
        fi

        # Get backup size
        local backup_size=$(du -h "$backup_file" | cut -f1)
        success "Database backup created: $backup_file ($backup_size)"

    else
        warning "mysqldump not available. Skipping database backup."
    fi
}

# Backup tenant databases
backup_tenant_databases() {
    log "Backing up tenant databases..."

    if ! get_database_config; then
        return
    fi

    cd "$APP_DIR"

    # Get list of tenant databases from Laravel
    local tenant_dbs
    tenant_dbs=$(php artisan tinker --execute="
        \$tenants = \App\Models\Tenant::all();
        foreach (\$tenants as \$tenant) {
            echo \$tenant->tenancy_db_name . PHP_EOL;
        }
    " 2>/dev/null | grep -v "Psy Shell" || echo "")

    if [[ -n "$tenant_dbs" ]]; then
        local tenant_backup_dir="$BACKUP_DIR/database/tenants_$TIMESTAMP"
        mkdir -p "$tenant_backup_dir"

        while IFS= read -r tenant_db; do
            if [[ -n "$tenant_db" ]]; then
                log "Backing up tenant database: $tenant_db"

                MYSQL_PWD="$DB_PASSWORD" mysqldump \
                    -h "$DB_HOST" \
                    -P "$DB_PORT" \
                    -u "$DB_USERNAME" \
                    --single-transaction \
                    --routines \
                    --triggers \
                    "$tenant_db" > "$tenant_backup_dir/${tenant_db}_$TIMESTAMP.sql" 2>/dev/null || {
                    warning "Failed to backup tenant database: $tenant_db"
                    continue
                }
            fi
        done <<< "$tenant_dbs"

        # Compress tenant backups
        if command -v tar &> /dev/null; then
            tar -czf "$BACKUP_DIR/database/tenants_$TIMESTAMP.tar.gz" -C "$BACKUP_DIR/database" "tenants_$TIMESTAMP"
            rm -rf "$tenant_backup_dir"
            success "Tenant databases backed up and compressed"
        fi
    else
        log "No tenant databases found"
    fi
}

# Backup application files
backup_application_files() {
    log "Backing up application files..."

    local backup_file="$BACKUP_DIR/files/app_backup_$TIMESTAMP.tar.gz"

    # Create compressed backup of application directory
    tar -czf "$backup_file" \
        --exclude='vendor' \
        --exclude='node_modules' \
        --exclude='storage/logs/*.log' \
        --exclude='storage/framework/cache/*' \
        --exclude='storage/framework/sessions/*' \
        --exclude='storage/framework/views/*' \
        --exclude='bootstrap/cache/*' \
        -C "$HOME" \
        "firmafrisor_app" 2>/dev/null || {
        warning "Application backup failed"
        return
    }

    local backup_size=$(du -h "$backup_file" | cut -f1)
    success "Application files backed up: $backup_file ($backup_size)"
}

# Backup public files
backup_public_files() {
    log "Backing up public files..."

    local backup_file="$BACKUP_DIR/files/public_backup_$TIMESTAMP.tar.gz"

    # Create compressed backup of public directory
    tar -czf "$backup_file" \
        -C "$HOME/public_html" \
        "firmafrisor" 2>/dev/null || {
        warning "Public files backup failed"
        return
    }

    local backup_size=$(du -h "$backup_file" | cut -f1)
    success "Public files backed up: $backup_file ($backup_size)"
}

# Backup storage files
backup_storage_files() {
    log "Backing up storage files..."

    if [[ ! -d "$APP_DIR/storage/app" ]]; then
        log "No storage files to backup"
        return
    fi

    local backup_file="$BACKUP_DIR/files/storage_backup_$TIMESTAMP.tar.gz"

    # Backup only important storage files
    tar -czf "$backup_file" \
        --exclude='storage/logs/*.log' \
        --exclude='storage/framework/cache/*' \
        --exclude='storage/framework/sessions/*' \
        --exclude='storage/framework/views/*' \
        -C "$APP_DIR" \
        "storage/app" 2>/dev/null || {
        warning "Storage files backup failed"
        return
    }

    local backup_size=$(du -h "$backup_file" | cut -f1)
    success "Storage files backed up: $backup_file ($backup_size)"
}

# Create full backup
create_full_backup() {
    log "Creating full system backup..."

    local backup_type="${1:-daily}"
    local backup_subdir="$BACKUP_DIR/$backup_type"
    local full_backup="$backup_subdir/full_backup_$TIMESTAMP.tar.gz"

    mkdir -p "$backup_subdir"

    # Create comprehensive backup
    tar -czf "$full_backup" \
        --exclude='*/vendor' \
        --exclude='*/node_modules' \
        --exclude='*/storage/logs/*.log' \
        --exclude='*/storage/framework/cache/*' \
        --exclude='*/storage/framework/sessions/*' \
        --exclude='*/storage/framework/views/*' \
        --exclude='*/bootstrap/cache/*' \
        -C "$HOME" \
        "firmafrisor_app" "public_html/firmafrisor" 2>/dev/null || {
        warning "Full backup failed"
        return
    }

    local backup_size=$(du -h "$full_backup" | cut -f1)
    success "Full backup created: $full_backup ($backup_size)"
}

# Clean old backups based on retention policy
cleanup_old_backups() {
    log "Cleaning up old backups..."

    # Clean daily backups older than retention period
    find "$BACKUP_DIR/daily" -name "*.tar.gz" -mtime +$DAILY_RETENTION -delete 2>/dev/null || true
    find "$BACKUP_DIR/database" -name "*.sql.gz" -mtime +$DAILY_RETENTION -delete 2>/dev/null || true
    find "$BACKUP_DIR/files" -name "*_backup_*.tar.gz" -mtime +$DAILY_RETENTION -delete 2>/dev/null || true

    # Clean weekly backups
    find "$BACKUP_DIR/weekly" -name "*.tar.gz" -mtime +$WEEKLY_RETENTION -delete 2>/dev/null || true

    # Clean monthly backups
    find "$BACKUP_DIR/monthly" -name "*.tar.gz" -mtime +$MONTHLY_RETENTION -delete 2>/dev/null || true

    success "Old backups cleaned up"
}

# Create backup manifest
create_backup_manifest() {
    log "Creating backup manifest..."

    local manifest_file="$BACKUP_DIR/backup_manifest_$DATE_ONLY.txt"

    cat > "$manifest_file" << EOF
Firmafrisør Backup Manifest
===========================
Backup Date: $(date)
Backup Type: ${1:-manual}

Files Backed Up:
===============

Database Backups:
$(find "$BACKUP_DIR/database" -name "*$TIMESTAMP*" -type f 2>/dev/null | sort || echo "None")

File Backups:
$(find "$BACKUP_DIR/files" -name "*$TIMESTAMP*" -type f 2>/dev/null | sort || echo "None")

Full Backups:
$(find "$BACKUP_DIR/${1:-daily}" -name "*$TIMESTAMP*" -type f 2>/dev/null | sort || echo "None")

Backup Sizes:
============
$(du -sh "$BACKUP_DIR"/* 2>/dev/null | sort -hr || echo "No backups found")

Total Backup Size:
$(du -sh "$BACKUP_DIR" 2>/dev/null | cut -f1 || echo "Unknown")

System Information:
==================
Disk Usage: $(df -h "$HOME" | tail -n1 | awk '{print $3 "/" $2 " (" $5 " used)"}' || echo "Unknown")
Available Space: $(df -h "$HOME" | tail -n1 | awk '{print $4}' || echo "Unknown")

Configuration:
=============
Daily Retention: $DAILY_RETENTION days
Weekly Retention: $WEEKLY_RETENTION days
Monthly Retention: $MONTHLY_RETENTION days
EOF

    success "Backup manifest created: $manifest_file"
}

# Verify backup integrity
verify_backups() {
    log "Verifying backup integrity..."

    local issues=0

    # Verify database backups
    for backup in "$BACKUP_DIR/database"/*$TIMESTAMP*.sql.gz; do
        if [[ -f "$backup" ]]; then
            if gzip -t "$backup" 2>/dev/null; then
                log "Database backup verified: $(basename "$backup")"
            else
                warning "Corrupted database backup: $(basename "$backup")"
                ((issues++))
            fi
        fi
    done

    # Verify file backups
    for backup in "$BACKUP_DIR/files"/*$TIMESTAMP*.tar.gz; do
        if [[ -f "$backup" ]]; then
            if tar -tzf "$backup" &>/dev/null; then
                log "File backup verified: $(basename "$backup")"
            else
                warning "Corrupted file backup: $(basename "$backup")"
                ((issues++))
            fi
        fi
    done

    if [[ $issues -eq 0 ]]; then
        success "All backups verified successfully"
    else
        warning "Found $issues backup integrity issues"
    fi
}

# Display backup status
show_backup_status() {
    echo ""
    echo "=========================================="
    echo "BACKUP STATUS"
    echo "=========================================="
    echo ""
    echo "Latest Backups:"
    echo "---------------"

    # Show latest database backup
    local latest_db=$(ls -t "$BACKUP_DIR/database"/*.sql.gz 2>/dev/null | head -n1 || echo "None")
    if [[ "$latest_db" != "None" ]]; then
        echo "Database: $(basename "$latest_db") ($(du -h "$latest_db" | cut -f1))"
    else
        echo "Database: None"
    fi

    # Show latest file backup
    local latest_files=$(ls -t "$BACKUP_DIR/files"/*_backup_*.tar.gz 2>/dev/null | head -n1 || echo "None")
    if [[ "$latest_files" != "None" ]]; then
        echo "Files: $(basename "$latest_files") ($(du -h "$latest_files" | cut -f1))"
    else
        echo "Files: None"
    fi

    echo ""
    echo "Storage Usage:"
    echo "--------------"
    du -sh "$BACKUP_DIR"/* 2>/dev/null | sort -hr || echo "No backups found"

    echo ""
    echo "Disk Space:"
    echo "-----------"
    df -h "$HOME" | tail -n1 | awk '{print "Available: " $4 " / Total: " $2 " (" $5 " used)"}'
}

# Display usage
usage() {
    echo "Usage: $0 [full|database|files|verify|status|cleanup]"
    echo ""
    echo "Commands:"
    echo "  full      - Complete backup (default)"
    echo "  database  - Database backup only"
    echo "  files     - Files backup only"
    echo "  verify    - Verify backup integrity"
    echo "  status    - Show backup status"
    echo "  cleanup   - Clean old backups"
    echo ""
    echo "Backup Types (for full backup):"
    echo "  --daily   - Daily backup (default)"
    echo "  --weekly  - Weekly backup"
    echo "  --monthly - Monthly backup"
    echo ""
    echo "Examples:"
    echo "  $0 full --weekly    # Create weekly full backup"
    echo "  $0 database         # Backup databases only"
    echo "  $0 verify           # Check backup integrity"
}

# Main function
main() {
    local command="${1:-full}"
    local backup_type="daily"

    # Check for backup type flag
    if [[ "${2:-}" == "--weekly" ]]; then
        backup_type="weekly"
    elif [[ "${2:-}" == "--monthly" ]]; then
        backup_type="monthly"
    fi

    check_directories

    case "$command" in
        "full")
            backup_database
            backup_tenant_databases
            backup_application_files
            backup_public_files
            backup_storage_files
            create_full_backup "$backup_type"
            create_backup_manifest "$backup_type"
            verify_backups
            cleanup_old_backups
            show_backup_status
            ;;
        "database")
            backup_database
            backup_tenant_databases
            create_backup_manifest "database"
            verify_backups
            ;;
        "files")
            backup_application_files
            backup_public_files
            backup_storage_files
            create_backup_manifest "files"
            verify_backups
            ;;
        "verify")
            verify_backups
            ;;
        "status")
            show_backup_status
            ;;
        "cleanup")
            cleanup_old_backups
            ;;
        *)
            usage
            exit 1
            ;;
    esac

    success "Backup operation completed successfully!"
}

# Run main function
main "$@"