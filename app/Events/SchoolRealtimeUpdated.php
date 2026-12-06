<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SchoolRealtimeUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<int, string>  $channels
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $channels,
        public readonly string $module,
        public readonly array $payload = [],
    ) {
    }

    /**
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return array_values(array_map(
            static fn (string $name) => new PrivateChannel($name),
            array_unique(array_filter($this->channels))
        ));
    }

    public function broadcastAs(): string
    {
        return 'school.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'module' => $this->module,
            'payload' => $this->payload,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}

