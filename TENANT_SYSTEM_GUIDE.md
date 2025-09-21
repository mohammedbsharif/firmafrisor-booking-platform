# Tenant Resolution and Subdomain Routing System

This document explains the comprehensive tenant resolution and subdomain routing system implemented for the Firmafrisør booking platform.

## Overview

The system provides complete multi-tenant functionality with:
- **Subdomain-based tenancy** (e.g., `acme.firmafrisor.dk`)
- **Automatic tenant detection** from subdomain
- **Database switching** for isolated tenant data
- **Security boundaries** between tenants
- **Performance optimization** with caching
- **Error handling** for edge cases

## Architecture Components

### 1. Middleware Stack

#### `SubdomainTenantResolver`
- **Purpose**: Detects and resolves tenant from subdomain
- **Features**:
  - Extracts subdomain from request host
  - Validates subdomain format
  - Resolves tenant with caching (5-minute cache)
  - Handles exempt domains (admin, www, api, etc.)
  - Validates tenant status and subscription
  - Updates tenant activity tracking

#### `DatabaseSwitcher`
- **Purpose**: Switches database context for tenant requests
- **Features**:
  - Configures tenant database connection
  - Verifies database connectivity
  - Validates required schema tables
  - Handles connection errors gracefully

#### `TenantSecurity`
- **Purpose**: Enforces tenant-specific security rules
- **Features**:
  - Rate limiting based on tenant plan
  - IP restriction validation
  - Feature limit enforcement
  - User-tenant association validation
  - Security headers injection

#### `CentralMiddleware`
- **Purpose**: Ensures central context for non-tenant routes
- **Features**:
  - Forces central database connection
  - Clears tenant context
  - Adds central application headers

### 2. Route Organization

#### Central Routes (`routes/web.php`)
- Main landing page
- Tenant registration
- Authentication
- GDPR compliance pages
- Health checks

#### Admin Routes (`routes/admin.php`)
- Super admin panel
- Tenant management
- System monitoring
- Global settings

#### Tenant Routes (`routes/tenant.php`)
- Public booking interface
- Customer authentication
- Staff dashboard
- Manager panel
- Customer self-service

#### Tenant API Routes (`routes/tenant-api.php`)
- RESTful API for mobile apps
- Public booking endpoints
- Authenticated user operations
- Staff and manager APIs
- File upload handling

### 3. Services and Helpers

#### `TenantService`
- **Methods**:
  - `current()`: Get current tenant
  - `findBySlug()`: Find tenant with caching
  - `findByDomain()`: Find by domain with caching
  - `createTenant()`: Create new tenant
  - `switchToTenant()`: Switch database context
  - `validateSubdomain()`: Validate subdomain format
  - `clearTenantCache()`: Clear tenant-related cache

#### Helper Functions (`app/Helpers/TenantHelper.php`)
- `tenant()`: Get current tenant instance
- `tenant_url()`: Generate tenant-specific URLs
- `central_url()`: Generate central application URLs
- `is_tenant_context()`: Check if in tenant context
- `tenant_config()`: Get tenant-specific configuration
- `tenant_feature()`: Check tenant feature availability
- `format_tenant_currency()`: Format currency for tenant
- `within_tenant_limits()`: Check resource limits

### 4. Models

#### `Tenant` (Central Database)
- **Attributes**:
  - Basic info (name, slug, email, phone)
  - Status and subscription details
  - Plan and feature limits
  - Settings and branding
  - Usage tracking
  - GDPR compliance fields

#### `Domain` (Central Database)
- **Attributes**:
  - Domain name
  - Tenant association
  - Primary domain flag
  - Verification status
  - SSL information

### 5. Event Listeners

#### `CreateTenantAdmin`
- Creates default admin user for new tenants
- Assigns admin role and permissions

#### `SetupTenantDefaults`
- Creates default roles and permissions
- Sets up default services and location
- Configures basic tenant settings

#### `CleanupTenantData`
- Removes tenant files on deletion
- Clears related cache entries
- Logs cleanup activities

## Configuration

### Environment Variables

```env
# Tenancy Configuration
TENANCY_DOMAIN_SUFFIX=.firmafrisor.dk
CENTRAL_DOMAIN=app.firmafrisor.dk
TENANCY_CREATE_DATABASE=true
TENANCY_MIGRATE_ON_CREATE=true

# Database Configuration
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=firmafrisor_central
DB_USERNAME=root
DB_PASSWORD=

# Tenant Database Configuration
TENANT_DB_CONNECTION=tenant
TENANT_DB_HOST=127.0.0.1
TENANT_DB_PORT=3306
TENANT_DB_USERNAME=root
TENANT_DB_PASSWORD=
```

### Tenancy Config (`config/tenancy.php`)

```php
'tenant_model' => \App\Models\Central\Tenant::class,
'domain_model' => \App\Models\Central\Domain::class,
'central_connection' => 'mysql',
'tenant_connection' => 'tenant',
'domain_suffix' => '.firmafrisor.dk',
'central_domain' => 'app.firmafrisor.dk',
'exempt_domains' => [
    'app.firmafrisor.dk',
    'www.firmafrisor.dk',
    'admin.firmafrisor.dk',
    'api.firmafrisor.dk',
],
```

## Security Features

### 1. Tenant Isolation
- **Database Isolation**: Each tenant has separate database
- **File Isolation**: Tenant-specific storage directories
- **Session Isolation**: Tenant-specific session cookies
- **Cache Isolation**: Tenant-prefixed cache keys

