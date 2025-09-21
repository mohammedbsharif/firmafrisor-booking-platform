<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tenant Model
    |--------------------------------------------------------------------------
    |
    | This model will be used to represent tenants in your application.
    | The model should implement the TenantContract interface.
    |
    */
    'tenant_model' => \App\Models\Central\Tenant::class,

    /*
    |--------------------------------------------------------------------------
    | Domain Model
    |--------------------------------------------------------------------------
    |
    | This model will be used to represent domains in your application.
    | The model should implement the DomainContract interface.
    |
    */
    'domain_model' => \App\Models\Central\Domain::class,

    /*
    |--------------------------------------------------------------------------
    | Central Database Connection
    |--------------------------------------------------------------------------
    |
    | This connection will be used to store central application data
    | such as tenants, domains, and central user management.
    |
    */
    'central_connection' => env('DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Tenant Database Connection Template
    |--------------------------------------------------------------------------
    |
    | This connection will be used as a template for tenant connections.
    | Tenancy will clone this connection and configure it for each tenant.
    |
    */
    'tenant_connection' => env('TENANT_DB_CONNECTION', 'tenant'),

    /*
    |--------------------------------------------------------------------------
    | Domain Suffix
    |--------------------------------------------------------------------------
    |
    | The domain suffix that will be used for tenant subdomains.
    | For example: tenant1.firmafrisor.dk
    |
    */
    'domain_suffix' => env('TENANCY_DOMAIN_SUFFIX', '.firmafrisor.dk'),

    /*
    |--------------------------------------------------------------------------
    | Central Domain
    |--------------------------------------------------------------------------
    |
    | The central domain where the main application is hosted.
    | This domain will not be treated as a tenant.
    |
    */
    'central_domain' => env('CENTRAL_DOMAIN', 'app.firmafrisor.dk'),

    /*
    |--------------------------------------------------------------------------
    | Database Creation
    |--------------------------------------------------------------------------
    |
    | Whether tenant databases should be created automatically when
    | a tenant is created. Set to false for shared database setups.
    |
    */
    'create_database' => env('TENANCY_CREATE_DATABASE', true),

    /*
    |--------------------------------------------------------------------------
    | Database Migration
    |--------------------------------------------------------------------------
    |
    | Whether tenant database migrations should be run automatically
    | when a tenant is created.
    |
    */
    'migrate_on_create' => env('TENANCY_MIGRATE_ON_CREATE', true),

    /*
    |--------------------------------------------------------------------------
    | Tenant Storage Path
    |--------------------------------------------------------------------------
    |
    | The path where tenant-specific files will be stored.
    | This will be appended with the tenant identifier.
    |
    */
    'storage_path' => storage_path('app/tenant-uploads'),

    /*
    |--------------------------------------------------------------------------
    | Feature Flags
    |--------------------------------------------------------------------------
    |
    | Enable/disable specific tenancy features based on your needs.
    |
    */
    'features' => [
        'tenant_routes' => true,
        'tenant_assets' => true,
        'tenant_config' => true,
        'tenant_cache' => true,
        'tenant_queues' => false, // Disabled for cPanel compatibility
        'tenant_redis' => false,  // Disabled for cPanel compatibility
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenant Identification
    |--------------------------------------------------------------------------
    |
    | How tenants should be identified from incoming requests.
    | Options: 'domain', 'subdomain', 'path', 'header'
    |
    */
    'identification' => [
        'method' => 'subdomain',
        'header' => 'X-Tenant-ID',
    ],

    /*
    |--------------------------------------------------------------------------
    | Exempt Domains
    |--------------------------------------------------------------------------
    |
    | Domains that should not be treated as tenants.
    | Requests to these domains will use the central application.
    |
    */
    'exempt_domains' => [
        'app.firmafrisor.dk',
        'www.firmafrisor.dk',
        'firmafrisor.dk',
        'admin.firmafrisor.dk',
        'api.firmafrisor.dk',
    ],
];