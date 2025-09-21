# Firmafrisør Booking Platform - Troubleshooting Guide

## Quick Diagnostic Commands

Before diving into specific issues, run these diagnostic commands:

```bash
# Navigate to application directory
cd ~/firmafrisor_app

# Check application health
php artisan health:check

# Check database connection
php artisan db:show

# Check migration status
php artisan migrate:status

# Check file permissions
./deployment/scripts/setup-permissions.sh check

# View recent error logs
tail -20 storage/logs/laravel.log
```

## Common Installation Issues

### 1. Database Connection Failed

**Symptoms:**
- "Database connection failed" error
- Unable to run migrations
- 500 error on application access

**Diagnostic Steps:**
```bash
# Test database connection
php artisan db:show

# Check database configuration
cat .env | grep DB_

# Test MySQL connection directly
mysql -h localhost -u your_username -p your_database
```

**Solutions:**

#### Solution 1: Verify Database Credentials
```bash
# Edit .env file
nano .env

# Verify these settings match your cPanel database:
DB_HOST=localhost
DB_DATABASE=your_actual_database_name
DB_USERNAME=your_actual_username
DB_PASSWORD=your_actual_password
```

#### Solution 2: Database Permissions
1. Log into cPanel → MySQL Databases
2. Verify user has ALL privileges on the database
3. If not, grant ALL privileges

#### Solution 3: Database Server Issues
```bash
# Check if MySQL is running (if you have access)
mysqladmin ping -h localhost

# Contact hosting provider if MySQL is down
```

### 2. File Permission Issues

**Symptoms:**
- "Permission denied" errors
- Unable to write to storage
- Cache files not being created

**Diagnostic Steps:**
```bash
# Check current permissions
ls -la storage/
ls -la bootstrap/cache/

# Check ownership
stat storage/logs/
```

**Solutions:**

#### Solution 1: Fix Storage Permissions
```bash
# Run permission script
./deployment/scripts/setup-permissions.sh fix

# Or manually fix
chmod -R 755 storage/
chmod -R 755 bootstrap/cache/
find storage/ -type f -exec chmod 644 {} \;
```

#### Solution 2: Create Missing Directories
```bash
# Create required directories
mkdir -p storage/logs
mkdir -p storage/framework/cache
mkdir -p storage/framework/sessions
mkdir -p storage/framework/views
mkdir -p storage/app/public
mkdir -p bootstrap/cache

# Set permissions
chmod -R 755 storage/
chmod -R 755 bootstrap/cache/
```

#### Solution 3: SELinux Issues (if applicable)
```bash
# Check if SELinux is causing issues
getenforce

# If enforcing, you may need to adjust contexts
# Contact hosting provider for assistance
```

### 3. 500 Internal Server Error

**Symptoms:**
- White screen or generic error page
- Server error when accessing application

**Diagnostic Steps:**
```bash
# Check Apache/PHP error logs
tail -50 ~/public_html/firmafrisor/error_log
tail -50 storage/logs/laravel.log

# Check PHP errors
php -l index.php

# Test PHP version
php -v
```

**Solutions:**

#### Solution 1: Enable Debug Mode Temporarily
```bash
# Edit .env
APP_DEBUG=true
APP_ENV=local

# Clear config cache
php artisan config:clear

# Check error details, then disable debug:
APP_DEBUG=false
APP_ENV=production
```

#### Solution 2: Fix PHP Version/Extensions
```bash
# Check required extensions
php -m | grep -E "(mbstring|openssl|pdo|tokenizer|xml|ctype|json)"

# If missing, enable in cPanel PHP Selector
```

#### Solution 3: Memory/Execution Limits
```bash
# Check PHP limits
php -i | grep -E "(memory_limit|max_execution_time)"

# Increase in php.ini or contact hosting provider
```

### 4. Cron Jobs Not Working

**Symptoms:**
- Scheduled tasks not running
- No booking reminders being sent
- Queue jobs accumulating

**Diagnostic Steps:**
```bash
# Check cron log (if available)
cat /var/log/cron

# Test cron command manually
cd ~/firmafrisor_app && php artisan schedule:run

# Check queue status
php artisan queue:failed
```

**Solutions:**

#### Solution 1: Verify Cron Job Syntax
```bash
# Correct format for cPanel:
*/5 * * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan queue:work --stop-when-empty >/dev/null 2>&1

# Verify PHP path
which php
```

#### Solution 2: Fix Path Issues
```bash
# Full path version
*/5 * * * * /usr/local/bin/php /home/username/firmafrisor_app/artisan queue:work --stop-when-empty

# Or with environment variables
*/5 * * * * cd /home/username/firmafrisor_app && PATH=/usr/local/bin:$PATH php artisan queue:work --stop-when-empty
```

