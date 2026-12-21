<?php

use App\Services\Identity\IssuerSettings;
use App\Site\Models\SiteVisit;
use Illuminate\Support\Facades\Schedule;

Schedule::command('treasury:annul-expired-invoices')->dailyAt('00:30')->timezone(config('app.user_timezone'))->onOneServer();
Schedule::command('financiero:maintain')->everyMinute()->onOneServer()->withoutOverlapping(5);
Schedule::command('treasury:repair-ledger')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('financiero:compare --queue')->dailyAt('02:30')->timezone(config('app.user_timezone'))->onOneServer();

// The users of the Financieros whose registration is open. It never opens one: the first import is run by hand.
Schedule::command('identity:import-financiero-users --refresh')->hourly()->onOneServer()->withoutOverlapping(60)->when(fn (): bool => IssuerSettings::enabled());

// Site visit history older than SiteVisit::KEEP_MONTHS (see App\Site\Support\VisitTracker).
Schedule::command('model:prune', ['--model' => [SiteVisit::class]])->daily()->onOneServer();

// Images uploaded from the Markdown editor that no record uses (also run on every upload).
Schedule::command('site:prune-editor-images')->daily()->onOneServer();

// Copy into parties what changed in Financiero's terceros.
Schedule::command('parties:sync')->dailyAt('02:00')->timezone(config('app.user_timezone'))->onOneServer()->withoutOverlapping();
