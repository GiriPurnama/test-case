<?php

namespace App\Events;

use App\Models\UatFinding;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FindingActivity implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public UatFinding $finding,
        public string $activity,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('findings');
    }

    public function broadcastAs(): string
    {
        return 'finding.activity';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->finding->id,
            'status' => $this->finding->status,
            'activity' => $this->activity,
            'updated_at' => $this->finding->updated_at?->toIso8601String(),
        ];
    }
}
