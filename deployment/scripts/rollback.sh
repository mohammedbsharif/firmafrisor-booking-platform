#!/bin/bash

# Firmafrisør Booking Platform - Rollback Script
# Version: 1.0.0
# Description: Emergency rollback system for cPanel deployment

set -euo pipefail

# Configuration
APP_DIR="$HOME/firmafrisor_app"
PUBLIC_DIR="$HOME/public_html/firmafrisor"
BACKUP_DIR="$HOME/backups"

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

# Check prerequisites
check_prerequisites() {
    log "Checking rollback prerequisites..."

    if [[ ! -d "$BACKUP_DIR" ]]; then
        error "Backup directory not found: $BACKUP_DIR"
    fi

    if [[ ! -d "$APP_DIR" ]]; then
        error "Application directory not found: $APP_DIR"
    fi

    if [[ ! -d "$PUBLIC_DIR" ]]; then
        error "Public directory not found: $PUBLIC_DIR"
    fi

    success "Prerequisites validated"
}

# List available backups
list_backups() {
    echo ""
    echo "=========================================="
    echo "AVAILABLE BACKUPS"
    echo "=========================================="
    echo ""

    # List full backups
    echo "Full Backups:"
    echo "-------------"
    local full_backups=()
    while IFS= read -r -d '' backup; do
        full_backups+=("$backup")
    done < <(find "$BACKUP_DIR" -name "full_backup_*.tar.gz" -print0 2>/dev/null | sort -z)

    if [[ ${#full_backups[@]} -eq 0 ]]; then
        echo "No full backups found"
    else
        for i in "${!full_backups[@]}"; do
            local backup="${full_backups[i]}"
            local filename=$(basename "$backup")
            local size=$(du -h "$backup" | cut -f1)
            local date=$(echo "$filename" | grep -o '[0-9]\{8\}_[0-9]\{6\}' | sed 's/_/ /')
            echo "$((i+1)). $filename ($size) - $date"
        done
    fi

    echo ""
    echo "Database Backups:"
    echo "----------------"
    local db_backups=()
    while IFS= read -r -d '' backup; do
        db_backups+=("$backup")
    done < <(find "$BACKUP_DIR/database" -name "*.sql.gz" -print0 2>/dev/null | sort -z)

    if [[ ${#db_backups[@]} -eq 0 ]]; then
        echo "No database backups found"
    else
        for i in "${!db_backups[@]}"; do
            local backup="${db_backups[i]}"
            local filename=$(basename "$backup")
            local size=$(du -h "$backup" | cut -f1)
            local date=$(echo "$filename" | grep -o '[0-9]\{8\}_[0-9]\{6\}' | sed 's/_/ /')
            echo "$((i+1)). $filename ($size) - $date"
        done
    fi

    echo ""
    echo "File Backups:"
    echo "-------------"
    local file_backups=()
    while IFS= read -r -d '' backup; do
        file_backups+=("$backup")
    done < <(find "$BACKUP_DIR/files" -name "*_backup_*.tar.gz" -print0 2>/dev/null | sort -z)

    if [[ ${#file_backups[@]} -eq 0 ]]; then
        echo "No file backups found"
    else
        for i in "${!file_backups[@]}"; do
            local backup="${file_backups[i]}"
            local filename=$(basename "$backup")
            local size=$(du -h "$backup" | cut -f1)
            local date=$(echo "$filename" | grep -o '[0-9]\{8\}_[0-9]\{6\}' | sed 's/_/ /')
            echo "$((i+1)). $filename ($size) - $date"
        done
    fi
}

# Get database configuration for rollback
get_database_config() {
    local config_file="$APP_DIR/.env"

    if [[ ! -f "$config_file" ]]; then
        warning "Database configuration not found"
        return 1
    fi

    DB_CONNECTION=$(grep "^DB_CONNECTION=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "mysql")
    DB_HOST=$(grep "^DB_HOST=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "localhost")
    DB_PORT=$(grep "^DB_PORT=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "3306")
    DB_DATABASE=$(grep "^DB_DATABASE=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "")
    DB_USERNAME=$(grep "^DB_USERNAME=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "")
    DB_PASSWORD=$(grep "^DB_PASSWORD=" "$config_file" | cut -d'=' -f2 | tr -d '"' || echo "")

    if [[ -z "$DB_DATABASE" ]] || [[ -z "$DB_USERNAME" ]]; then
        warning "Incomplete database configuration"
        return 1
    fi

    return 0
}

# Create emergency backup before rollback
create_emergency_backup() {
    log "Creating emergency backup before rollback..."

    local emergency_timestamp=$(date +"%Y%m%d_%H%M%S")
    local emergency_dir="$BACKUP_DIR/emergency"
    mkdir -p "$emergency_dir"

    # Backup current database
    if get_database_config && command -v mysqldump &> /dev/null; then
        log "Backing up current database..."
        MYSQL_PWD="$DB_PASSWORD" mysqldump \
            -h "$DB_HOST" \
            -P "$DB_PORT" \
            -u "$DB_USERNAME" \
            --single-transaction \
            "$DB_DATABASE" > "$emergency_dir/emergency_db_$emergency_timestamp.sql" 2>/dev/null || {
            warning "Emergency database backup failed"
        }
    fi

    # Backup current files
    log "Backing up current files..."
    tar -czf "$emergency_dir/emergency_files_$emergency_timestamp.tar.gz" \
        -C "$HOME" \
        "firmafrisor_app" "public_html/firmafrisor" 2>/dev/null || {
        warning "Emergency file backup failed"
    }

    success "Emergency backup created in $emergency_dir"
}

# Rollback database
rollback_database() {
    local backup_file="$1"

    log "Rolling back database from: $(basename "$backup_file")"

    if ! get_database_config; then
        error "Cannot rollback database: configuration not available"
    fi

    if [[ ! -f "$backup_file" ]]; then
        error "Database backup file not found: $backup_file"
    fi

    # Check if backup is compressed
    local temp_sql=""
    if [[ "$backup_file" == *.gz ]]; then
        temp_sql="/tmp/rollback_$(basename "$backup_file" .gz)"
        gunzip -c "$backup_file" > "$temp_sql"
    else
        temp_sql="$backup_file"
    fi

    # Restore database
    log "Restoring database..."
    MYSQL_PWD="$DB_PASSWORD" mysql \
        -h "$DB_HOST" \
        -P "$DB_PORT" \
        -u "$DB_USERNAME" \
        "$DB_DATABASE" < "$temp_sql" 2>/dev/null || {
        error "Database rollback failed"
    }

    # Clean up temporary file
    if [[ "$backup_file" == *.gz ]] && [[ -f "$temp_sql" ]]; then
        rm "$temp_sql"
    fi

    success "Database rolled back successfully"
}

# Rollback application files
rollback_files() {
    local backup_file="$1"

    log "Rolling back files from: $(basename "$backup_file")"

    if [[ ! -f "$backup_file" ]]; then
        error "File backup not found: $backup_file"
    fi

    # Extract backup to temporary location
    local temp_dir="/tmp/rollback_$$"
    mkdir -p "$temp_dir"

    log "Extracting backup..."
    tar -xzf "$backup_file" -C "$temp_dir" 2>/dev/null || {
        error "Failed to extract backup file"
    }

    # Stop application (put in maintenance mode)
    log "Putting application in maintenance mode..."
    if [[ -f "$APP_DIR/artisan" ]]; then
        cd "$APP_DIR"
        php artisan down --message="System rollback in progress" --retry=60 2>/dev/null || true
    fi

    # Backup current state before rollback
    local current_backup_dir="$BACKUP_DIR/pre_rollback_$(date +%Y%m%d_%H%M%S)"
    mkdir -p "$current_backup_dir"
    tar -czf "$current_backup_dir/current_state.tar.gz" \
        -C "$HOME" \
        "firmafrisor_app" "public_html/firmafrisor" 2>/dev/null || true

    # Remove current files
    log "Removing current installation..."
    rm -rf "$APP_DIR" "$PUBLIC_DIR"

    # Restore from backup
    log "Restoring files from backup..."

    # Check backup structure and restore accordingly
    if [[ -d "$temp_dir/firmafrisor_app" ]]; then
        mv "$temp_dir/firmafrisor_app" "$APP_DIR"
    elif [[ -d "$temp_dir/home/"*"/firmafrisor_app" ]]; then
        mv "$temp_dir/home/"*"/firmafrisor_app" "$APP_DIR"
    else
        # Try to find application directory in backup
        local app_backup=$(find "$temp_dir" -name "firmafrisor_app" -type d | head -n1)
        if [[ -n "$app_backup" ]]; then
            mv "$app_backup" "$APP_DIR"
        else
            error "Application directory not found in backup"
        fi
    fi

    if [[ -d "$temp_dir/public_html/firmafrisor" ]]; then
        mkdir -p "$HOME/public_html"
        mv "$temp_dir/public_html/firmafrisor" "$PUBLIC_DIR"
    elif [[ -d "$temp_dir/home/"*"/public_html/firmafrisor" ]]; then
        mkdir -p "$HOME/public_html"
        mv "$temp_dir/home/"*"/public_html/firmafrisor" "$PUBLIC_DIR"
    else
        # Try to find public directory in backup
        local public_backup=$(find "$temp_dir" -path "*/public_html/firmafrisor" -type d | head -n1)
        if [[ -n "$public_backup" ]]; then
            mkdir -p "$HOME/public_html"
            mv "$public_backup" "$PUBLIC_DIR"
        else
            warning "Public directory not found in backup"
        fi
    fi

    # Clean up
    rm -rf "$temp_dir"

    success "Files rolled back successfully"
}

# Restore permissions after rollback
restore_permissions() {
    log "Restoring file permissions..."

    # Run permissions script if available
    local perm_script="$(dirname "${BASH_SOURCE[0]}")/setup-permissions.sh"
    if [[ -f "$perm_script" ]]; then
        bash "$perm_script" setup
    else
        # Basic permission restoration
        find "$APP_DIR" -type f -exec chmod 644 {} \;
        find "$APP_DIR" -type d -exec chmod 755 {} \;
        chmod -R 755 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" 2>/dev/null || true

        find "$PUBLIC_DIR" -type f -exec chmod 644 {} \;
        find "$PUBLIC_DIR" -type d -exec chmod 755 {} \;
    fi

    success "Permissions restored"
}

# Post-rollback tasks
post_rollback_tasks() {
    log "Performing post-rollback tasks..."

    cd "$APP_DIR"

    # Clear caches
    log "Clearing caches..."
    php artisan cache:clear 2>/dev/null || true
    php artisan config:clear 2>/dev/null || true
    php artisan route:clear 2>/dev/null || true
    php artisan view:clear 2>/dev/null || true

    # Rebuild caches
    log "Rebuilding caches..."
    php artisan config:cache 2>/dev/null || true
    php artisan route:cache 2>/dev/null || true
    php artisan view:cache 2>/dev/null || true

    # Check database connection
    log "Testing database connection..."
    if php artisan db:show 2>/dev/null; then
        success "Database connection verified"
    else
        warning "Database connection failed. Please check configuration."
    fi

    # Bring application back online
    log "Bringing application back online..."
    php artisan up 2>/dev/null || true

    success "Post-rollback tasks completed"
}

# Interactive rollback selection
interactive_rollback() {
    list_backups

    echo ""
    echo "=========================================="
    echo "ROLLBACK OPTIONS"
    echo "=========================================="
    echo ""
    echo "1. Full system rollback (files + database)"
    echo "2. Files only rollback"
    echo "3. Database only rollback"
    echo "4. Cancel rollback"
    echo ""

    read -p "Select rollback type (1-4): " choice

    case "$choice" in
        1)
            full_system_rollback
            ;;
        2)
            files_only_rollback
            ;;
        3)
            database_only_rollback
            ;;
        4)
            log "Rollback cancelled"
            exit 0
            ;;
        *)
            error "Invalid choice. Rollback cancelled."
            ;;
    esac
}

# Full system rollback
full_system_rollback() {
    echo ""
    read -p "Enter the full backup filename (or 'latest' for most recent): " backup_choice

    local backup_file=""
    if [[ "$backup_choice" == "latest" ]]; then
        backup_file=$(find "$BACKUP_DIR" -name "full_backup_*.tar.gz" | sort | tail -n1)
        if [[ -z "$backup_file" ]]; then
            error "No full backups found"
        fi
    else
        backup_file="$BACKUP_DIR/daily/$backup_choice"
        if [[ ! -f "$backup_file" ]]; then
            backup_file="$BACKUP_DIR/weekly/$backup_choice"
        fi
        if [[ ! -f "$backup_file" ]]; then
            backup_file="$BACKUP_DIR/monthly/$backup_choice"
        fi
        if [[ ! -f "$backup_file" ]]; then
            error "Backup file not found: $backup_choice"
        fi
    fi

    warning "This will restore the entire system to: $(basename "$backup_file")"
    warning "Current system will be backed up before rollback"
    echo ""
    read -p "Are you sure you want to proceed? (type 'YES' to confirm): " confirm

    if [[ "$confirm" != "YES" ]]; then
        log "Rollback cancelled"
        return
    fi

    create_emergency_backup
    rollback_files "$backup_file"
    restore_permissions
    post_rollback_tasks

    success "Full system rollback completed!"
}

# Files only rollback
files_only_rollback() {
    echo ""
    read -p "Enter the file backup filename (or 'latest' for most recent): " backup_choice

    local backup_file=""
    if [[ "$backup_choice" == "latest" ]]; then
        backup_file=$(find "$BACKUP_DIR/files" -name "*_backup_*.tar.gz" | sort | tail -n1)
        if [[ -z "$backup_file" ]]; then
            error "No file backups found"
        fi
    else
        backup_file="$BACKUP_DIR/files/$backup_choice"
        if [[ ! -f "$backup_file" ]]; then
            error "File backup not found: $backup_choice"
        fi
    fi

    warning "This will restore files from: $(basename "$backup_file")"
    echo ""
    read -p "Are you sure you want to proceed? (type 'YES' to confirm): " confirm

    if [[ "$confirm" != "YES" ]]; then
        log "Rollback cancelled"
        return
    fi

    create_emergency_backup
    rollback_files "$backup_file"
    restore_permissions
    post_rollback_tasks

    success "Files rollback completed!"
}

# Database only rollback
database_only_rollback() {
    echo ""
    read -p "Enter the database backup filename (or 'latest' for most recent): " backup_choice

    local backup_file=""
    if [[ "$backup_choice" == "latest" ]]; then
        backup_file=$(find "$BACKUP_DIR/database" -name "*.sql.gz" | sort | tail -n1)
        if [[ -z "$backup_file" ]]; then
            error "No database backups found"
        fi
    else
        backup_file="$BACKUP_DIR/database/$backup_choice"
        if [[ ! -f "$backup_file" ]]; then
            error "Database backup not found: $backup_choice"
        fi
    fi

    warning "This will restore database from: $(basename "$backup_file")"
    warning "ALL CURRENT DATA WILL BE LOST"
    echo ""
    read -p "Are you sure you want to proceed? (type 'YES' to confirm): " confirm

    if [[ "$confirm" != "YES" ]]; then
        log "Rollback cancelled"
        return
    fi

    create_emergency_backup
    rollback_database "$backup_file"
    post_rollback_tasks

    success "Database rollback completed!"
}

# Emergency quick rollback
emergency_rollback() {
    log "EMERGENCY ROLLBACK INITIATED"

    # Find the most recent full backup
    local latest_backup=$(find "$BACKUP_DIR" -name "full_backup_*.tar.gz" | sort | tail -n1)

    if [[ -z "$latest_backup" ]]; then
        error "No backups available for emergency rollback"
    fi

    warning "Emergency rollback will restore from: $(basename "$latest_backup")"
    warning "This action cannot be undone easily"

    create_emergency_backup
    rollback_files "$latest_backup"
    restore_permissions
    post_rollback_tasks

    success "Emergency rollback completed!"
}

# Verify rollback
verify_rollback() {
    log "Verifying rollback..."

    local issues=0

    # Check if application directory exists
    if [[ ! -d "$APP_DIR" ]]; then
        error "Application directory missing after rollback"
        ((issues++))
    fi

    # Check if public directory exists
    if [[ ! -d "$PUBLIC_DIR" ]]; then
        warning "Public directory missing after rollback"
        ((issues++))
    fi

    # Check if key files exist
    if [[ ! -f "$APP_DIR/artisan" ]]; then
        warning "Laravel artisan command missing"
        ((issues++))
    fi

    if [[ ! -f "$PUBLIC_DIR/index.php" ]]; then
        warning "Public index.php missing"
        ((issues++))
    fi

    # Test application
    cd "$APP_DIR"
    if php artisan --version &>/dev/null; then
        success "Laravel application responding"
    else
        warning "Laravel application not responding"
        ((issues++))
    fi

    if [[ $issues -eq 0 ]]; then
        success "Rollback verification passed"
    else
        warning "Rollback verification found $issues issues"
    fi
}

# Display usage
usage() {
    echo "Usage: $0 [interactive|emergency|list|verify]"
    echo ""
    echo "Commands:"
    echo "  interactive - Interactive rollback (default)"
    echo "  emergency   - Emergency rollback to latest backup"
    echo "  list        - List available backups"
    echo "  verify      - Verify rollback integrity"
    echo ""
    echo "Examples:"
    echo "  $0 interactive  # Choose what to rollback"
    echo "  $0 emergency    # Quick rollback to latest"
    echo "  $0 list         # Show available backups"
}

# Main function
main() {
    local command="${1:-interactive}"

    case "$command" in
        "interactive")
            check_prerequisites
            interactive_rollback
            verify_rollback
            ;;
        "emergency")
            check_prerequisites
            emergency_rollback
            verify_rollback
            ;;
        "list")
            check_prerequisites
            list_backups
            ;;
        "verify")
            verify_rollback
            ;;
        *)
            usage
            exit 1
            ;;
    esac
}

# Run main function
main "$@"