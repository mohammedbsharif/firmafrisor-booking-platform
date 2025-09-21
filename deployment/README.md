# Firmafrisør Booking Platform - cPanel Deployment

## Overview

This directory contains a comprehensive deployment system specifically designed for cPanel shared hosting environments. The deployment system provides automated scripts, configuration templates, and documentation to ensure smooth deployment and maintenance of the Firmafrisør booking platform.

## Quick Start

### 1. Initial Deployment

```bash
# Upload all files to your cPanel hosting
# Navigate to your application directory
cd ~/firmafrisor_app

# Run the main deployment script
chmod +x deployment/scripts/deploy.sh
./deployment/scripts/deploy.sh
```

### 2. Configure Environment

```bash
# Copy and edit environment configuration
cp deployment/config/.env.cpanel .env
nano .env
# Update database, email, and domain settings
```

### 3. Setup Database

```bash
# Run database migrations
./deployment/scripts/migrate.sh fresh
```

### 4. Configure Cron Jobs

Copy cron job configuration from `deployment/cron/cpanel-crontab.txt` to your cPanel cron jobs section.

### 5. Verify Deployment

```bash
# Run deployment summary
./deployment/scripts/deployment-summary.sh
```

## Directory Structure

```
deployment/
├── scripts/              # Deployment automation scripts
│   ├── deploy.sh         # Main deployment script
│   ├── migrate.sh        # Database migration handler
│   ├── build-assets.sh   # Frontend asset compilation
│   ├── setup-permissions.sh # File permission configuration
│   ├── backup.sh         # Backup and restore system
│   ├── rollback.sh       # Emergency rollback system
│   └── deployment-summary.sh # Health check and reporting
├── config/               # Configuration templates
│   ├── .env.cpanel       # Production environment template
│   └── php.ini           # PHP configuration for cPanel
├── cron/                 # Cron job configurations
│   └── cpanel-crontab.txt # Complete cron job setup
├── docs/                 # Documentation
│   ├── CPANEL_INSTALLATION_GUIDE.md # Step-by-step installation
│   └── TROUBLESHOOTING_GUIDE.md     # Problem resolution
└── templates/            # Additional templates
```

## Deployment Scripts

### Main Deployment (`deploy.sh`)

The primary deployment script that handles:
- Environment validation
- File structure setup
- Application deployment
- Permission configuration
- Basic optimization

**Usage:**
```bash
./deployment/scripts/deploy.sh
```

**Features:**
- Automatic backup before deployment
- File structure validation
- Permission setup
- Environment configuration
- Post-deployment verification

### Database Migration (`migrate.sh`)

Handles all database operations:
- Fresh installations
- Incremental migrations
- Tenant database setup
- Migration verification

**Usage:**
```bash
./deployment/scripts/migrate.sh [fresh|migrate|status|backup|optimize]
```

**Commands:**
- `fresh` - Clean installation (destroys existing data)
- `migrate` - Safe incremental migrations
- `status` - Check migration status
- `backup` - Database backup only
- `optimize` - Performance optimization

### Asset Building (`build-assets.sh`)

Frontend asset compilation and optimization:
- Node.js dependency installation
- Production asset building
- Image optimization
- Asset compression
- CDN preparation

**Usage:**
```bash
./deployment/scripts/build-assets.sh [build|optimize|clean|report]
```

**Features:**
- Automatic dependency resolution
- Production optimization
- Gzip/Brotli compression
- PWA asset generation
- Performance reporting

### Permissions Setup (`setup-permissions.sh`)

Comprehensive file permission management:
- Application directory permissions
- Web-accessible file permissions
- Security hardening
- Protection file creation

**Usage:**
```bash
./deployment/scripts/setup-permissions.sh [setup|check|fix|report]
```

**Security Features:**
- Proper file permissions (644/755)
- Sensitive file protection
- Directory access control
- Security audit reporting

### Backup System (`backup.sh`)

Complete backup and recovery solution:
- Database backups
- File system backups
- Tenant data protection
- Automated retention

**Usage:**
```bash
./deployment/scripts/backup.sh [full|database|files|verify|status|cleanup]
```

**Backup Types:**
- `--daily` - Daily backup retention
- `--weekly` - Weekly backup retention
- `--monthly` - Monthly backup retention

### Rollback System (`rollback.sh`)

Emergency recovery capabilities:
- Full system rollback
- Selective component restoration
- Emergency backup creation
- Integrity verification

**Usage:**
```bash
./deployment/scripts/rollback.sh [interactive|emergency|list|verify]
```

**Features:**
- Interactive rollback selection
- Emergency one-click recovery
- Backup verification
- Post-rollback testing

### Deployment Summary (`deployment-summary.sh`)

Comprehensive health checking and reporting:
- System status verification
- Performance metrics
- Security audit
- Maintenance recommendations

**Usage:**
```bash
./deployment/scripts/deployment-summary.sh [full|quick|security|performance|backup|report]
```

## Configuration Templates

### Environment Configuration (`.env.cpanel`)

Production-ready environment template with:
- cPanel-specific database settings
- SMTP email configuration
- Performance optimizations
- Security hardening
- Feature flags for shared hosting

