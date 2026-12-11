<?php

use App\Site\Models\SiteVisit;
use Illuminate\Support\Facades\Schedule;

Schedule::command('treasury:annul-expired-invoices')->dailyAt('00:30')->timezone(config('app.user_timezone'))->onOneServer();
Schedule::command('financiero:maintain')->everyMinute()->onOneServer()->withoutOverlapping(5);
Schedule::command('treasury:repair-ledger')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('financiero:compare --queue')->dailyAt('02:30')->timezone(config('app.user_timezone'))->onOneServer();

// Site visit history older than SiteVisit::KEEP_MONTHS (see App\Site\Support\VisitTracker).
Schedule::command('model:prune', ['--model' => [SiteVisit::class]])->daily()->onOneServer();

// Content images uploaded to product modules that none of them uses (also run on every upload).
Schedule::command('site:prune-product-module-images')->daily()->onOneServer();
