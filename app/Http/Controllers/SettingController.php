<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\DatabaseBackup;
use App\Services\DataReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingController extends Controller
{
    public function index(): View
    {
        $dir = storage_path('app/backups');
        $backups = File::isDirectory($dir)
            ? collect(File::files($dir))->sortByDesc(fn ($f) => $f->getMTime())->take(5)
            : collect();

        return view('settings.general', [
            'autoAssign' => Setting::bool(Setting::AUTO_ASSIGN),
            'autoAssignTechnicianId' => (int) Setting::get(Setting::AUTO_ASSIGN_TECHNICIAN),
            'technicians' => $this->autoAssignCandidates()->orderBy('full_name')->get(['id', 'full_name', 'is_active']),
            'escalateOverdue' => Setting::bool(Setting::ESCALATE_OVERDUE, true),
            'backupKeep' => (int) Setting::get(Setting::BACKUP_KEEP, '14'),
            'archiveDays' => Setting::archiveDays(),
            'widgets' => Setting::dashboardWidgets(),
            'backups' => $backups,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'archive_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'auto_assign_technician_id' => ['nullable', 'integer', Rule::in($this->autoAssignCandidates()->pluck('id')->all())],
            'backup_keep' => ['required', 'integer', 'min:1', 'max:365'],
            'dashboard_widgets' => ['nullable', 'array'],
            'dashboard_widgets.*' => [Rule::in(Setting::WIDGETS)],
        ], [], ['auto_assign_technician_id' => __('AutoAssignTechnician')]);

        Setting::set(Setting::AUTO_ASSIGN, $request->boolean('auto_assign') ? '1' : '0');
        Setting::set(Setting::AUTO_ASSIGN_TECHNICIAN, isset($data['auto_assign_technician_id']) ? (string) $data['auto_assign_technician_id'] : null);
        Setting::set(Setting::ESCALATE_OVERDUE, $request->boolean('escalate_overdue') ? '1' : '0');
        Setting::set(Setting::BACKUP_KEEP, (string) $data['backup_keep']);
        Setting::set(Setting::ARCHIVE_DAYS, (string) $data['archive_days']);
        Setting::set(Setting::DASHBOARD_WIDGETS, implode(',', array_intersect(Setting::WIDGETS, $data['dashboard_widgets'] ?? [])));
        ActivityLog::record('settings_updated', null, sprintf('auto_assign=%d auto_assign_technician=%s escalate_overdue=%d backup_keep=%d',
            $request->boolean('auto_assign'), $data['auto_assign_technician_id'] ?? '-', $request->boolean('escalate_overdue'), $data['backup_keep']));

        return redirect()->route('settings.index')->with('ok', __('SettingsSaved'));
    }

    /** Assignable users, plus the chosen technician or admin while inactive, so saving other settings keeps them. */
    private function autoAssignCandidates(): Builder
    {
        $chosenId = (int) Setting::get(Setting::AUTO_ASSIGN_TECHNICIAN);

        return User::query()->where(fn (Builder $q) => $q->assignable()->orWhere(
            fn (Builder $chosen) => $chosen->whereKey($chosenId)->whereIn('role', User::assignableRoles())->where('is_developer', false)
        ));
    }

    public function backup(DatabaseBackup $backup): StreamedResponse
    {
        $name = $backup->fileName();
        ActivityLog::record('backup_downloaded', null, $name);

        return response()->streamDownload(function () use ($backup) {
            foreach ($backup->stream() as $chunk) {
                echo $chunk;
            }
        }, $name, ['Content-Type' => 'application/sql; charset=utf-8']);
    }

    public function resetData(Request $request, DataReset $reset): RedirectResponse
    {
        $request->validateWithBag('reset', ['password' => ['required', 'current_password']]);

        $deleted = $reset->run();
        ActivityLog::record('data_reset', null, 'rows='.array_sum($deleted));

        return redirect()->route('settings.index')->with('ok', __('DataResetDone'));
    }

    public function activity(Request $request): View
    {
        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $logs = ActivityLog::with('user')
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', Carbon::parse($d)->addDay()))
            ->latest('id')->paginate(50)->withQueryString();

        return view('settings.activity', [
            'logs' => $logs,
            'users' => User::query()->orderBy('full_name')->get(['id', 'full_name']),
            'actions' => ActivityLog::ACTIONS,
            'filters' => $filters,
        ]);
    }
}
