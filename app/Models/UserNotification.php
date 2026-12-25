<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'title', 'body', 'url', 'tag', 'read_at'])]
class UserNotification extends Model
{
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    #[Scope]
    protected function unread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /** @return array<string, mixed> */
    public function toLive(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'tag' => $this->tag,
            'read' => $this->read_at !== null,
            'at' => $this->created_at->toIso8601String(),
            'ago' => $this->created_at->diffForHumans(),
        ];
    }
}
