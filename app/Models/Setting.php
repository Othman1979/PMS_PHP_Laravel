<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Key/value application settings editable by the admin (auto-assign, escalation, backups). */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const AUTO_ASSIGN = 'auto_assign';

    /** User id that receives every auto-assigned request; empty means the least busy technician. */
    public const AUTO_ASSIGN_TECHNICIAN = 'auto_assign_technician';

    public const ESCALATE_OVERDUE = 'escalate_overdue';

    public const BACKUP_KEEP = 'backup_keep';

    public const COMPANY_NAME_AR = 'company_name_ar';

    public const COMPANY_NAME_EN = 'company_name_en';

    public const COMPANY_LOGO = 'company_logo';

    public const COMPANY_ADDRESS = 'company_address';

    public const COMPANY_PHONE = 'company_phone';

    public const ARCHIVE_DAYS = 'archive_days';

    public const DASHBOARD_WIDGETS = 'dashboard_widgets';

    /** Dashboard sections the admin can show or hide, in display order. */
    public const WIDGETS = ['counters', 'today_cards', 'recent', 'critical', 'technicians', 'status_list', 'food_safety', 'warranty', 'pm',
        'chart_trend', 'chart_status', 'chart_aging', 'chart_department'];

    public const DEFAULT_WIDGETS = ['counters', 'today_cards', 'technicians'];

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::all()[$key] ?? $default;
    }

    /** Days after a request is completed, closed or cancelled before it moves to the archive. */
    public static function archiveDays(): int
    {
        return max(1, (int) static::get(static::ARCHIVE_DAYS, '1'));
    }

    /** @return list<string> */
    public static function dashboardWidgets(): array
    {
        $value = static::get(static::DASHBOARD_WIDGETS);
        if ($value === null) {
            return static::DEFAULT_WIDGETS;
        }

        return array_values(array_intersect(static::WIDGETS, explode(',', $value)));
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = static::get($key);

        return $value === null ? $default : in_array($value, ['1', 'true', 'on'], true);
    }

    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }

    /** @return array<string, string|null> */
    public static function all($columns = ['*']): array
    {
        return Cache::remember('settings.all', 300, fn () => static::query()->pluck('value', 'key')->all());
    }
}
