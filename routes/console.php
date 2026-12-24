<?php

use Illuminate\Support\Facades\Schedule;

// Anything the API queues runs on the database queue; the scheduler keeps a
// worker alive in environments where a supervisor is not available.
Schedule::command('queue:work --stop-when-empty')->everyMinute()->withoutOverlapping();
