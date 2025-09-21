# Firmafrisør Booking Platform - cPanel Installation Guide

## Overview

This guide provides step-by-step instructions for deploying the Firmafrisør booking platform on cPanel shared hosting environments. The deployment is optimized for small businesses and salon owners who need a reliable, easy-to-manage booking system.

## Prerequisites

### Server Requirements

- **PHP 8.2 or higher** with required extensions
- **MySQL 8.0 or MariaDB 10.3+**
- **Minimum 512MB RAM** (1GB+ recommended)
- **50MB+ disk space** for application
- **SSL certificate** (Let's Encrypt or purchased)
- **Email account** for notifications

### Required PHP Extensions

```
- BCMath
- Ctype
- DOM
- Fileinfo
- JSON
- Mbstring
- OpenSSL
- PDO
- PDO_MySQL
- Tokenizer
- XML
- cURL
- GD or Imagick
- Zip
```

### cPanel Access Requirements

- **File Manager** or **FTP access**
- **MySQL Database** creation permissions
- **Cron Jobs** management access
- **Email Accounts** creation
- **Subdomain/Domain** management

## Installation Steps

### Step 1: Prepare Your cPanel Environment

#### 1.1 Create Database

1. Log into your cPanel
2. Go to **MySQL Databases**
3. Create a new database: `firmafrisor_db`
4. Create a database user with strong password
5. Grant ALL privileges to the user for the database
6. Note down:
   - Database name
   - Username
   - Password
   - Host (usually `localhost`)

#### 1.2 Create Email Account

1. Go to **Email Accounts** in cPanel
2. Create: `noreply@yourdomain.com`
3. Set a strong password
4. Configure SMTP settings:
   - Server: `mail.yourdomain.com`
   - Port: `587` (TLS) or `465` (SSL)
   - Authentication: Required

#### 1.3 Setup Subdomain (Optional)

1. Go to **Subdomains** in cPanel
2. Create subdomain: `booking.yourdomain.com`
3. Set document root to: `public_html/firmafrisor`

### Step 2: Upload Application Files

#### 2.1 Download Application

1. Download the latest release from your provided source
2. Extract the files locally
3. Verify all files are present

#### 2.2 Upload via File Manager

1. Open cPanel **File Manager**
2. Navigate to your home directory
3. Upload the complete application archive
4. Extract files to home directory

**OR** Use FTP client:

```bash
# Connect to your hosting via FTP
# Upload all files to /home/username/
```

#### 2.3 Upload Using Deployment Script

```bash
# If you have SSH access, use the deployment script
cd /path/to/local/firmafrisor
./deployment/scripts/deploy.sh
```

### Step 3: Run Automated Installation

#### 3.1 Execute Deployment Script

```bash
# SSH into your hosting account
cd ~/
chmod +x firmafrisor_app/deployment/scripts/deploy.sh
./firmafrisor_app/deployment/scripts/deploy.sh
```

If SSH is not available, follow manual steps below.

#### 3.2 Manual Installation Steps

1. **Create Directory Structure**:
   ```bash
   mkdir -p ~/firmafrisor_app
   mkdir -p ~/public_html/firmafrisor
   ```

2. **Extract Application**:
   - Extract uploaded files to `~/firmafrisor_app/`
   - Move `public/*` files to `~/public_html/firmafrisor/`

3. **Set File Permissions**:
   ```bash
   find ~/firmafrisor_app -type f -exec chmod 644 {} \;
   find ~/firmafrisor_app -type d -exec chmod 755 {} \;
   chmod -R 755 ~/firmafrisor_app/storage
   chmod -R 755 ~/firmafrisor_app/bootstrap/cache
   ```

### Step 4: Configure Environment

#### 4.1 Setup Environment File

1. Copy environment template:
   ```bash
   cd ~/firmafrisor_app
   cp deployment/config/.env.cpanel .env
   ```

2. Edit `.env` file with your settings:
   ```bash
   nano .env
   ```

#### 4.2 Essential Configuration

Update these critical settings in `.env`:

```env
# Application
APP_NAME="Your Salon Name"
APP_URL=https://yourdomain.com/firmafrisor
APP_KEY=base64:GENERATE_NEW_KEY

# Database
DB_HOST=localhost
DB_DATABASE=your_database_name
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password

# Email
MAIL_HOST=mail.yourdomain.com
MAIL_USERNAME=noreply@yourdomain.com
MAIL_PASSWORD=your_email_password
MAIL_FROM_ADDRESS=noreply@yourdomain.com

# Domain Configuration
TENANCY_DOMAIN_SUFFIX=.yourdomain.com
CENTRAL_DOMAIN=yourdomain.com
```

#### 4.3 Generate Application Key

```bash
cd ~/firmafrisor_app
php artisan key:generate
```

### Step 5: Database Setup

#### 5.1 Run Migrations

```bash
cd ~/firmafrisor_app
./deployment/scripts/migrate.sh fresh
```

**OR** manually:

```bash
php artisan migrate:fresh --force
php artisan db:seed --force
```

#### 5.2 Verify Database

```bash
php artisan db:show
php artisan migrate:status
```

### Step 6: Setup File Permissions

#### 6.1 Run Permission Script

```bash
./deployment/scripts/setup-permissions.sh setup
```

#### 6.2 Manual Permission Setup

```bash
# Application permissions
find ~/firmafrisor_app -type f -exec chmod 644 {} \;
find ~/firmafrisor_app -type d -exec chmod 755 {} \;

# Storage permissions
chmod -R 755 ~/firmafrisor_app/storage
chmod -R 755 ~/firmafrisor_app/bootstrap/cache

# Public permissions
find ~/public_html/firmafrisor -type f -exec chmod 644 {} \;
find ~/public_html/firmafrisor -type d -exec chmod 755 {} \;

# Secure sensitive files
chmod 600 ~/firmafrisor_app/.env
```

### Step 7: Configure Web Server

#### 7.1 Update index.php

The deployment script should have created the correct `index.php` file. Verify it points to:

```php
require __DIR__.'/../../firmafrisor_app/vendor/autoload.php';
$app = require_once __DIR__.'/../../firmafrisor_app/bootstrap/app.php';
```

#### 7.2 Verify .htaccess

Ensure `.htaccess` exists in `~/public_html/firmafrisor/`:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
```

### Step 8: Setup Cron Jobs

#### 8.1 Access Cron Jobs

1. Go to cPanel **Cron Jobs**
2. Set email for cron output (or leave blank)

#### 8.2 Add Essential Cron Jobs

**Queue Processing** (Every minute):
```bash
* * * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan queue:work --stop-when-empty >/dev/null 2>&1
```

**Send Reminders** (Every 5 minutes):
```bash
*/5 * * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan bookings:send-reminders >/dev/null 2>&1
```

**Daily Maintenance** (2 AM daily):
```bash
0 2 * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
```

**Weekly Backup** (Sunday 1 AM):
```bash
0 1 * * 0 /home/username/firmafrisor_app/deployment/scripts/backup.sh full --weekly >/dev/null 2>&1
```

#### 8.3 Import Full Cron Configuration

Copy cron jobs from: `deployment/cron/cpanel-crontab.txt`

### Step 9: Build and Deploy Assets

#### 9.1 Install Dependencies

```bash
cd ~/firmafrisor_app
composer install --no-dev --optimize-autoloader
```

#### 9.2 Build Frontend Assets

```bash
# If Node.js is available
npm ci
npm run build

# OR use the build script
./deployment/scripts/build-assets.sh optimize
```

### Step 10: SSL Configuration

#### 10.1 Install SSL Certificate

1. Go to cPanel **SSL/TLS**
2. Use **Let's Encrypt** or upload your certificate
3. Force HTTPS redirect
4. Verify SSL is working: `https://yourdomain.com/firmafrisor`

#### 10.2 Update Configuration

```env
# In .env file
APP_URL=https://yourdomain.com/firmafrisor
FORCE_HTTPS=true
SECURE_COOKIES=true
```

### Step 11: Create First Tenant

#### 11.1 Access Application

Visit: `https://yourdomain.com/firmafrisor`

#### 11.2 Create Admin Account

1. Click "Register New Salon"
2. Fill in salon details
3. Complete email verification
4. Setup initial services and staff

### Step 12: Final Testing

#### 12.1 Test Core Functions

- [ ] User registration and login
- [ ] Tenant creation
- [ ] Service management
- [ ] Booking creation
- [ ] Email notifications
- [ ] File uploads
- [ ] Database connectivity

#### 12.2 Performance Testing

```bash
# Check application health
cd ~/firmafrisor_app
php artisan health:check

# Test database performance
php artisan db:monitor

# Check file permissions
./deployment/scripts/setup-permissions.sh check
```

## Post-Installation Tasks

### Security Hardening

1. **Change Default Passwords**:
   - Database user password
   - Email account passwords
   - Application admin passwords

2. **Setup Backup Verification**:
   ```bash
   ./deployment/scripts/backup.sh verify
   ```

3. **Enable Security Headers**:
   - Review `.htaccess` security settings
   - Test security headers

4. **Monitor Error Logs**:
   ```bash
   tail -f ~/firmafrisor_app/storage/logs/laravel.log
   ```

### Performance Optimization

1. **Enable OPcache**:
   - Use PHP Selector in cPanel
   - Enable OPcache extension

2. **Configure Caching**:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

3. **Optimize Database**:
   ```bash
   php artisan db:optimize
   ```

### Monitoring Setup

1. **Setup Log Monitoring**:
   - Monitor error logs daily
   - Setup log rotation

2. **Database Monitoring**:
   - Monitor database size
   - Check performance metrics

3. **Backup Verification**:
   - Test backup restoration
   - Verify backup integrity

## Maintenance Schedule

### Daily Tasks

- Monitor error logs
- Check application health
- Verify cron job execution

### Weekly Tasks

- Review backup status
- Check disk space usage
- Update security settings

### Monthly Tasks

- Review performance metrics
- Update dependencies
- Security audit

## Troubleshooting

### Common Issues

#### Database Connection Failed

1. Verify database credentials in `.env`
2. Check database exists and user has permissions
3. Test connection: `php artisan db:show`

#### File Permission Issues

1. Run permission script: `./deployment/scripts/setup-permissions.sh fix`
2. Check storage directory permissions
3. Verify ownership settings

#### Cron Jobs Not Running

1. Check cron job syntax in cPanel
2. Verify PHP path: `which php`
3. Test manually: `cd ~/firmafrisor_app && php artisan schedule:run`

#### Email Not Sending

1. Verify SMTP settings in `.env`
2. Test email configuration
3. Check hosting provider email limits

#### 500 Internal Server Error

1. Check error logs: `tail ~/firmafrisor_app/storage/logs/laravel.log`
2. Verify file permissions
3. Check PHP version and extensions

### Getting Help

1. **Check Error Logs**:
   ```bash
   tail -f ~/firmafrisor_app/storage/logs/laravel.log
   tail -f ~/public_html/firmafrisor/error_log
   ```

2. **Run Diagnostics**:
   ```bash
   php artisan health:check
   ./deployment/scripts/setup-permissions.sh check
   ```

3. **Contact Support**:
   - Include error logs
   - Provide steps to reproduce
   - Include environment details

## Updates and Maintenance

### Application Updates

1. **Backup Current Installation**:
   ```bash
   ./deployment/scripts/backup.sh full
   ```

2. **Download New Version**:
   - Upload new files to temporary directory
   - Compare changes

3. **Deploy Update**:
   ```bash
   ./deployment/scripts/deploy.sh
   ./deployment/scripts/migrate.sh migrate
   ```

4. **Verify Update**:
   ```bash
   php artisan --version
   ./deployment/scripts/setup-permissions.sh check
   ```

### Emergency Rollback

```bash
# Emergency rollback to previous version
./deployment/scripts/rollback.sh emergency
```

## Support Resources

- **Installation Video**: [Link to video guide]
- **FAQ**: [Link to frequently asked questions]
- **Support Email**: support@firmafrisor.dk
- **Documentation**: [Link to full documentation]

---

**Note**: Replace `username`, `yourdomain.com`, and database credentials with your actual values throughout this guide.