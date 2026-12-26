<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

class ListChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    /** @param  list<int>|null  $ids  null after a change of many rows */
    public function __construct(private string $list, public ?array $ids) {}

    public function broadcastAs(): string
    {
        return 'list.changed';
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('list.'.$this->list);
    }
}
