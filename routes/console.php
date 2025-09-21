<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks
|--------------------------------------------------------------------------
|
| Here you may define all of your scheduled tasks. Laravel's task scheduler
| allows you to fluently and expressively define your command schedule.
|
*/

// Send booking reminders
Schedule::command('bookings:send-reminders')
    ->dailyAt('09:00')
    ->description('Send booking reminders to customers');

// Clean up expired bookings
Schedule::command('bookings:cleanup-expired')
    ->dailyAt('02:00')
    ->description('Clean up expired and cancelled bookings');

// Send daily reports to managers
Schedule::command('reports:daily')
    ->dailyAt('08:00')
    ->description('Send daily reports to tenant managers');

// Backup tenant databases
Schedule::command('tenants:backup')
    ->dailyAt('03:00')
    ->description('Backup all tenant databases');

// GDPR compliance: Delete expired data
Schedule::command('gdpr:cleanup-expired-data')
    ->weekly()
    ->sundays()
    ->at('01:00')
    ->description('Clean up expired GDPR data');

// Check tenant subscription status
Schedule::command('tenants:check-subscriptions')
    ->dailyAt('06:00')
    ->description('Check and update tenant subscription statuses');

// Send subscription renewal reminders
Schedule::command('subscriptions:send-renewal-reminders')
    ->daily()
    ->description('Send subscription renewal reminders');

// Generate analytics and metrics
Schedule::command('analytics:generate-metrics')
    ->hourly()
    ->description('Generate analytics and performance metrics');

// Clean up temporary files
Schedule::command('storage:cleanup-temp')
    ->dailyAt('04:00')
    ->description('Clean up temporary files and uploads');

// Health check for all tenants
Schedule::command('tenants:health-check')
    ->everyThirtyMinutes()
    ->description('Perform health checks on all tenant applications');