#### Solution 3: Test Artisan Commands
```bash
# Test if artisan works
php artisan list

# Test specific command
php artisan schedule:list
php artisan queue:work --help
```

### 5. Email Not Sending

**Symptoms:**
- No booking confirmations sent
- Password reset emails not received
- Test emails failing

**Diagnostic Steps:**
```bash
# Test email configuration
php artisan tinker
Mail::raw('Test email', function($msg) { $msg->to('test@example.com')->subject('Test'); });

# Check email queue
php artisan queue:failed | grep mail
```

**Solutions:**

#### Solution 1: SMTP Configuration
```bash
# Edit .env file
MAIL_MAILER=smtp
MAIL_HOST=mail.yourdomain.com
MAIL_PORT=587
MAIL_USERNAME=noreply@yourdomain.com
MAIL_PASSWORD=your_email_password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@yourdomain.com
```

#### Solution 2: Test Email Settings
```bash
# Create test command
php artisan make:command TestEmail

# Test email sending
php artisan email:test your@email.com
```

#### Solution 3: Check Hosting Limits
- Contact hosting provider about email sending limits
- Some hosts require SMTP authentication
- Check spam folder and email logs

### 6. Asset Loading Issues

**Symptoms:**
- CSS/JS files not loading
- 404 errors for assets
- Styling looks broken

**Diagnostic Steps:**
```bash
# Check if assets exist
ls -la public_html/firmafrisor/build/

# Check .htaccess rules
cat public_html/firmafrisor/.htaccess

# Test asset URLs directly
curl -I https://yourdomain.com/firmafrisor/build/assets/app.css
```

**Solutions:**

#### Solution 1: Rebuild Assets
```bash
# Rebuild frontend assets
./deployment/scripts/build-assets.sh optimize

# Or manually
npm run build
rsync -av public/build/ ~/public_html/firmafrisor/build/
```

#### Solution 2: Fix Asset Paths
```bash
# Check APP_URL in .env
APP_URL=https://yourdomain.com/firmafrisor

# Clear config cache
php artisan config:clear
php artisan config:cache
```

#### Solution 3: Check .htaccess
```bash
# Ensure correct .htaccess in public directory
cat > ~/public_html/firmafrisor/.htaccess << 'EOF'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
EOF
```

## Performance Issues

### 7. Slow Page Loading

**Diagnostic Steps:**
```bash
# Check application performance
php artisan route:list --compact
php artisan config:show cache

# Monitor database queries
tail -f storage/logs/laravel.log | grep "query"
```

**Solutions:**

#### Solution 1: Enable Caching
```bash
# Cache configuration
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Enable OPcache in cPanel PHP settings
```

#### Solution 2: Database Optimization
```bash
# Optimize database
php artisan db:optimize

# Check for missing indexes
php artisan db:monitor
```

#### Solution 3: File Compression
```bash
# Enable gzip in .htaccess
echo "
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/css application/javascript
</IfModule>
" >> ~/public_html/firmafrisor/.htaccess
```

### 8. Memory Issues

**Symptoms:**
- "Memory exhausted" errors
- Processes killed during execution

**Solutions:**

#### Solution 1: Increase Memory Limit
```bash
# In php.ini or .htaccess
echo "php_value memory_limit 256M" >> ~/public_html/firmafrisor/.htaccess
```

#### Solution 2: Optimize Code
```bash
# Clear unnecessary caches
php artisan cache:clear
php artisan view:clear
php artisan route:clear

# Remove development dependencies
composer install --no-dev
```

## Security Issues

### 9. Unauthorized Access

**Symptoms:**
- Suspicious login attempts
- Unauthorized file modifications

**Solutions:**

#### Solution 1: Check File Integrity
```bash
# Check for unauthorized changes
find ~/firmafrisor_app -name "*.php" -mtime -1

# Verify core files haven't been modified
```

#### Solution 2: Update Passwords
```bash
# Change database passwords
# Update .env file
# Change cPanel password
# Update email passwords
```

#### Solution 3: Review Access Logs
```bash
# Check access logs (if available)
tail -100 ~/logs/access_log | grep "POST"

# Look for suspicious patterns
```

### 10. File Upload Issues

**Symptoms:**
- Cannot upload images
- File upload errors
- "File too large" messages

**Solutions:**

#### Solution 1: Check PHP Limits
```bash
# Check current limits
php -i | grep -E "(upload_max_filesize|post_max_size|max_file_uploads)"

# Increase limits in php.ini or .htaccess
echo "
php_value upload_max_filesize 10M
php_value post_max_size 20M
php_value max_file_uploads 20
" >> ~/public_html/firmafrisor/.htaccess
```

