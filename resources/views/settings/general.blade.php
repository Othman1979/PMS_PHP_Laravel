<x-layouts.app :title="__('GeneralSettings')">
    <h2 class="mb-3">{{ __('GeneralSettings') }}</h2>
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><strong>{{ __('WorkflowSettings') }}</strong></div>
                <div class="card-body">
                    <form method="post" action="{{ route('settings.update') }}">
                        @csrf @method('put')
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="auto_assign" name="auto_assign" value="1" @checked($autoAssign)>
                            <label class="form-check-label fw-semibold" for="auto_assign">{{ __('AutoAssign') }}</label>
                            <div class="form-text">{{ __('AutoAssign_Hint') }}</div>
                        </div>
                        <div class="mb-3 ms-4" id="autoAssignTechnicianBox" @unless($autoAssign) hidden @endunless>
                            <label class="form-label fw-semibold" for="auto_assign_technician_id">{{ __('AutoAssignTechnician') }}</label>
                            <select id="auto_assign_technician_id" name="auto_assign_technician_id" class="form-select" style="max-width:320px">
                                <option value="">{{ __('AutoAssignLeastBusy') }}</option>
                                @foreach ($technicians as $technician)
                                    <option value="{{ $technician->id }}" @selected((int) old('auto_assign_technician_id', $autoAssignTechnicianId) === $technician->id)>{{ $technician->full_name }}@unless($technician->is_active) ({{ __('Inactive') }})@endunless</option>
                                @endforeach
                            </select>
                            <div class="form-text">{{ __('AutoAssignTechnician_Hint') }}</div>
                            @error('auto_assign_technician_id')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="escalate_overdue" name="escalate_overdue" value="1" @checked($escalateOverdue)>
                            <label class="form-check-label fw-semibold" for="escalate_overdue">{{ __('EscalateOverdue') }}</label>
                            <div class="form-text">{{ __('EscalateOverdue_Hint') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="backup_keep">{{ __('BackupKeep') }}</label>
                            <input id="backup_keep" name="backup_keep" type="number" min="1" max="365" class="form-control" style="max-width:140px" value="{{ old('backup_keep', $backupKeep) }}" required>
                            <div class="form-text">{{ __('BackupKeep_Hint') }}</div>
                            @error('backup_keep')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="archive_days">{{ __('ArchiveDays') }}</label>
                            <input id="archive_days" name="archive_days" type="number" min="1" max="3650" class="form-control" style="max-width:140px" value="{{ old('archive_days', $archiveDays) }}" required>
                            <div class="form-text">{{ __('ArchiveDays_Hint') }}</div>
                            @error('archive_days')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <fieldset class="mb-3">
                            <legend class="fs-6 fw-semibold">{{ __('DashboardWidgets') }}</legend>
                            <div class="form-text mb-2">{{ __('DashboardWidgetsHint') }}</div>
                            <div class="row">
                                @foreach (\App\Models\Setting::WIDGETS as $widget)
                                    <div class="col-sm-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="dashboard_widgets[]" value="{{ $widget }}" id="widget_{{ $widget }}" @checked(in_array($widget, old('dashboard_widgets', $widgets), true))>
                                            <label class="form-check-label" for="widget_{{ $widget }}">{{ __('Widget_'.$widget) }}</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                        <button class="btn btn-primary">{{ __('Save') }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card mb-4">
                <div class="card-header"><strong>{{ __('Backup') }}</strong></div>
                <div class="card-body">
                    <p class="text-muted small">{{ __('Backup_Hint') }}</p>
                    <form method="post" action="{{ route('settings.backup') }}">
                        @csrf
                        <button class="btn btn-success">⬇ {{ __('DownloadBackup') }}</button>
                    </form>
                    @if ($backups->isNotEmpty())
                        <hr>
                        <div class="small fw-semibold mb-1">{{ __('ScheduledBackups') }}</div>
                        <ul class="list-unstyled small mb-0">
                            @foreach ($backups as $f)
                                <li class="d-flex justify-content-between"><span dir="ltr">{{ $f->getFilename() }}</span><span class="text-muted">{{ number_format($f->getSize() / 1024) }} KB</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><strong>{{ __('ActivityLog') }}</strong></div>
                <div class="card-body">
                    <p class="text-muted small mb-2">{{ __('ActivityLog_Hint') }}</p>
                    <a class="btn btn-outline-secondary" href="{{ route('settings.activity') }}">{{ __('OpenActivityLog') }}</a>
                </div>
            </div>
            <div class="card mt-4 border-danger">
                <div class="card-header text-danger"><strong>{{ __('ResetData') }}</strong></div>
                <div class="card-body">
                    <p class="text-muted small">{{ __('ResetData_Hint') }}</p>
                    <form method="post" action="{{ route('settings.reset-data') }}" onsubmit="return confirm(@js(__('ResetData_Confirm')))">
                        @csrf
                        <label class="form-label fw-semibold" for="reset_password">{{ __('ResetData_Password') }}</label>
                        <input id="reset_password" name="password" type="password" class="form-control mb-2" style="max-width:260px" autocomplete="current-password" required>
                        @error('password', 'reset')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <button class="btn btn-danger">{{ __('ResetData') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <x-slot:scripts>
        <script>
            document.getElementById('auto_assign').addEventListener('change', e => {
                document.getElementById('autoAssignTechnicianBox').hidden = !e.target.checked;
            });
        </script>
    </x-slot:scripts>
</x-layouts.app>
