#!/bin/bash

# Performance Monitoring Setup Script
# This script sets up the performance monitoring system for the Firmafrisør booking platform

set -e

echo "🚀 Setting up Performance Monitoring System"
echo "=========================================="

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    echo -e "${GREEN}✅ $1${NC}"
}

print_warning() {
    echo -e "${YELLOW}⚠️  $1${NC}"
}

print_error() {
    echo -e "${RED}❌ $1${NC}"
}

print_info() {
    echo -e "${BLUE}ℹ️  $1${NC}"
}

# Check if we're in the right directory
if [ ! -f "composer.json" ] || [ ! -f "package.json" ]; then
    print_error "This script must be run from the project root directory"
    exit 1
fi

print_info "Starting performance monitoring setup..."

# 1. Install PHP dependencies for performance monitoring
print_info "Installing PHP dependencies..."
if command -v composer &> /dev/null; then
    composer install --no-dev --optimize-autoloader
    print_status "Composer dependencies installed"
else
    print_error "Composer not found. Please install Composer first."
    exit 1
fi

# 2. Install Node.js dependencies for frontend optimization
print_info "Installing Node.js dependencies..."
if command -v npm &> /dev/null; then
    npm install
    print_status "Node.js dependencies installed"
else
    print_error "npm not found. Please install Node.js first."
    exit 1
fi

# 3. Create necessary directories
print_info "Creating required directories..."
mkdir -p storage/logs/performance
mkdir -p storage/cache/performance
mkdir -p storage/exports
mkdir -p reports
mkdir -p public/performance-reports

print_status "Directories created"

# 4. Set proper permissions
print_info "Setting directory permissions..."
chmod -R 755 storage/logs/performance
chmod -R 755 storage/cache/performance
chmod -R 755 storage/exports
chmod -R 755 reports
chmod -R 755 public/performance-reports

print_status "Permissions set"

# 5. Generate optimized autoloader
print_info "Optimizing autoloader..."
php artisan clear-compiled
php artisan optimize

print_status "Autoloader optimized"

# 6. Configure caching
print_info "Setting up application caching..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

print_status "Application caching configured"

# 7. Set up database performance schema (if MySQL)
print_info "Setting up database performance monitoring..."
if php artisan tinker --execute="echo 'DB connection test';" &> /dev/null; then
    # Check if performance_schema is available
    if php artisan tinker --execute="DB::select('SHOW DATABASES LIKE \"performance_schema\"');" &> /dev/null; then
        print_status "Performance schema available"

        # Enable performance schema events
        php artisan tinker --execute="
            try {
                DB::statement('UPDATE performance_schema.setup_consumers SET ENABLED = \"YES\" WHERE NAME LIKE \"events_statements_%\"');
                echo 'Performance schema consumers enabled';
            } catch (Exception \$e) {
                echo 'Could not enable performance schema: ' . \$e->getMessage();
            }
        "
    else
        print_warning "Performance schema not available. Some database monitoring features will be limited."
    fi
else
    print_warning "Could not connect to database. Please ensure database is configured."
fi

# 8. Build frontend assets with optimization
print_info "Building optimized frontend assets..."
npm run build

print_status "Frontend assets built"

# 9. Run performance analysis on built assets
print_info "Analyzing built assets..."
if [ -f "scripts/performance-analysis.js" ]; then
    node scripts/performance-analysis.js
    print_status "Asset analysis completed"
else
    print_warning "Performance analysis script not found"
fi

# 10. Create performance monitoring cron jobs
print_info "Setting up cron jobs for performance monitoring..."

# Check if running as root or with sudo
if [ "$EUID" -eq 0 ]; then
    print_warning "Running as root. Consider running as web server user instead."
fi

# Add cron jobs for performance monitoring
CRON_TEMP=$(mktemp)
crontab -l 2>/dev/null > "$CRON_TEMP" || true

# Performance monitoring every 5 minutes
if ! grep -q "performance:schedule" "$CRON_TEMP"; then
    echo "*/5 * * * * cd $(pwd) && php artisan performance:schedule --task=monitor >> storage/logs/performance/cron.log 2>&1" >> "$CRON_TEMP"
fi

# Daily optimization at 3 AM
if ! grep -q "performance:optimize" "$CRON_TEMP"; then
    echo "0 3 * * * cd $(pwd) && php artisan performance:optimize >> storage/logs/performance/cron.log 2>&1" >> "$CRON_TEMP"
fi

# Weekly analysis on Sundays at 4 AM
if ! grep -q "performance:analyze" "$CRON_TEMP"; then
    echo "0 4 * * 0 cd $(pwd) && php artisan performance:analyze --period=7d --export >> storage/logs/performance/cron.log 2>&1" >> "$CRON_TEMP"
fi

crontab "$CRON_TEMP"
rm "$CRON_TEMP"

print_status "Cron jobs configured"

# 11. Set up log rotation
print_info "Setting up log rotation..."
LOGROTATE_CONFIG="/etc/logrotate.d/firmafrisor-performance"

