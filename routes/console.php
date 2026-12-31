<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('treasury:annul-expired-invoices')->dailyAt('00:30')->onOneServer();
Schedule::command('financiero:maintain')->everyMinute()->onOneServer()->withoutOverlapping(5);
Schedule::command('treasury:repair-ledger')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