### 2. Access Control
- **User-Tenant Association**: Users belong to specific tenants
- **Role-Based Permissions**: Different access levels per tenant
- **IP Restrictions**: Optional IP-based access control
- **Rate Limiting**: Plan-based request limits

### 3. Data Protection
- **Encrypted Attributes**: Sensitive data encryption
- **GDPR Compliance**: Data export and deletion
- **Audit Logging**: Activity tracking
- **Secure Headers**: XSS and CSRF protection

## Performance Optimizations

### 1. Caching Strategy
- **Tenant Cache**: 5-minute tenant data cache
- **Domain Cache**: Fast domain-to-tenant resolution
- **Query Optimization**: Efficient database queries
- **Connection Pooling**: Reused database connections

### 2. Resource Management
- **Lazy Loading**: Load data only when needed
- **Memory Management**: Efficient memory usage
- **Background Jobs**: Async processing for heavy tasks

### 3. CDN Integration
- **Static Assets**: CDN for tenant assets
- **Image Optimization**: Automatic image processing
- **Gzip Compression**: Reduced transfer sizes

## Error Handling

### 1. Tenant Not Found
- Redirects to central domain
- Shows user-friendly error message
- Logs access attempts for monitoring

### 2. Inactive Tenants
- Custom error page with status information
- Upgrade/renewal call-to-action
- Contact support links

### 3. Database Errors
- Graceful degradation
- Maintenance mode per tenant
- Automatic retry mechanisms

### 4. Rate Limiting
- Plan-based limits
- User-friendly error messages
- Automatic backoff strategies

## Monitoring and Logging

### 1. Activity Tracking
- Tenant access logs
- User activity within tenants
- System performance metrics
- Error rate monitoring

### 2. Usage Statistics
- Monthly booking counts
- Storage usage tracking
- Feature usage analytics
- Performance metrics

### 3. Alerts
- Tenant limit violations
- System errors
- Security incidents
- Performance degradation

## Deployment Considerations

### 1. cPanel Hosting
- Compatible with shared hosting
- File-based sessions and cache
- MySQL database per tenant
- Standard PHP deployment

### 2. Scaling
- Horizontal scaling support
- Load balancer compatibility
- Database sharding ready
- CDN integration

### 3. Backup Strategy
- Central database backups
- Individual tenant backups
- File storage backups
- Point-in-time recovery

## Management Commands

### Tenant Management
```bash
# List all tenants
php artisan tenant:manage list

# Create new tenant
php artisan tenant:manage create --name="Salon ABC" --email="admin@salon.dk"

# Delete tenant (with confirmation)
php artisan tenant:manage delete --tenant=salon-abc --force

# Migrate tenant databases
php artisan tenant:manage migrate --tenant=salon-abc

# Clear tenant cache
php artisan tenant:manage clear-cache --tenant=salon-abc

# Show tenant statistics
php artisan tenant:manage stats --tenant=salon-abc

# Verify tenant setup
php artisan tenant:manage verify --tenant=salon-abc
```

## API Endpoints

### Public Endpoints
- `GET /api/v1/business` - Business information
- `GET /api/v1/services` - Available services
- `GET /api/v1/staff` - Staff members
- `POST /api/v1/availability` - Check availability
- `POST /api/v1/bookings` - Create booking
- `POST /api/v1/auth/login` - User authentication

### Authenticated Endpoints
- `GET /api/v1/profile` - User profile
- `GET /api/v1/bookings` - User bookings
- `PUT /api/v1/bookings/{id}/cancel` - Cancel booking
- `GET /api/v1/calendar/events` - Calendar events

### Staff Endpoints
- `GET /api/v1/staff/dashboard` - Staff dashboard
- `GET /api/v1/staff/bookings` - Staff bookings
- `PUT /api/v1/staff/availability` - Update availability

### Manager Endpoints
- `GET /api/v1/manage/dashboard` - Manager dashboard
- `GET /api/v1/manage/reports` - Business reports
- `PUT /api/v1/manage/settings` - Update settings

## Testing

### Unit Tests
- Middleware functionality
- Service methods
- Model relationships
- Helper functions

### Integration Tests
- Tenant resolution flow
- Database switching
- API endpoints
- Authentication

### Load Testing
- Concurrent tenant access
- Database performance
- Memory usage
- Response times

## Maintenance

### Regular Tasks
- Clear expired tenant cache
- Update tenant statistics
- Backup tenant databases
- Monitor system performance

### Monitoring
- Database connections
- Memory usage
- Response times
- Error rates

### Scaling
- Add database read replicas
- Implement connection pooling
- Set up CDN for assets
- Configure load balancing

## Troubleshooting

### Common Issues

1. **Tenant Not Found**
   - Check subdomain format
   - Verify tenant status
   - Clear tenant cache

2. **Database Connection Errors**
   - Verify tenant database exists
   - Check database credentials
   - Run tenant migrations

3. **Session Issues**
   - Clear browser cookies
   - Check session configuration
   - Verify domain settings

4. **Performance Issues**
   - Check database indexes
   - Monitor memory usage
   - Optimize slow queries

### Debug Tools
- Laravel Telescope for monitoring
- Database query logging
- Custom debug middleware
- Performance profiling

This system provides a robust, scalable, and secure multi-tenant architecture that can handle thousands of tenants while maintaining isolation, performance, and ease of management.