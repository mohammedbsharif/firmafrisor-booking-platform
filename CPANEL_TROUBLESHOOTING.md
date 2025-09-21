# 🚨 cPanel Deployment - Emergency Troubleshooting Guide

> **Quick fixes for the most common deployment issues**

---

## **❌ 500 Internal Server Error**

### **🔍 Immediate Checks:**
1. **File Permissions:**
   ```
   /firmafrisor_app/storage/ → 777 (recursive)
   /firmafrisor_app/bootstrap/cache/ → 777
   /firmafrisor_app/.env → 600
   ```

2. **View Error Details:**
   - Create `/public_html/booking/debug.php`:
   ```php
   <?php
   ini_set('display_errors', 1);
   error_reporting(E_ALL);
   require __DIR__.'/../firmafrisor_app/vendor/autoload.php';
   ```
   - Visit: `https://booking.yourdomain.com/debug.php`
   - **DELETE debug.php when done!**

3. **Check Error Logs:**
   - cPanel → **Error Logs**
   - `/firmafrisor_app/storage/logs/laravel.log`

### **✅ Common Fixes:**
- **Missing APP_KEY:** Run `php artisan key:generate`
- **Wrong paths in index.php:** Verify `../firmafrisor_app/` path
- **Missing .env:** Copy from `.env.example`

---

## **🗄️ Database Connection Failed**

### **🔍 Check These:**
1. **Database name format:** `cpanel_username_database_name`
2. **User has ALL privileges** on the database
3. **Password is correct** (no special characters issues)

### **🧪 Test Connection:**
Create `/public_html/booking/dbtest.php`:
```php
<?php
$host = 'localhost';
$username = 'your_cpanel_username_database_user';
$password = 'your_password';
$database = 'your_cpanel_username_database_name';

$connection = mysqli_connect($host, $username, $password, $database);
if (!$connection) {
    die('❌ Connection failed: ' . mysqli_connect_error());
}
echo '✅ Database connected successfully!';
mysqli_close($connection);
?>
```

**Visit:** `https://booking.yourdomain.com/dbtest.php`
**DELETE when done!**

---

## **📧 Emails Not Sending**

### **🔍 Check SMTP Settings:**
```env
MAIL_HOST=mail.yourdomain.com
MAIL_PORT=587
MAIL_USERNAME=noreply@yourdomain.com
MAIL_PASSWORD=your_email_password
MAIL_ENCRYPTION=tls
```

### **🧪 Test Email:**
Create `/public_html/booking/emailtest.php`:
```php
<?php
$to = 'your-test-email@gmail.com';
$subject = 'Test Email';
$message = 'Testing email from server';
$headers = 'From: noreply@yourdomain.com';

if (mail($to, $subject, $message, $headers)) {
    echo '✅ Email sent successfully!';
} else {
    echo '❌ Email failed to send';
}
?>
```

### **✅ Common Issues:**
- **Wrong port:** Try `465` with `ssl` instead of `587` with `tls`
- **Email limits:** Check with hosting provider
- **Authentication:** Verify email account exists and password is correct

---

## **⏰ Cron Jobs Not Working**

### **🔍 Find Correct PHP Path:**
Create `/public_html/booking/phppath.php`:
```php
<?php
echo 'PHP Path: ' . PHP_BINARY . "\n";
echo 'PHP Version: ' . PHP_VERSION . "\n";
?>
```

### **✅ Update Cron Jobs:**
Replace `/usr/local/bin/php` with the correct path:

```bash
# Queue Processing (Every minute)
* * * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan queue:work --stop-when-empty

# Send Reminders (Every 5 minutes)
*/5 * * * * cd /home/username/firmafrisor_app && /usr/local/bin/php artisan bookings:send-reminders
```

### **🧪 Test Manually:**
If you have SSH:
```bash
cd /home/username/firmafrisor_app
/usr/local/bin/php artisan schedule:run
```

---

## **🚫 Application Key Error**

### **🔧 Generate New Key:**

**With SSH:**
```bash
cd /home/username/firmafrisor_app
php artisan key:generate
```

**Without SSH:** Create `/public_html/booking/keygen.php`:
```php
<?php
$key = 'base64:' . base64_encode(random_bytes(32));
echo "Add this to your .env file:\n";
echo "APP_KEY=$key\n";
?>
```

1. Visit: `https://booking.yourdomain.com/keygen.php`
2. Copy the key to your `.env` file
3. **DELETE keygen.php**

---

## **🔐 SSL Certificate Issues**

### **🔍 Check SSL Status:**
- Visit: https://www.ssllabs.com/ssltest/
- Test your domain: `booking.yourdomain.com`

### **✅ Force HTTPS:**
Add to `/public_html/booking/.htaccess`:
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

## **📁 File Permission Issues**

### **🔧 Quick Fix Script:**
Create `/public_html/booking/fixperms.php`:
```php
<?php
$appDir = realpath(__DIR__ . '/../firmafrisor_app');

echo "Fixing permissions for: $appDir\n";

// Fix storage
exec("find $appDir/storage -type d -exec chmod 777 {} +");
exec("find $appDir/storage -type f -exec chmod 666 {} +");

// Fix bootstrap/cache
exec("chmod -R 777 $appDir/bootstrap/cache");

// Fix .env
exec("chmod 600 $appDir/.env");

echo "✅ Permissions fixed!\n";
?>
```

**Visit once, then DELETE immediately!**

---

## **📞 Emergency Reset**

### **🆘 Complete Reset (Last Resort):**

1. **Backup Database:**
   - cPanel → **phpMyAdmin** → Export your database

2. **Fresh Installation:**
   ```bash
   # Delete everything
   rm -rf /home/username/firmafrisor_app
   rm -rf /home/username/public_html/booking

   # Re-upload and follow deployment guide again
   ```

3. **Restore Database:**
   - Import your backup via phpMyAdmin

---

## **📞 Getting Help**

### **Before Contacting Support:**
1. **Check these logs:**
   - cPanel Error Logs
   - `/firmafrisor_app/storage/logs/laravel.log`

2. **Include this info:**
   - Hosting provider name
   - PHP version (`php -v`)
   - Exact error message
   - Steps that led to the error

### **Emergency Contacts:**
- **Hosting Support:** `_____________________`
- **GitHub Issues:** https://github.com/mohammedbsharif/firmafrisor-booking-platform/issues

---

## **✅ Post-Fix Checklist**

After fixing any issue:
- [ ] Test main page loads
- [ ] Test booking flow
- [ ] Test admin login
- [ ] Test email sending
- [ ] Check cron jobs status
- [ ] Verify SSL certificate
- [ ] **DELETE all debug/test files!**

---

*🚨 **Security Warning:** Always delete temporary debug files after use! They can expose sensitive information.*