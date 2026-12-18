<?php

use Illuminate\Support\Facades\Schedule;

// Run by "php artisan schedule:work" in development (a cron entry / Task Scheduler job in production).
Schedule::command('qatra:send-reminders')->dailyAt('18:00');
Schedule::command('qatra:open-shifts --days=14')->dailyAt('00:30');
Schedule::command('qatra:inventory-check')->hourly();
Schedule::command('qatra:emergency-batches')->everyMinute()->withoutOverlapping();
