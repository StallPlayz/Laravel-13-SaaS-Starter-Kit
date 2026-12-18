<?php

use App\Jobs\RenewGmailWatch;
use App\Jobs\SyncGmailHistory;
use App\Models\GmailConnection;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('plans:expire-pro')->hourly()->withoutOverlapping();

Schedule::call(function (): void {
    GmailConnection::query()
        ->get(['id', 'gmail_email', 'history_id', 'watch_expires_at'])
        ->each(function (GmailConnection $connection): void {
            if ($connection->watch_expires_at === null
                || $connection->watch_expires_at->lessThanOrEqualTo(now()->addDay())) {
                RenewGmailWatch::dispatch($connection->id);
            }

            if (is_string($connection->history_id)) {
                SyncGmailHistory::dispatch($connection->gmail_email, $connection->history_id);
            }
        });
})->daily()->name('renew-gmail-watches')->withoutOverlapping();