if [ -w "/etc/logrotate.d" ]; then
    cat > "$LOGROTATE_CONFIG" << EOF
$(pwd)/storage/logs/performance/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    create 644 www-data www-data
    postrotate
        php $(pwd)/artisan performance:cleanup-logs
    endscript
}
EOF
    print_status "Log rotation configured"
else
    print_warning "Cannot write to /etc/logrotate.d. Please configure log rotation manually."
    print_info "Sample logrotate configuration:"
    echo "$(pwd)/storage/logs/performance/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    create 644 www-data www-data
}"
fi

# 12. Test performance monitoring system
print_info "Testing performance monitoring system..."

# Test basic monitoring
if php artisan performance:monitor --check=health > /dev/null 2>&1; then
    print_status "Performance monitoring system is working"
else
    print_error "Performance monitoring test failed"
fi

# Test optimization system
if php artisan performance:optimize --type=cache > /dev/null 2>&1; then
    print_status "Performance optimization system is working"
else
    print_warning "Performance optimization test had issues"
fi

# 13. Create performance monitoring configuration
print_info "Creating performance configuration..."

ENV_FILE=".env"
if [ -f "$ENV_FILE" ]; then
    # Add performance monitoring configuration if not present
    if ! grep -q "PERFORMANCE_MONITORING_ENABLED" "$ENV_FILE"; then
        cat >> "$ENV_FILE" << EOF

# Performance Monitoring Configuration
PERFORMANCE_MONITORING_ENABLED=true
PERF_API_P95_TARGET=300
PERF_API_P99_TARGET=500
PERF_API_ERROR_RATE_TARGET=0.1
PERF_DB_QUERY_P95_TARGET=50
PERF_DB_QUERY_P99_TARGET=100
PERF_FE_FCP_TARGET=1500
PERF_FE_LCP_TARGET=2500
PERF_FE_CLS_TARGET=0.1
PERF_ALERTS_ENABLED=true
PERF_LOAD_TESTING_ENABLED=false
EOF
        print_status "Performance configuration added to .env"
    else
        print_status "Performance configuration already exists in .env"
    fi
else
    print_warning ".env file not found. Please create it and add performance configuration."
fi

# 14. Generate initial performance report
print_info "Generating initial performance report..."
php artisan performance:analyze --export > /dev/null 2>&1 || print_warning "Could not generate initial report"

# 15. Set up monitoring dashboard
print_info "Setting up monitoring dashboard..."
if [ -f "public/index.php" ]; then
    # Create a simple status page
    cat > "public/performance-status.html" << EOF
<!DOCTYPE html>
<html>
<head>
    <title>Performance Monitoring Status</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 40px; }
        .status { padding: 20px; border-radius: 8px; margin: 20px 0; }
        .status.success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .status.warning { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; }
    </style>
</head>
<body>
    <h1>🚀 Performance Monitoring Status</h1>
    <div class="status success">
        <h3>✅ System Status: Operational</h3>
        <p>Performance monitoring is active and collecting metrics.</p>
    </div>
    <div class="status warning">
        <h3>📊 Dashboard Access</h3>
        <p>Access the performance dashboard at: <a href="/api/performance/dashboard">/api/performance/dashboard</a></p>
        <p>Note: Requires admin authentication</p>
    </div>
    <p><em>Generated on: $(date)</em></p>
</body>
</html>
EOF
    print_status "Performance status page created"
fi

# 16. Final verification
print_info "Running final verification..."

ISSUES=0

# Check if performance configuration exists
if ! grep -q "PERFORMANCE_MONITORING_ENABLED" .env 2>/dev/null; then
    print_warning "Performance monitoring configuration not found in .env"
    ((ISSUES++))
fi

# Check if directories are writable
if [ ! -w "storage/logs/performance" ]; then
    print_warning "Performance log directory is not writable"
    ((ISSUES++))
fi

# Check if cron jobs are set
if ! crontab -l 2>/dev/null | grep -q "performance:schedule"; then
    print_warning "Performance monitoring cron jobs not found"
    ((ISSUES++))
fi

# Summary
echo ""
echo "=========================================="
if [ $ISSUES -eq 0 ]; then
    print_status "Performance monitoring setup completed successfully!"
    echo ""
    print_info "Next steps:"
    echo "1. Review the configuration in .env file"
    echo "2. Access the performance dashboard: /api/performance/dashboard"
    echo "3. Review performance reports in: $(pwd)/reports/"
    echo "4. Monitor logs in: $(pwd)/storage/logs/performance/"
    echo ""
    print_info "Useful commands:"
    echo "- php artisan performance:monitor --check=health"
    echo "- php artisan performance:optimize"
    echo "- php artisan performance:analyze"
    echo "- npm run perf:analyze"
else
    print_warning "Setup completed with $ISSUES warnings. Please review the warnings above."
fi

echo ""
print_info "Performance monitoring documentation: docs/PERFORMANCE.md"
echo "=========================================="