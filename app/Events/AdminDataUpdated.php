<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminDataUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function __construct(
        public string $type,
        public ?array $payload = null
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('admin.health')];
    }

    public function broadcastAs(): string
    {
        return 'AdminDataUpdated';
    }
}