### PHP Configuration (`php.ini`)

Optimized PHP settings for:
- Memory and execution limits
- Security configurations
- Performance tuning
- Error handling
- Extension requirements

## Cron Job Configuration

### Complete Cron Setup (`cpanel-crontab.txt`)

Comprehensive scheduling for:

**High Priority (Every minute):**
- Queue processing
- Urgent notifications
- Payment verification

**Standard Priority (Every 5 minutes):**
- Booking reminders
- Email processing
- Cache updates
- Tenant synchronization

**Low Priority (Every 15-30 minutes):**
- Report generation
- Cleanup tasks
- Search indexing
- Scheduled operations

**Daily/Weekly/Monthly:**
- Database maintenance
- Backup operations
- Security audits
- Performance optimization

## Installation Guide

### Prerequisites

- **PHP 8.2+** with required extensions
- **MySQL 8.0+** or MariaDB 10.3+
- **cPanel hosting** with necessary permissions
- **SSL certificate** (recommended)
- **Email account** for notifications

### Step-by-Step Installation

1. **Prepare Hosting Environment**
   - Create database and user
   - Setup email accounts
   - Configure SSL certificate

2. **Upload Application Files**
   - Extract files to home directory
   - Verify file structure

3. **Run Deployment Script**
   ```bash
   ./deployment/scripts/deploy.sh
   ```

4. **Configure Environment**
   - Edit `.env` file
   - Update database credentials
   - Configure email settings

5. **Setup Database**
   ```bash
   ./deployment/scripts/migrate.sh fresh
   ```

6. **Configure Cron Jobs**
   - Import cron configuration
   - Verify scheduling

7. **Verify Installation**
   ```bash
   ./deployment/scripts/deployment-summary.sh
   ```

## Maintenance Procedures

### Daily Tasks

```bash
# Check application health
./deployment/scripts/deployment-summary.sh quick

# Monitor error logs
tail -f storage/logs/laravel.log

# Verify backup status
./deployment/scripts/backup.sh status
```

### Weekly Tasks

```bash
# Full backup
./deployment/scripts/backup.sh full --weekly

# Security audit
./deployment/scripts/deployment-summary.sh security

# Performance review
./deployment/scripts/deployment-summary.sh performance
```

### Monthly Tasks

```bash
# Comprehensive health check
./deployment/scripts/deployment-summary.sh full

# Database optimization
./deployment/scripts/migrate.sh optimize

# Clean old backups
./deployment/scripts/backup.sh cleanup
```

## Troubleshooting

### Common Issues

1. **Database Connection Failed**
   - Verify credentials in `.env`
   - Check database permissions
   - Test connection manually

2. **Permission Issues**
   ```bash
   ./deployment/scripts/setup-permissions.sh fix
   ```

3. **Cron Jobs Not Running**
   - Verify cron syntax
   - Check PHP path
   - Test commands manually

4. **Email Not Sending**
   - Verify SMTP settings
   - Check hosting limits
   - Test email configuration

### Emergency Recovery

```bash
# Emergency rollback
./deployment/scripts/rollback.sh emergency

# Restore from specific backup
./deployment/scripts/rollback.sh interactive
```

### Getting Help

1. **Check Error Logs**
   ```bash
   tail -50 storage/logs/laravel.log
   tail -50 ~/public_html/firmafrisor/error_log
   ```

2. **Run Diagnostics**
   ```bash
   ./deployment/scripts/deployment-summary.sh full
   ```

3. **Contact Support**
   - Include error logs
   - Provide system information
   - Include deployment report

## Security Considerations

### File Protection

- Sensitive files outside web root
- Proper permission settings
- Directory access restrictions
- Environment file security

### Application Security

- Production environment settings
- Debug mode disabled
- Security headers enabled
- Regular security audits

### Backup Security

- Encrypted backup storage
- Secure backup verification
- Access control
- Retention policies

## Performance Optimization

### Caching Strategy

- Configuration caching
- Route caching
- View compilation
- OPcache utilization

### Database Optimization

- Query optimization
- Index management
- Connection pooling
- Regular maintenance

### Asset Optimization

- File compression
- Browser caching
- CDN integration
- Image optimization

## Multi-Tenant Considerations

### Tenant Isolation

- Database separation
- File storage isolation
- Cache namespacing
- Resource isolation

### Scaling Preparation

- Database sharding readiness
- Load balancing configuration
- Performance monitoring
- Capacity planning

## Support and Documentation

- **Installation Guide**: `docs/CPANEL_INSTALLATION_GUIDE.md`
- **Troubleshooting**: `docs/TROUBLESHOOTING_GUIDE.md`
- **Support Email**: support@firmafrisor.dk
- **Emergency Contact**: Available 24/7 for critical issues

## Version Information

- **Deployment System Version**: 1.0.0
- **Compatible PHP**: 8.2+
- **Compatible Laravel**: 11.x
- **Last Updated**: 2024-09-20

---

**Note**: This deployment system is specifically optimized for cPanel shared hosting environments. For VPS or dedicated server deployments, additional optimization may be available.