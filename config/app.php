<?php

use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;

return [
    'name' => env('APP_NAME', 'Firmafrisør Booking Platform'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    'asset_url' => env('ASSET_URL'),
    'timezone' => env('APP_TIMEZONE', 'Europe/Copenhagen'),
    'locale' => 'da',
    'fallback_locale' => 'en',
    'faker_locale' => 'da_DK',

    'key' => env('APP_KEY'),
    'cipher' => 'AES-256-CBC',

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    'providers' => ServiceProvider::defaultProviders()->merge([
        // Package Service Providers
        Stancl\Tenancy\TenancyServiceProvider::class,
        Spatie\Permission\PermissionServiceProvider::class,
        Spatie\Activitylog\ActivitylogServiceProvider::class,
        // Intervention\Image\ImageServiceProvider::class, // v3 auto-discovery
        Maatwebsite\Excel\ExcelServiceProvider::class,

        // Application Service Providers
        App\Providers\AppServiceProvider::class,
        App\Providers\AuthServiceProvider::class,
        App\Providers\EventServiceProvider::class,
        App\Providers\RouteServiceProvider::class,
        // App\Providers\TenancyServiceProvider::class, // To be created
        // App\Providers\BookingServiceProvider::class, // To be created
        // App\Providers\TokenServiceProvider::class, // To be created
        // App\Providers\PerformanceServiceProvider::class, // Temporarily disabled
    ])->toArray(),

    'aliases' => Facade::defaultAliases()->merge([
        // 'Image' => Intervention\Image\Facades\Image::class, // v3 auto-discovery
        'Excel' => Maatwebsite\Excel\Facades\Excel::class,
    ])->toArray(),
];