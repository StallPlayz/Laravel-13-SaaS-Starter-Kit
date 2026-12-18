<?php

namespace App\Jobs;

use App\Models\GmailConnection;
use App\Services\GmailApiService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RenewGmailWatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 1800];

    public function __construct(public int $connectionId) {}

    public function handle(GmailApiService $gmail): void
    {
        $connection = GmailConnection::query()->find($this->connectionId);

        if (! $connection) {
            return;
        }

        $watch = $gmail->watchWithAccessToken($gmail->accessTokenFor($connection));

        $connection->update([
            'watch_expires_at' => Carbon::createFromTimestampMs((int) $watch['expiration']),
            'sync_error' => null,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        GmailConnection::query()
            ->whereKey($this->connectionId)
            ->update([
                'sync_status' => 'error',
                'sync_error' => 'Gmail push notifications could not be renewed. Reconnect the account.',
            ]);
    }
}
