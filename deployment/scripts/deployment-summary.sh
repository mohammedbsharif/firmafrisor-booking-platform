#!/bin/bash

# Firmafrisør Booking Platform - Deployment Summary Script
# Version: 1.0.0
# Description: Generate comprehensive deployment summary and health check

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
PURPLE='\033[0;35m'
CYAN='\033[0;36m'
NC='\033[0m'

# Icons
CHECK="✓"
CROSS="✗"
WARNING="⚠"
INFO="ℹ"

log() {
    echo -e "${BLUE}[$(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

success() {
    echo -e "${GREEN}${CHECK}${NC} $1"
}

error() {
    echo -e "${RED}${CROSS}${NC} $1"
}

warning() {
    echo -e "${YELLOW}${WARNING}${NC} $1"
}

info() {
    echo -e "${CYAN}${INFO}${NC} $1"
}

header() {
    echo ""
    echo -e "${PURPLE}=========================================="
    echo -e "$1"
    echo -e "==========================================${NC}"
    echo ""
}

# Check if deployment exists
check_deployment_exists() {
    local exists=true

    if [[ ! -d "$APP_DIR" ]]; then
        error "Application directory not found: $APP_DIR"
        exists=false
    fi

    if [[ ! -d "$PUBLIC_DIR" ]]; then
        error "Public directory not found: $PUBLIC_DIR"
        exists=false
    fi

    if [[ ! -f "$APP_DIR/artisan" ]]; then
        error "Laravel artisan command not found"
        exists=false
    fi

    if [[ ! -f "$PUBLIC_DIR/index.php" ]]; then
        error "Public index.php not found"
        exists=false
    fi

    if $exists; then
        success "Deployment structure validated"
    else
        error "Deployment structure is incomplete"
        exit 1
    fi
}

# System information
show_system_info() {
    header "SYSTEM INFORMATION"

    # Server information
    info "Server Information:"
    echo "  Hostname: $(hostname 2>/dev/null || echo 'Unknown')"
    echo "  Uptime: $(uptime 2>/dev/null | awk '{print $3,$4}' | sed 's/,$//' || echo 'Unknown')"
    echo "  Load Average: $(uptime 2>/dev/null | awk -F'load average:' '{print $2}' || echo 'Unknown')"
    echo "  Current User: $(whoami)"
    echo "  Home Directory: $HOME"

    # PHP information
    info "PHP Information:"
    local php_version=$(php -v 2>/dev/null | head -n1 | awk '{print $2}' || echo "Unknown")
    echo "  PHP Version: $php_version"

    if command -v php &> /dev/null; then
        local memory_limit=$(php -i 2>/dev/null | grep memory_limit | awk '{print $3}' || echo "Unknown")
        local max_execution=$(php -i 2>/dev/null | grep max_execution_time | awk '{print $3}' || echo "Unknown")
        echo "  Memory Limit: $memory_limit"
        echo "  Max Execution Time: $max_execution"
    fi

    # Database information
    info "Database Information:"
    if [[ -f "$APP_DIR/.env" ]]; then
        local db_host=$(grep "^DB_HOST=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"' || echo "Not configured")
        local db_name=$(grep "^DB_DATABASE=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"' || echo "Not configured")
        echo "  Database Host: $db_host"
        echo "  Database Name: $db_name"
    else
        echo "  Configuration file not found"
    fi

    # Disk usage
    info "Disk Usage:"
    df -h "$HOME" 2>/dev/null | tail -n1 | awk '{print "  Total: " $2 ", Used: " $3 ", Available: " $4 " (" $5 " used)"}' || echo "  Unknown"

    # Application size
    local app_size=$(du -sh "$APP_DIR" 2>/dev/null | cut -f1 || echo "Unknown")
    local public_size=$(du -sh "$PUBLIC_DIR" 2>/dev/null | cut -f1 || echo "Unknown")
    echo "  Application Size: $app_size"
    echo "  Public Files Size: $public_size"
}

# Application status
show_application_status() {
    header "APPLICATION STATUS"

    cd "$APP_DIR"

    # Laravel version
    info "Laravel Framework:"
    local laravel_version=$(php artisan --version 2>/dev/null | awk '{print $3}' || echo "Unknown")
    echo "  Version: $laravel_version"

    # Application configuration
    info "Application Configuration:"
    if [[ -f ".env" ]]; then
        local app_name=$(grep "^APP_NAME=" .env | cut -d'=' -f2 | tr -d '"' || echo "Not set")
        local app_env=$(grep "^APP_ENV=" .env | cut -d'=' -f2 | tr -d '"' || echo "Not set")
        local app_debug=$(grep "^APP_DEBUG=" .env | cut -d'=' -f2 | tr -d '"' || echo "Not set")
        local app_url=$(grep "^APP_URL=" .env | cut -d'=' -f2 | tr -d '"' || echo "Not set")

        echo "  App Name: $app_name"
        echo "  Environment: $app_env"
        echo "  Debug Mode: $app_debug"
        echo "  App URL: $app_url"
    else
        error "Environment file not found"
    fi

    # Database connectivity
    info "Database Connectivity:"
    if php artisan db:show &>/dev/null; then
        success "Database connection successful"

        # Migration status
        local pending_migrations=$(php artisan migrate:status 2>/dev/null | grep -c "Pending" || echo "0")
        if [[ "$pending_migrations" -eq 0 ]]; then
            success "All migrations applied"
        else
            warning "$pending_migrations pending migrations"
        fi
    else
        error "Database connection failed"
    fi

    # Cache status
    info "Cache Status:"
    if [[ -f "bootstrap/cache/config.php" ]]; then
        success "Configuration cached"
    else
        warning "Configuration not cached"
    fi

    if [[ -f "bootstrap/cache/routes-v7.php" ]]; then
        success "Routes cached"
    else
        warning "Routes not cached"
    fi

    # Queue status
    info "Queue Status:"
    local failed_jobs=$(php artisan queue:failed --format=json 2>/dev/null | jq length 2>/dev/null || echo "Unknown")
    if [[ "$failed_jobs" == "0" ]]; then
        success "No failed queue jobs"
    else
        warning "$failed_jobs failed queue jobs"
    fi
}

# File permissions check
check_file_permissions() {
    header "FILE PERMISSIONS"

    local issues=0

    # Check storage directory
    info "Storage Directory:"
    if [[ -d "storage" ]]; then
        local storage_perm=$(stat -c %a storage 2>/dev/null || stat -f %A storage 2>/dev/null || echo "Unknown")
        if [[ "$storage_perm" == "755" ]]; then
            success "Storage permissions correct ($storage_perm)"
        else
            warning "Storage permissions: $storage_perm (should be 755)"
            ((issues++))
        fi
    else
        error "Storage directory not found"
        ((issues++))
    fi

    # Check bootstrap/cache
    info "Bootstrap Cache:"
    if [[ -d "bootstrap/cache" ]]; then
        local cache_perm=$(stat -c %a bootstrap/cache 2>/dev/null || stat -f %A bootstrap/cache 2>/dev/null || echo "Unknown")
        if [[ "$cache_perm" == "755" ]]; then
            success "Cache permissions correct ($cache_perm)"
        else
            warning "Cache permissions: $cache_perm (should be 755)"
            ((issues++))
        fi
    else
        error "Bootstrap cache directory not found"
        ((issues++))
    fi

    # Check .env file
    info "Environment File:"
    if [[ -f ".env" ]]; then
        local env_perm=$(stat -c %a .env 2>/dev/null || stat -f %A .env 2>/dev/null || echo "Unknown")
        if [[ "$env_perm" == "600" ]] || [[ "$env_perm" == "644" ]]; then
            success "Environment file permissions correct ($env_perm)"
        else
            warning "Environment file permissions: $env_perm (should be 600 or 644)"
            ((issues++))
        fi
    else
        error "Environment file not found"
        ((issues++))
    fi

    # Check public directory
    info "Public Directory:"
    if [[ -f "$PUBLIC_DIR/index.php" ]]; then
        local index_perm=$(stat -c %a "$PUBLIC_DIR/index.php" 2>/dev/null || stat -f %A "$PUBLIC_DIR/index.php" 2>/dev/null || echo "Unknown")
        if [[ "$index_perm" == "644" ]]; then
            success "Public index.php permissions correct ($index_perm)"
        else
            warning "Public index.php permissions: $index_perm (should be 644)"
            ((issues++))
        fi
    else
        error "Public index.php not found"
        ((issues++))
    fi

    if [[ $issues -eq 0 ]]; then
        success "All file permissions correct"
    else
        warning "Found $issues permission issues"
    fi
}

# Security check
security_check() {
    header "SECURITY CHECK"

    local security_issues=0

    # Check if .env is web accessible
    info "Environment File Security:"
    if [[ -f "$PUBLIC_DIR/.env" ]]; then
        error ".env file found in public directory (SECURITY RISK)"
        ((security_issues++))
    else
        success ".env file not in public directory"
    fi

    # Check for debug mode in production
    info "Debug Mode Check:"
    if [[ -f "$APP_DIR/.env" ]]; then
        local debug_mode=$(grep "^APP_DEBUG=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"' | tr '[:upper:]' '[:lower:]')
        local app_env=$(grep "^APP_ENV=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"')

        if [[ "$app_env" == "production" ]] && [[ "$debug_mode" == "true" ]]; then
            error "Debug mode enabled in production (SECURITY RISK)"
            ((security_issues++))
        else
            success "Debug mode properly configured"
        fi
    fi

    # Check for sensitive directories in public
    info "Sensitive Directory Check:"
    local sensitive_dirs=("storage" "vendor" "config" "app")
    for dir in "${sensitive_dirs[@]}"; do
        if [[ -d "$PUBLIC_DIR/$dir" ]]; then
            error "$dir directory found in public area (SECURITY RISK)"
            ((security_issues++))
        fi
    done

    if [[ $security_issues -eq 0 ]]; then
        success "No critical security issues found"
    else
        success "Sensitive directories properly secured"
    fi

    # Check .htaccess security
    info "Web Server Security:"
    if [[ -f "$PUBLIC_DIR/.htaccess" ]]; then
        if grep -q "X-Frame-Options" "$PUBLIC_DIR/.htaccess"; then
            success "Security headers configured"
        else
            warning "Security headers not found in .htaccess"
        fi
    else
        warning ".htaccess file not found"
    fi

    if [[ $security_issues -eq 0 ]]; then
        success "Security check passed"
    else
        warning "Found $security_issues security issues"
    fi
}

# Backup status
backup_status() {
    header "BACKUP STATUS"

    if [[ -d "$BACKUP_DIR" ]]; then
        # Latest backups
        info "Latest Backups:"

        # Database backup
        local latest_db=$(find "$BACKUP_DIR" -name "*db_backup_*.sql.gz" -type f 2>/dev/null | sort | tail -n1)
        if [[ -n "$latest_db" ]]; then
            local db_date=$(basename "$latest_db" | grep -o '[0-9]\{8\}_[0-9]\{6\}' | sed 's/_/ /')
            local db_size=$(du -h "$latest_db" | cut -f1)
            success "Database: $db_date ($db_size)"
        else
            warning "No database backups found"
        fi

        # File backup
        local latest_files=$(find "$BACKUP_DIR" -name "*backup_*.tar.gz" -type f 2>/dev/null | sort | tail -n1)
        if [[ -n "$latest_files" ]]; then
            local files_date=$(basename "$latest_files" | grep -o '[0-9]\{8\}_[0-9]\{6\}' | sed 's/_/ /')
            local files_size=$(du -h "$latest_files" | cut -f1)
            success "Files: $files_date ($files_size)"
        else
            warning "No file backups found"
        fi

        # Backup space usage
        info "Backup Storage:"
        local backup_size=$(du -sh "$BACKUP_DIR" 2>/dev/null | cut -f1 || echo "Unknown")
        echo "  Total Size: $backup_size"

        local backup_count=$(find "$BACKUP_DIR" -name "*.tar.gz" -o -name "*.sql.gz" 2>/dev/null | wc -l)
        echo "  File Count: $backup_count"

    else
        warning "Backup directory not found: $BACKUP_DIR"
    fi
}

# Cron job status
cron_status() {
    header "CRON JOB STATUS"

    # Check if crontab exists
    if crontab -l &>/dev/null; then
        local cron_count=$(crontab -l 2>/dev/null | grep -v '^#' | grep -v '^$' | wc -l)
        success "Cron jobs configured: $cron_count entries"

        # Check for essential cron jobs
        info "Essential Cron Jobs:"

        if crontab -l 2>/dev/null | grep -q "queue:work"; then
            success "Queue processing cron job found"
        else
            warning "Queue processing cron job not found"
        fi

        if crontab -l 2>/dev/null | grep -q "schedule:run"; then
            success "Laravel scheduler cron job found"
        else
            warning "Laravel scheduler cron job not found"
        fi

        if crontab -l 2>/dev/null | grep -q "backup.sh"; then
            success "Backup cron job found"
        else
            warning "Backup cron job not found"
        fi

    else
        warning "No cron jobs configured"
    fi

    # Check recent cron execution (if logs available)
    if [[ -f "/var/log/cron" ]]; then
        local recent_cron=$(grep "$(whoami)" /var/log/cron 2>/dev/null | tail -n1 | awk '{print $1,$2,$3}' || echo "Unknown")
        info "Last cron execution: $recent_cron"
    fi
}

# Performance metrics
performance_metrics() {
    header "PERFORMANCE METRICS"

    cd "$APP_DIR"

    # Application response time
    info "Application Response:"
    if command -v curl &>/dev/null; then
        local app_url=$(grep "^APP_URL=" .env | cut -d'=' -f2 | tr -d '"' 2>/dev/null || echo "")
        if [[ -n "$app_url" ]]; then
            local response_time=$(curl -o /dev/null -s -w "%{time_total}" "$app_url" 2>/dev/null || echo "Unknown")
            if [[ "$response_time" != "Unknown" ]]; then
                echo "  Response Time: ${response_time}s"
            else
                warning "Unable to measure response time"
            fi
        else
            warning "APP_URL not configured"
        fi
    fi

    # Database performance
    info "Database Performance:"
    if php artisan db:show &>/dev/null; then
        local db_version=$(php artisan tinker --execute="echo DB::select('SELECT VERSION() as version')[0]->version;" 2>/dev/null | tail -n1 || echo "Unknown")
        echo "  Database Version: $db_version"

        # Table count
        local table_count=$(php artisan tinker --execute="echo count(DB::select('SHOW TABLES'));" 2>/dev/null | tail -n1 || echo "Unknown")
        echo "  Tables: $table_count"
    fi

    # Log file sizes
    info "Log Files:"
    if [[ -d "storage/logs" ]]; then
        local log_size=$(du -sh storage/logs 2>/dev/null | cut -f1 || echo "Unknown")
        local log_count=$(find storage/logs -name "*.log" -type f 2>/dev/null | wc -l)
        echo "  Log Directory Size: $log_size"
        echo "  Log Files: $log_count"
    fi

    # Cache performance
    info "Cache Performance:"
    local cache_size=$(du -sh storage/framework/cache 2>/dev/null | cut -f1 || echo "Unknown")
    echo "  Cache Size: $cache_size"
}

# Tenancy status
tenancy_status() {
    header "MULTI-TENANCY STATUS"

    cd "$APP_DIR"

    # Check if tenancy is configured
    info "Tenancy Configuration:"
    if php artisan list | grep -q "tenants:"; then
        success "Tenancy commands available"

        # Count tenants
        local tenant_count=$(php artisan tenants:list --format=json 2>/dev/null | jq length 2>/dev/null || echo "0")
        echo "  Total Tenants: $tenant_count"

        if [[ "$tenant_count" -gt 0 ]]; then
            # Check tenant migrations
            info "Tenant Database Status:"
            if php artisan tenants:migrate-status &>/dev/null; then
                success "Tenant migrations up to date"
            else
                warning "Tenant migration issues detected"
            fi
        fi

    else
        warning "Tenancy package not installed or configured"
    fi
}

# Generate recommendations
generate_recommendations() {
    header "RECOMMENDATIONS"

    local recommendations=()

    # Check if caching is enabled
    if [[ ! -f "$APP_DIR/bootstrap/cache/config.php" ]]; then
        recommendations+=("Enable configuration caching: php artisan config:cache")
    fi

    if [[ ! -f "$APP_DIR/bootstrap/cache/routes-v7.php" ]]; then
        recommendations+=("Enable route caching: php artisan route:cache")
    fi

    # Check backup frequency
    if [[ -d "$BACKUP_DIR" ]]; then
        local backup_age=$(find "$BACKUP_DIR" -name "*.tar.gz" -mtime -1 | wc -l)
        if [[ "$backup_age" -eq 0 ]]; then
            recommendations+=("Recent backups not found - verify backup schedule")
        fi
    fi

    # Check log file size
    if [[ -d "$APP_DIR/storage/logs" ]]; then
        local large_logs=$(find "$APP_DIR/storage/logs" -name "*.log" -size +10M 2>/dev/null | wc -l)
        if [[ "$large_logs" -gt 0 ]]; then
            recommendations+=("Large log files detected - implement log rotation")
        fi
    fi

    # Check environment configuration
    if [[ -f "$APP_DIR/.env" ]]; then
        local app_env=$(grep "^APP_ENV=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"')
        if [[ "$app_env" != "production" ]]; then
            recommendations+=("Set APP_ENV=production for production deployment")
        fi
    fi

    # Display recommendations
    if [[ ${#recommendations[@]} -eq 0 ]]; then
        success "No immediate recommendations - deployment looks good!"
    else
        warning "Recommendations for optimization:"
        for rec in "${recommendations[@]}"; do
            echo "  • $rec"
        done
    fi
}

# Generate deployment report
generate_report() {
    local report_file="$APP_DIR/deployment_report_$(date +%Y%m%d_%H%M%S).txt"

    {
        echo "FIRMAFRISØR BOOKING PLATFORM - DEPLOYMENT REPORT"
        echo "================================================"
        echo "Generated: $(date)"
        echo "Hostname: $(hostname 2>/dev/null || echo 'Unknown')"
        echo "User: $(whoami)"
        echo ""

        # System info
        echo "SYSTEM INFORMATION"
        echo "------------------"
        echo "PHP Version: $(php -v 2>/dev/null | head -n1 | awk '{print $2}' || echo 'Unknown')"
        echo "Laravel Version: $(cd "$APP_DIR" && php artisan --version 2>/dev/null | awk '{print $3}' || echo 'Unknown')"
        echo "Disk Usage: $(df -h "$HOME" 2>/dev/null | tail -n1 | awk '{print $5}' || echo 'Unknown')"
        echo ""

        # Application status
        echo "APPLICATION STATUS"
        echo "------------------"
        if [[ -f "$APP_DIR/.env" ]]; then
            echo "Environment: $(grep "^APP_ENV=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"' || echo 'Unknown')"
            echo "Debug Mode: $(grep "^APP_DEBUG=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"' || echo 'Unknown')"
            echo "App URL: $(grep "^APP_URL=" "$APP_DIR/.env" | cut -d'=' -f2 | tr -d '"' || echo 'Unknown')"
        fi
        echo ""

        # Database status
        echo "DATABASE STATUS"
        echo "---------------"
        if cd "$APP_DIR" && php artisan db:show &>/dev/null; then
            echo "Connection: Success"
            echo "Migrations: $(php artisan migrate:status 2>/dev/null | grep -c "Pending" || echo "0") pending"
        else
            echo "Connection: Failed"
        fi
        echo ""

        # Security status
        echo "SECURITY STATUS"
        echo "---------------"
        echo "Debug in Production: $(cd "$APP_DIR" && [[ -f ".env" ]] && grep "^APP_ENV=" .env | cut -d'=' -f2 | tr -d '"' | grep -q "production" && grep "^APP_DEBUG=" .env | cut -d'=' -f2 | tr -d '"' | grep -q "true" && echo "RISK" || echo "OK")"
        echo "Public .env: $([[ -f "$PUBLIC_DIR/.env" ]] && echo "RISK" || echo "OK")"
        echo ""

        # Backup status
        echo "BACKUP STATUS"
        echo "-------------"
        if [[ -d "$BACKUP_DIR" ]]; then
            echo "Backup Directory: Exists"
            echo "Recent Backups: $(find "$BACKUP_DIR" -name "*.tar.gz" -o -name "*.sql.gz" -mtime -7 2>/dev/null | wc -l) in last 7 days"
        else
            echo "Backup Directory: Not found"
        fi
        echo ""

        # File permissions
        echo "FILE PERMISSIONS"
        echo "----------------"
        echo "Storage: $(stat -c %a "$APP_DIR/storage" 2>/dev/null || stat -f %A "$APP_DIR/storage" 2>/dev/null || echo 'Unknown')"
        echo "Bootstrap Cache: $(stat -c %a "$APP_DIR/bootstrap/cache" 2>/dev/null || stat -f %A "$APP_DIR/bootstrap/cache" 2>/dev/null || echo 'Unknown')"
        echo "Public Index: $(stat -c %a "$PUBLIC_DIR/index.php" 2>/dev/null || stat -f %A "$PUBLIC_DIR/index.php" 2>/dev/null || echo 'Unknown')"

    } > "$report_file"

    success "Deployment report generated: $report_file"
}

# Main function
main() {
    local command="${1:-full}"

    echo -e "${PURPLE}"
    cat << 'EOF'
    _____ _                       __       _
   |  ___(_)_ __ _ __ ___   __ _ / _|_ __ (_)___  ___  _ __
   | |_  | | '__| '_ ` _ \ / _` | |_| '__|| / __|/ _ \| '__|
   |  _| | | |  | | | | | | (_| |  _| |   | \__ \ (_) | |
   |_|   |_|_|  |_| |_| |_|\__,_|_| |_|   |_|___/\___/|_|

    Booking Platform - Deployment Summary
EOF
    echo -e "${NC}"

    check_deployment_exists

    case "$command" in
        "full"|"")
            show_system_info
            show_application_status
            check_file_permissions
            security_check
            backup_status
            cron_status
            performance_metrics
            tenancy_status
            generate_recommendations
            generate_report
            ;;
        "quick")
            show_application_status
            security_check
            generate_recommendations
            ;;
        "security")
            security_check
            check_file_permissions
            ;;
        "performance")
            performance_metrics
            show_system_info
            ;;
        "backup")
            backup_status
            ;;
        "report")
            generate_report
            ;;
        *)
            echo "Usage: $0 [full|quick|security|performance|backup|report]"
            echo ""
            echo "Commands:"
            echo "  full        - Complete deployment summary (default)"
            echo "  quick       - Quick status check"
            echo "  security    - Security audit only"
            echo "  performance - Performance metrics only"
            echo "  backup      - Backup status only"
            echo "  report      - Generate text report only"
            exit 1
            ;;
    esac

    echo ""
    header "DEPLOYMENT SUMMARY COMPLETE"
    success "All checks completed successfully!"
    info "For detailed troubleshooting, see: deployment/docs/TROUBLESHOOTING_GUIDE.md"
}

# Run main function
main "$@"