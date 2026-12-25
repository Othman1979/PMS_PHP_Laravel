<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class UserNotified implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable, InteractsWithSockets;

    /** Sent after the response, so nobody waits for the WebSocket server. */
    public string $connection = 'deferred';

    /** @param  list<int>  $userIds */
    public function __construct(private array $userIds, private string $title, private string $body, private ?string $url, private ?string $tag) {}

    public function broadcastAs(): string
    {
        return 'notification';
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('user.'.$id), $this->userIds);
    }

    /** @return array<string, string|null> */
    public function broadcastWith(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'tag' => $this->tag];
    }
}
