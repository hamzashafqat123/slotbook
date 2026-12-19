<?php

use App\Models\IdempotencyKey;
use Illuminate\Support\Facades\Schedule;

// Run with `php artisan schedule:work` locally or one cron entry in production.
Schedule::command('bookings:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->daily();
