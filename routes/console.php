<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('treasury:annul-expired-invoices')->dailyAt('00:30')->onOneServer();
Schedule::command('treasury:dispatch-stalled-postings')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
