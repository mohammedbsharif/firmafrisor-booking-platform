# 📋 Firmafrisør - Quick Deployment Checklist

> **⏱️ 30-45 minutes** | Print this and check off as you go!

## **☑️ PHASE 1: HOSTING SETUP (10 min)**

### MySQL Database
- [ ] Created database: `firmafrisor_main`
- [ ] Created user with strong password
- [ ] Granted ALL privileges
- [ ] **SAVED credentials** → Database: `_____________________` User: `_____________________` Password: `_____________________`

### Email Account
- [ ] Created email: `noreply@yourdomain.com`
- [ ] **SAVED password** → `_____________________`
- [ ] Noted SMTP settings → Server: `mail.yourdomain.com` Port: `587`

### Domain Setup
- [ ] **Main domain:** `yourdomain.com` OR **Subdomain:** `booking.yourdomain.com`
- [ ] **Document root configured** → `public_html/` or `public_html/booking/`

---

## **☑️ PHASE 2: FILE UPLOAD (10 min)**

### Download & Upload
- [ ] Downloaded from GitHub: `https://github.com/mohammedbsharif/firmafrisor-booking-platform`
- [ ] Uploaded ZIP to cPanel File Manager
- [ ] Extracted to home directory
- [ ] Renamed folder to: `firmafrisor_app`

### File Structure Check
- [ ] `/home/username/firmafrisor_app/` ✓ (main app)
- [ ] `/home/username/public_html/booking/` ✓ (web files - will create)

---

## **☑️ PHASE 3: CONFIGURATION (10 min)**

### Environment File
- [ ] Copied `.env.cpanel` to `.env`
- [ ] Updated `APP_NAME` → `Your Salon Name`
- [ ] Updated `APP_URL` → `https://booking.yourdomain.com`
- [ ] Updated **DATABASE** settings from Phase 1
- [ ] Updated **EMAIL** settings from Phase 1
- [ ] Updated `TENANCY_DOMAIN_SUFFIX` → `.yourdomain.com`

### Public Directory
- [ ] Created web directory: `/public_html/booking/`
- [ ] Copied ALL files from `/firmafrisor_app/public/`
- [ ] Edited `index.php` with correct paths

---

## **☑️ PHASE 4: DATABASE SETUP (10 min)**

### With SSH Access
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `php artisan key:generate`
- [ ] `php artisan migrate --force`
- [ ] `php artisan config:cache`

### Without SSH (Web Setup)
- [ ] Created `setup.php` in web directory
- [ ] Generated application key
- [ ] Updated `.env` with new key
- [ ] Ran migrations via web interface
- [ ] **DELETED setup.php** 🚨

### File Permissions
- [ ] Application directory: `755`
- [ ] Storage directory: `777` (recursive)
- [ ] Bootstrap cache: `777`
- [ ] .env file: `600`

---

## **☑️ PHASE 5: CRON JOBS (5 min)**

### Essential Cron Jobs Added
- [ ] **Queue processing:** `* * * * *` (every minute)
- [ ] **Send reminders:** `*/5 * * * *` (every 5 minutes)
- [ ] **Daily maintenance:** `0 2 * * *` (2 AM daily)
- [ ] **Weekly cleanup:** `0 3 * * 0` (Sunday 3 AM)

### PHP Path Verified
- [ ] Correct PHP path: `/usr/local/bin/php` or `/usr/bin/php`
- [ ] **Path used:** `_____________________`

---

## **☑️ PHASE 6: SSL & SECURITY (5 min)**

### SSL Certificate
- [ ] Installed SSL (Let's Encrypt or purchased)
- [ ] Enabled "Force HTTPS Redirect"
- [ ] **SSL Grade:** `_____________________` (test at ssllabs.com)

### Security Check
- [ ] `.htaccess` configured for HTTPS redirect
- [ ] Laravel routing working
- [ ] No sensitive files accessible

---

## **☑️ PHASE 7: TESTING & LAUNCH (5 min)**

### Initial Testing
- [ ] **Site loads:** `https://booking.yourdomain.com` ✓
- [ ] SSL certificate valid (green lock)
- [ ] No 500/404 errors

### First Salon Setup
- [ ] Registered first salon
- [ ] **Admin email:** `_____________________`
- [ ] **Admin password:** `_____________________`
- [ ] Email verification completed

### Basic Configuration
- [ ] Added 3+ services with pricing
- [ ] Added staff members
- [ ] Set working hours and availability
- [ ] **Test booking completed** ✓

---

## **🚨 QUICK TROUBLESHOOTING**

### 500 Error?
- [ ] Check file permissions (storage = 777)
- [ ] Verify .env database credentials
- [ ] Check cPanel Error Logs

### Database Error?
- [ ] Double-check database name format: `cpanel_username_database_name`
- [ ] Verify user has ALL privileges
- [ ] Test connection manually

### Email Not Working?
- [ ] Verify SMTP settings in .env
- [ ] Check hosting email limits
- [ ] Test email account login manually

### Cron Jobs Not Running?
- [ ] Check PHP path in cron command
- [ ] Verify cron syntax (spaces matter!)
- [ ] Test command manually via SSH/Terminal

---

## **📞 EMERGENCY CONTACTS**

**Hosting Support:** `_____________________`
**Domain Registrar:** `_____________________`
**Your Notes:** `_____________________`

---

## **✅ DEPLOYMENT COMPLETE!**

**🎉 Congratulations! Your booking platform is live!**

**Admin Access:** `https://booking.yourdomain.com/admin`
**Customer Booking:** `https://booking.yourdomain.com`

**Next Steps:**
- [ ] Customize salon branding
- [ ] Train staff on admin panel
- [ ] Promote online booking to customers
- [ ] Setup regular backups
- [ ] Monitor performance weekly

---

*⏱️ **Total Time:** _____ minutes | **Deployed on:** _____ | **By:** _____*