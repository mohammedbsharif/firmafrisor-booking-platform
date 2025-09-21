# Firmafrisør Booking Platform

A modern, multi-tenant booking platform specifically designed for Danish hairdressing businesses. Built with Laravel 11 and optimized for cPanel hosting environments.

## Features

- **Multi-tenant Architecture**: Support for multiple independent salon businesses
- **Online Booking System**: Customer-facing booking interface
- **Staff Management**: Employee scheduling and availability management
- **GDPR Compliant**: Built-in data protection and privacy controls
- **Mobile Responsive**: Works seamlessly on all devices
- **Danish Localization**: Fully localized for the Danish market
- **Payment Ready**: Structure prepared for payment integration
- **cPanel Optimized**: Designed for shared hosting environments

## Tech Stack

- **Backend**: Laravel 11, PHP 8.2+
- **Database**: MySQL 8.0+
- **Cache**: Redis (recommended) or File-based
- **Frontend**: Blade templates with modern CSS/JS
- **Multi-tenancy**: Stancl/Tenancy package
- **Permissions**: Spatie/Permission package
- **Activity Logging**: Spatie/ActivityLog package

## Installation

### Prerequisites

- PHP 8.2 or higher
- MySQL 8.0 or higher
- Composer
- Node.js & NPM (for asset compilation)
- Redis (recommended for caching)

### Development Setup

1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd Bookingplatform
   ```

2. **Install dependencies**
   ```bash
   composer install
   npm install
   ```

3. **Environment configuration**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Configure database**
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=firmafrisor_central
   DB_USERNAME=your_username
   DB_PASSWORD=your_password
   ```

5. **Run migrations**
   ```bash
   php artisan migrate
   ```

6. **Create storage link**
   ```bash
   php artisan storage:link
   ```

7. **Compile assets**
   ```bash
   npm run build
   ```

8. **Start development server**
   ```bash
   php artisan serve
   ```

### cPanel Deployment

1. **Upload files**
   - Upload all files except `/public` to your cPanel account root
   - Upload `/public` contents to `public_html`

2. **Update paths in public/index.php**
   ```php
   require __DIR__.'/../vendor/autoload.php';
   $app = require_once __DIR__.'/../bootstrap/app.php';
   ```

3. **Set environment variables**
   - Create `.env` file in root directory
   - Configure database settings for your cPanel MySQL database

4. **Set permissions**
   ```bash
   chmod -R 755 storage bootstrap/cache
   ```

5. **Run migrations**
   ```bash
   php artisan migrate --force
   ```

## Configuration

### Multi-tenant Setup

The platform uses subdomain-based multi-tenancy. Each salon gets a subdomain like `salon1.firmafrisor.dk`.

Configure your DNS to point `*.firmafrisor.dk` to your server IP address.

### Environment Variables

Key environment variables to configure:

```env
# Application
APP_NAME="Firmafrisør Booking Platform"
APP_URL=https://firmafrisor.dk

# Multi-tenancy
TENANCY_DOMAIN_SUFFIX=.firmafrisor.dk
CENTRAL_DOMAIN=app.firmafrisor.dk

# Database
DB_CONNECTION=mysql
TENANT_DB_CONNECTION=tenant

# Cache & Sessions
CACHE_DRIVER=redis
SESSION_DRIVER=redis

# Mail
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-email@domain.com
MAIL_PASSWORD=your-password

# GDPR Encryption
DATA_ENCRYPTION_KEY=base64:your-encryption-key
GDPR_ENCRYPTION_KEY=base64:your-gdpr-key
```

### GDPR Compliance

The platform includes built-in GDPR compliance features:

- **Data Encryption**: Sensitive customer data is encrypted
- **Consent Management**: Track and manage user consent
- **Data Export**: Customers can export their data
- **Data Deletion**: Automated data deletion after retention period
- **Audit Logging**: Track all data access and modifications

## Usage

### Creating a New Tenant

1. Visit the central application (`app.firmafrisor.dk`)
2. Register a new salon account
3. Complete the setup wizard
4. Access your salon at `your-salon.firmafrisor.dk`

### Managing Staff

1. Log in to your salon dashboard
2. Navigate to Staff Management
3. Add staff members and set their availability
4. Configure services they can provide

### Setting Up Services

1. Go to Services Management
2. Create service categories
3. Add individual services with pricing and duration
4. Assign services to staff members

### Configuring Booking Settings

1. Access Salon Settings
2. Configure booking rules (advance notice, cancellation policy)
3. Set business hours
4. Customize branding and appearance

## API Documentation

The platform provides a RESTful API for integration with external systems:

- **Authentication**: Bearer token authentication
- **Endpoints**: Full CRUD operations for bookings, customers, services
- **Webhooks**: Support for payment and notification webhooks
- **Rate Limiting**: Built-in rate limiting for API protection

Base API URL: `https://your-salon.firmafrisor.dk/api/v1`

## Security

### Security Features

- **CSRF Protection**: All forms protected against CSRF attacks
- **XSS Prevention**: Input sanitization and output escaping
- **SQL Injection Protection**: Eloquent ORM with parameter binding
- **Security Headers**: Comprehensive security headers in .htaccess
- **Data Encryption**: Sensitive data encrypted at rest
- **Secure Sessions**: HTTPOnly and Secure cookie flags

### Best Practices

- Use HTTPS in production
- Keep dependencies updated
- Regular security audits
- Strong password policies
- Two-factor authentication (future feature)

## Performance

### Optimization Features

- **Redis Caching**: Full page and query caching
- **Database Indexing**: Optimized database indexes
- **Asset Compression**: Gzip compression enabled
- **CDN Ready**: Asset structure optimized for CDN usage
- **Lazy Loading**: Efficient data loading strategies

### Monitoring

- Health check endpoints
- Performance metrics
- Error logging
- Uptime monitoring ready

## Support

### Documentation

- [API Documentation](docs/api.md)
- [Deployment Guide](docs/deployment.md)
- [Troubleshooting](docs/troubleshooting.md)

### Getting Help

- Check the documentation
- Search existing issues
- Create a new issue with detailed information

## Development

### Project Structure

```
app/
├── Http/Controllers/     # Controllers organized by context
├── Models/              # Eloquent models (Central/Tenant)
├── Services/           # Business logic services
├── Providers/         # Service providers
└── Middleware/       # Custom middleware

config/               # Configuration files
database/
├── migrations/central/  # Central database migrations
└── migrations/tenant/   # Tenant database migrations

routes/
├── web.php          # Central application routes
├── tenant.php       # Tenant application routes
├── admin.php        # Admin panel routes
└── api.php          # API routes
```

### Coding Standards

- PSR-12 coding standard
- Laravel best practices
- Comprehensive commenting
- Type hints where possible

### Testing

```bash
# Run all tests
php artisan test

# Run specific test suite
php artisan test --testsuite=Feature
```

## License

This project is proprietary software. All rights reserved.

## Changelog

### Version 1.0.0 (Initial Release)

- Multi-tenant booking platform
- GDPR compliance features
- cPanel hosting optimization
- Danish localization
- Basic admin panel
- API foundation

---

**Note**: This is the initial Laravel project structure. Additional features like payment integration, SMS notifications, and advanced reporting will be implemented in future updates.