#### Solution 2: Check Directory Permissions
```bash
# Ensure upload directory exists and is writable
mkdir -p storage/app/public/uploads
chmod 755 storage/app/public/uploads

# Create symlink if missing
ln -sf ~/firmafrisor_app/storage/app/public ~/public_html/firmafrisor/storage
```

## Multi-tenant Issues

### 11. Tenant Database Problems

**Symptoms:**
- Tenant creation fails
- Cannot access tenant data
- Database migration errors

**Diagnostic Steps:**
```bash
# List tenants
php artisan tenants:list

# Check tenant databases
php artisan tenants:migrate-status

# Test tenant connection
php artisan tenants:run db:show
```

**Solutions:**

#### Solution 1: Recreate Tenant Database
```bash
# Delete and recreate tenant
php artisan tenants:delete tenant_id
php artisan tenants:create new_tenant

# Migrate tenant database
php artisan tenants:migrate
```

#### Solution 2: Fix Tenant Configuration
```bash
# Check tenant database configuration
cat .env | grep TENANT_DB_

# Ensure tenant database user has proper permissions
```

### 12. Domain Configuration Issues

**Symptoms:**
- Tenant domains not resolving
- SSL issues with subdomains

**Solutions:**

#### Solution 1: DNS Configuration
1. Add subdomain DNS records in cPanel
2. Point to correct document root
3. Verify propagation: `nslookup tenant.yourdomain.com`

#### Solution 2: SSL for Subdomains
1. Add subdomain to SSL certificate
2. Use wildcard SSL if available
3. Update .env with correct URLs

## Backup and Recovery

### 13. Backup Failures

**Symptoms:**
- Backup scripts failing
- Incomplete backups
- Corrupted backup files

**Solutions:**

#### Solution 1: Fix Backup Permissions
```bash
# Ensure backup directory is writable
mkdir -p ~/backups
chmod 755 ~/backups

# Test backup script
./deployment/scripts/backup.sh verify
```

#### Solution 2: Check Disk Space
```bash
# Check available space
df -h ~/

# Clean up old files if needed
find ~/backups -type f -mtime +30 -delete
```

### 14. Recovery Procedures

**Emergency Recovery Steps:**

#### Step 1: Assess Damage
```bash
# Check what's still working
php artisan health:check

# Check database connectivity
php artisan db:show

# Check file integrity
ls -la ~/firmafrisor_app/
```

#### Step 2: Restore from Backup
```bash
# List available backups
./deployment/scripts/rollback.sh list

# Perform emergency rollback
./deployment/scripts/rollback.sh emergency
```

#### Step 3: Verify Recovery
```bash
# Test application
curl -I https://yourdomain.com/firmafrisor

# Check database
php artisan migrate:status

# Verify permissions
./deployment/scripts/setup-permissions.sh check
```

## Getting Additional Help

### Log Collection for Support

```bash
# Collect all relevant logs
mkdir ~/debug_info
cp storage/logs/laravel.log ~/debug_info/
cp ~/public_html/firmafrisor/error_log ~/debug_info/ 2>/dev/null || true
php artisan about > ~/debug_info/system_info.txt
./deployment/scripts/setup-permissions.sh check > ~/debug_info/permissions.txt
tar -czf ~/debug_logs_$(date +%Y%m%d).tar.gz ~/debug_info/
```

### System Information Collection

```bash
# Create system report
php artisan about
php -v
mysql --version
df -h
free -m
```

### Contact Support

When contacting support, include:

1. **Error Description**: Detailed description of the issue
2. **Steps to Reproduce**: Exact steps that cause the problem
3. **Error Logs**: Relevant log entries
4. **System Information**: PHP version, hosting details
5. **Recent Changes**: Any recent modifications or updates

**Support Channels:**
- Email: support@firmafrisor.dk
- Include debug logs (created above)
- Provide access credentials if needed

## Prevention Tips

### Regular Maintenance

1. **Weekly Tasks:**
   ```bash
   # Run health check
   php artisan health:check

   # Check backups
   ./deployment/scripts/backup.sh status

   # Review error logs
   tail -50 storage/logs/laravel.log
   ```

2. **Monthly Tasks:**
   ```bash
   # Update dependencies
   composer update

   # Clean up old files
   php artisan app:cleanup

   # Security audit
   ./deployment/scripts/security-check.sh
   ```

3. **Monitor Key Metrics:**
   - Disk space usage
   - Database size
   - Error log growth
   - Backup success rate
   - Page load times

### Best Practices

1. **Always backup before changes**
2. **Test in staging environment**
3. **Monitor error logs regularly**
4. **Keep dependencies updated**
5. **Use version control**
6. **Document configuration changes**
7. **Regular security reviews**

---

**Note**: This troubleshooting guide covers the most common issues. For complex problems or hosting-specific issues, contact your hosting provider's support team.