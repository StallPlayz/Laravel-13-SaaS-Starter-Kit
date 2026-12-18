<?php

namespace App\Jobs;

use App\Models\GmailConnection;
use App\Services\GmailApiService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncGmailInitialMailbox implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 30, 60, 120];

    public function __construct(public int $connectionId) {}

    public function handle(GmailApiService $gmail): void
    {
        $connection = GmailConnection::query()->find($this->connectionId);

        if (! $connection) {
            return;
        }

        foreach ($gmail->recentCollaborationMessageIds($connection) as $messageId) {
            $gmail->syncMessage($connection, $messageId);
        }

        $connection->update([
            'sync_status' => 'connected',
            'sync_error' => null,
            'last_synced_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        GmailConnection::query()
            ->whereKey($this->connectionId)
            ->update([
                'sync_status' => 'error',
                'sync_error' => 'Gmail could not be synchronized. Reconnect the account and try again.',
            ]);
    }
}
