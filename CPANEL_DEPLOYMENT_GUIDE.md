# 🚀 Firmafrisør Booking Platform - Complete cPanel Deployment Guide

> **Quick Deploy Time: 30-45 minutes** | **Difficulty: Beginner-Friendly** | **Support: Full Documentation**

## 📋 **Pre-Deployment Checklist**

Before starting, ensure you have:

- [ ] **cPanel hosting account** with PHP 8.2+
- [ ] **Domain or subdomain** ready (e.g., `booking.yoursalon.dk`)
- [ ] **MySQL database** creation permissions
- [ ] **Email account** for notifications
- [ ] **SSL certificate** (Let's Encrypt recommended)
- [ ] **FTP/File Manager** access
- [ ] **Your salon details** (name, contact info, services)

---

## 🏗️ **Phase 1: Hosting Environment Setup (10 minutes)**

### **Step 1.1: Create MySQL Database**

1. **Login to cPanel** → Go to **"MySQL Databases"**

2. **Create Database:**
   ```
   Database Name: firmafrisor_main
   ```

3. **Create Database User:**
   ```
   Username: firmafrisor_user
   Password: [xivdij-xywpaz-9wubVe]
   ```

4. **Grant Privileges:**
   - Select your user and database
   - Grant **ALL PRIVILEGES**
   - Click **"Make Changes"**

5. **Note Down Credentials:**
   ```
   Database Host: localhost
   Database Name: dressdes_Firmafrisor_main
   Username: dressdes_firmafrisor_user
   Password: xivdij-xywpaz-9wubVe
   ```

### **Step 1.2: Setup Email Account**

1. **Go to cPanel** → **"Email Accounts"**

2. **Create Account:**
   ```
   Email: noreply@yourdomain.com
   Password: [fiqmaw-7tijvu-jiXpyh]
   Mailbox Quota: 250 MB
   ```

3. **Get SMTP Settings:**
   - **Server:** `mail.yourdomain.com`
   - **Port:** `587` (TLS) or `465` (SSL)
   - **Authentication:** Yes

### **Step 1.3: Setup Domain/Subdomain**

**Option A - Main Domain:**
- Use your main domain: `yourdomain.com`
- Files go to: `public_html/`

**Option B - Subdomain (Recommended):**
1. Go to **"Subdomains"** in cPanel
2. Create subdomain: `booking`
3. Domain: `booking.yourdomain.com`
4. Document Root: `public_html/booking`

---

## 📥 **Phase 2: Download & Upload Files (10 minutes)**

### **Step 2.1: Download Application**

1. **Download from GitHub:**
   ```bash
   # On your computer
   git clone https://github.com/mohammedbsharif/firmafrisor-booking-platform.git
   cd firmafrisor-booking-platform
   zip -r firmafrisor-app.zip . -x "*.git*" "node_modules/*" "*.DS_Store"
   ```

2. **Or download ZIP:**
   - Go to: https://github.com/mohammedbsharif/firmafrisor-booking-platform
   - Click **"Code"** → **"Download ZIP"**

### **Step 2.2: Upload to cPanel**

**Using File Manager (Recommended):**

1. **Open cPanel File Manager**
2. **Navigate to your home directory** (not public_html)
3. **Click "Upload"** → Select your `firmafrisor-app.zip`
4. **Wait for upload** → Click **"Extract"**
5. **Rename extracted folder** to `firmafrisor_app`

**File Structure Should Look Like:**
```
/home/username/
├── firmafrisor_app/          # Main application
│   ├── app/
│   ├── config/
│   ├── database/
│   ├── deployment/
│   └── ...
└── public_html/
    └── booking/              # Web accessible files (will be created)
```

---

## ⚙️ **Phase 3: Application Configuration (10 minutes)**

### **Step 3.1: Setup Environment File**

1. **In File Manager, go to:** `/home/username/firmafrisor_app/`

2. **Copy environment template:**
   - Find `deployment/config/.env.cpanel`
   - **Copy** this file
   - **Paste** in main directory as `.env`

3. **Edit the .env file** (click to edit):

```env
# ==============================================
# BASIC SETTINGS - UPDATE THESE FIRST
# ==============================================

APP_NAME="Your Salon Name"
APP_URL=https://booking.yourdomain.com
APP_ENV=production
APP_DEBUG=false

# ==============================================
# DATABASE SETTINGS - FROM STEP 1.1
# ==============================================

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_cpanel_username_firmafrisor_main
DB_USERNAME=your_cpanel_username_firmafrisor_user
DB_PASSWORD=your_database_password

# ==============================================
# EMAIL SETTINGS - FROM STEP 1.2
# ==============================================

MAIL_MAILER=smtp
MAIL_HOST=mail.yourdomain.com
MAIL_PORT=587
MAIL_USERNAME=noreply@yourdomain.com
MAIL_PASSWORD=your_email_password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@yourdomain.com
MAIL_FROM_NAME="${APP_NAME}"

# ==============================================
# DOMAIN CONFIGURATION
# ==============================================

TENANCY_DOMAIN_SUFFIX=.yourdomain.com
CENTRAL_DOMAIN=booking.yourdomain.com

# ==============================================
# SECURITY SETTINGS - LEAVE AS IS
# ==============================================

SESSION_DRIVER=file
CACHE_DRIVER=file
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

FORCE_HTTPS=true
SECURE_COOKIES=true
SESSION_SECURE_COOKIE=true
```

### **Step 3.2: Setup Public Directory**

1. **Create public directory:**
   - Go to `/home/username/public_html/booking/` (or your main domain folder)

2. **Copy public files:**
   - From `/home/username/firmafrisor_app/public/`
   - Copy **ALL files** to your web directory

3. **Edit index.php** in your web directory:
   ```php
   <?php
   // Update paths to point to your app directory
   require __DIR__.'/../firmafrisor_app/vendor/autoload.php';
   $app = require_once __DIR__.'/../firmafrisor_app/bootstrap/app.php';

   $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
   $response = $kernel->handle(
       $request = Illuminate\Http\Request::capture()
   );
   $response->send();
   $kernel->terminate($request, $response);
   ```

---

## 🗄️ **Phase 4: Database & Application Setup (10 minutes)**

### **Step 4.1: Install Dependencies (Via SSH if available)**

**If you have SSH access:**
```bash
# SSH into your hosting
ssh username@yourserver.com

# Navigate to app directory
cd ~/firmafrisor_app

# Install PHP dependencies
composer install --no-dev --optimize-autoloader

# Generate application key
php artisan key:generate

# Run database migrations
php artisan migrate --force

# Cache configuration
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

**If NO SSH access:**
- The app includes pre-built dependencies
- You'll need to manually run migrations via a web interface

### **Step 4.2: Setup File Permissions**

**In File Manager, set permissions:**

1. **Application directory:** `755`
   ```
   /home/username/firmafrisor_app/ → 755
   ```

2. **Storage directory:** `777` (recursive)
   ```
   /home/username/firmafrisor_app/storage/ → 777 (and all subdirectories)
   ```

3. **Bootstrap cache:** `777`
   ```
   /home/username/firmafrisor_app/bootstrap/cache/ → 777
   ```

4. **Environment file:** `600`
   ```
   /home/username/firmafrisor_app/.env → 600
   ```

### **Step 4.3: Generate Application Key (Web Method)**

**If no SSH, create a temporary web script:**

1. **Create file:** `/home/username/public_html/booking/setup.php`
2. **Add this content:**
   ```php
   <?php
   require __DIR__.'/../firmafrisor_app/vendor/autoload.php';

   echo "<h1>Firmafrisør Setup</h1>";

   // Generate key
   if (isset($_GET['key'])) {
       $key = 'base64:' . base64_encode(random_bytes(32));
       echo "<p><strong>Generated Key:</strong><br><code>APP_KEY=$key</code></p>";
       echo "<p>Copy this to your .env file and reload this page with ?migrate=1</p>";
   }

   // Run migrations
   if (isset($_GET['migrate'])) {
       chdir(__DIR__.'/../firmafrisor_app');
       echo "<pre>";
       system('php artisan migrate --force 2>&1');
       echo "</pre>";
   }

   echo '<p><a href="?key=1">Generate Key</a> | <a href="?migrate=1">Run Migrations</a></p>';
   ?>
   ```

3. **Visit:** `https://booking.yourdomain.com/setup.php`
4. **Generate key** → Copy to `.env` file
5. **Run migrations**
6. **DELETE the setup.php file** when done!

---

## ⏰ **Phase 5: Cron Jobs Setup (5 minutes)**

### **Step 5.1: Setup Essential Cron Jobs**

1. **Go to cPanel** → **"Cron Jobs"**

2. **Add these cron jobs** (replace `/home/username/` with your actual path):

**Queue Processing (Every minute):**
```bash
* * * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan queue:work --stop-when-empty >/dev/null 2>&1
```

**Send Booking Reminders (Every 5 minutes):**
```bash
*/5 * * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan bookings:send-reminders >/dev/null 2>&1
```

**Daily Maintenance (2 AM daily):**
```bash
0 2 * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
```

**Weekly Cleanup (Sunday 3 AM):**
```bash
0 3 * * 0 cd /home/username/firmafrisor_app && /usr/local/bin/php artisan cleanup:expired-bookings >/dev/null 2>&1
```

### **Step 5.2: Find Correct PHP Path**

**If cron jobs fail, find the correct PHP path:**
1. **Create test file:** `/home/username/public_html/booking/phpinfo.php`
2. **Content:** `<?php phpinfo(); ?>`
3. **Visit:** `https://booking.yourdomain.com/phpinfo.php`
4. **Look for:** Path to PHP binary (usually `/usr/local/bin/php` or `/usr/bin/php`)
5. **Delete phpinfo.php** when done
6. **Update cron jobs** with correct path

---

## 🔒 **Phase 6: SSL & Security (5 minutes)**

### **Step 6.1: Install SSL Certificate**

1. **Go to cPanel** → **"SSL/TLS"**
2. **Use Let's Encrypt** (free and automatic)
3. **Or upload** your purchased certificate
4. **Enable "Force HTTPS Redirect"**

### **Step 6.2: Verify Security**

1. **Test SSL:** https://www.ssllabs.com/ssltest/
2. **Check .htaccess** in your web directory:
   ```apache
   RewriteEngine On

   # Force HTTPS
   RewriteCond %{HTTPS} off
   RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

   # Laravel Routing
   RewriteCond %{REQUEST_FILENAME} !-d
   RewriteCond %{REQUEST_FILENAME} !-f
   RewriteRule ^ index.php [L]
   ```

---

## ✅ **Phase 7: Testing & Launch**

### **Step 7.1: Initial Testing**

**Visit your application:** `https://booking.yourdomain.com`

**You should see:**
- [ ] Welcome page loads without errors
- [ ] SSL certificate is valid (green lock)
- [ ] No 500/404 errors in browser console

### **Step 7.2: Create First Salon**

1. **Click "Register New Salon"**
2. **Fill salon details:**
   ```
   Salon Name: Your Salon Name
   Email: your-email@domain.com
   Phone: +45 12 34 56 78
   City: Your City
   ```
3. **Complete registration**
4. **Verify email** (check spam folder)
5. **Login to admin panel**

### **Step 7.3: Configure Salon**

**In your admin panel:**

1. **Add Services:**
   - Klipning (350 kr, 45 min)
   - Farvning (650 kr, 120 min)
   - Highlights (850 kr, 150 min)

2. **Add Staff:**
   - Name, specialties, working hours

3. **Set Availability:**
   - Opening hours
   - Break times
   - Blocked dates

4. **Test Booking:**
   - Go to your public booking URL
   - Make a test booking
   - Verify email notifications

---

## 🔧 **Troubleshooting Common Issues**

### **🚨 500 Internal Server Error**

**Check these first:**
1. **Verify file permissions** (storage and cache directories)
2. **Check error logs:** `cPanel → Error Logs`
3. **Verify .env file** has correct database credentials
4. **Check PHP version** is 8.2+

**Quick Fix:**
```php
// Create debug.php in your web directory
<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require __DIR__.'/../firmafrisor_app/vendor/autoload.php';
$app = require __DIR__.'/../firmafrisor_app/bootstrap/app.php';
// This will show actual error messages
```

### **🔗 Database Connection Error**

1. **Double-check .env credentials**
2. **Verify database user has permissions**
3. **Test connection:**
   ```php
   <?php
   $connection = mysqli_connect('localhost', 'username', 'password', 'database');
   if (!$connection) {
       die('Connection failed: ' . mysqli_connect_error());
   }
   echo 'Connected successfully';
   ?>
   ```

### **📧 Email Not Sending**

1. **Verify SMTP settings** in .env
2. **Check hosting email limits**
3. **Test email manually:**
   ```php
   <?php
   require 'vendor/autoload.php';
   // Test email sending
   mail('test@example.com', 'Test', 'Testing email from server');
   echo 'Email test sent';
   ?>
   ```

### **⏰ Cron Jobs Not Running**

1. **Check cron job syntax** in cPanel
2. **Verify PHP path:** `/usr/local/bin/php` vs `/usr/bin/php`
3. **Test manually:**
   ```bash
   cd /home/username/firmafrisor_app
   /usr/local/bin/php artisan schedule:run
   ```

---

## 📊 **Performance Optimization**

### **After Successful Deployment:**

1. **Enable OPcache:**
   - Use **PHP Selector** in cPanel
   - Enable **OPcache** extension

2. **Setup Caching:**
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

3. **Monitor Performance:**
   - Check **CPU usage** in cPanel
   - Monitor **database size**
   - Setup **backup schedule**

---

## 📞 **Support & Resources**

### **Getting Help:**

- **Documentation:** All files in `/deployment/docs/`
- **Error Logs:** `/home/username/firmafrisor_app/storage/logs/laravel.log`
- **GitHub Issues:** https://github.com/mohammedbsharif/firmafrisor-booking-platform/issues

### **Important Files to Keep:**

- [ ] Database credentials (username/password)
- [ ] Email SMTP settings
- [ ] Application .env file
- [ ] SSL certificate details
- [ ] cPanel login credentials

---

## 🎉 **Deployment Complete!**

**Your Firmafrisør Booking Platform is now live!**

- **Admin Panel:** `https://booking.yourdomain.com/admin`
- **Customer Booking:** `https://yourdomain.com` (will redirect to tenant)
- **Documentation:** Available in your installation

**Next Steps:**
1. **Customize branding** and colors
2. **Add your services** and pricing
3. **Train staff** on the admin panel
4. **Promote online booking** to customers
5. **Monitor and optimize** performance

---

*🚀 **Total Deployment Time: 30-45 minutes** | Built for Danish hair salons with love ❤️*
