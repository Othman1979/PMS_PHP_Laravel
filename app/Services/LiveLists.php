<?php

namespace App\Services;

use App\Enums\Permission;
use App\Events\ListChanged;
use App\Models\Equipment;
use App\Models\PurchaseRequest;
use App\Models\SparePart;
use App\Models\User;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Tells open pages about changed equipment, parts and purchases. Everything one visit changes is announced once, after the answer is sent. */
#[Scoped]
class LiveLists
{
    private const MODELS = ['equipment' => Equipment::class, 'spare_parts' => SparePart::class, 'purchase_requests' => PurchaseRequest::class];

    private const MOST_IDS = 100;

    /** @var array<string, array<int, int>> */
    private array $changed = [];

    /** Only ids are announced; whoever may open the pages may hear about them. Equipment pages open for everyone. */
    public static function isOpenTo(User $user, string $list): bool
    {
        return match ($list) {
            'equipment' => true,
            'spare_parts' => $user->can(Permission::PartsView),
            'purchase_requests' => $user->can(Permission::PmManage),
            default => false,
        };
    }

    /** @param  array<int>  $ids */
    public function add(string $list, array $ids): void
    {
        if ($this->changed === []) {
            defer(fn () => $this->announce())->always();
        }
        $this->changed[$list] = ($this->changed[$list] ?? []) + array_combine($ids, $ids);
    }

    public function addDeleted(string $list, int $id): void
    {
        Cache::forever('deleted.'.$list, ['id' => $id, 'at' => now()->toIso8601String()]);
        $this->add($list, [$id]);
    }

    /** @return list<int> what changed since then, for pages without WebSockets */
    public static function changedSince(string $list, Carbon $since): array
    {
        $deleted = Cache::get('deleted.'.$list);

        return [
            ...self::MODELS[$list]::query()->where('updated_at', '>', $since)->limit(self::MOST_IDS)->pluck('id'),
            ...($deleted !== null && $since->lt($deleted['at']) ? [$deleted['id']] : []),
        ];
    }

    private function announce(): void
    {
        foreach ($this->changed as $list => $ids) {
            ListChanged::dispatch($list, count($ids) > self::MOST_IDS ? null : array_values($ids));
        }
        $this->changed = [];
    }
}
