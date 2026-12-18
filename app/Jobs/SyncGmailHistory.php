<?php

namespace App\Jobs;

use App\Models\GmailConnection;
use App\Services\GmailApiService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Throwable;

class SyncGmailHistory implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 30, 60, 120];

    public function __construct(
        public string $emailAddress,
        public string $historyId,
    ) {}

    public function handle(GmailApiService $gmail): void
    {
        $connection = GmailConnection::query()
            ->where('gmail_email', mb_strtolower($this->emailAddress))
            ->first();

        if (! $connection) {
            return;
        }

        if (! is_string($connection->history_id)) {
            $connection->update(['history_id' => $this->historyId]);
            SyncGmailInitialMailbox::dispatch($connection->id);

            return;
        }

        try {
            $changes = $gmail->historyChanges($connection, $connection->history_id);
        } catch (RequestException $exception) {
            if ($exception->response?->status() !== 404) {
                throw $exception;
            }

            $connection->update(['history_id' => $this->historyId]);
            SyncGmailInitialMailbox::dispatch($connection->id);

            return;
        }

        foreach ($changes['messageIds'] as $messageId) {
            $gmail->syncMessage($connection, $messageId);
        }

        if ($changes['deletedIds'] !== []) {
            $connection->messages()
                ->whereIn('gmail_message_id', $changes['deletedIds'])
                ->delete();
        }

        $connection->update([
            'history_id' => $changes['historyId'] ?? $this->historyId,
            'sync_status' => 'connected',
            'sync_error' => null,
            'last_synced_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        GmailConnection::query()
            ->where('gmail_email', mb_strtolower($this->emailAddress))
            ->update([
                'sync_status' => 'error',
                'sync_error' => 'Gmail could not be synchronized. Reconnect the account and try again.',
            ]);
    }
}
