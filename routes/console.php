<?php

use Illuminate\Support\Facades\Schedule;

// Anything the API queues runs on the database queue; the scheduler keeps a
// worker alive in environments where a supervisor is not available.
Schedule::command('queue:work --stop-when-empty')->everyMinute()->withoutOverlapping();

// Unpaid orders must not sit on stock forever.
Schedule::command('orders:release-expired')->everyFiveMinutes()->withoutOverlapping();

// Exchange rates move slowly and the checkout only ever reads the stored copy,
// so one pull a day is enough. A failed pull keeps yesterday's rates.
Schedule::command('fx:refresh')->dailyAt('06:00')->withoutOverlapping();

// Pull supplier feeds. Each supplier has its own interval, so the command can
// run often and still respect it.
Schedule::command('suppliers:sync')->everyFiveMinutes()->withoutOverlapping();
