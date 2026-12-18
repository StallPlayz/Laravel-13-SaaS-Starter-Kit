<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GmailMessageReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $userId,
        public int $messageId,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('users.'.$this->userId.'.mailbox')];
    }

    public function broadcastAs(): string
    {
        return 'gmail.message.received';
    }

    /**
     * @return array{messageId: int}
     */
    public function broadcastWith(): array
    {
        return ['messageId' => $this->messageId];
    }
}
