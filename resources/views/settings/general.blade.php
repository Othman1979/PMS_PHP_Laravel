<x-layouts.app :title="__('GeneralSettings')">
    <h2 class="mb-3">{{ __('GeneralSettings') }}</h2>
    <div class="row g-4">
        <div class="col-lg-6">
            <x-card :title="__('WorkflowSettings')">
                <div class="card-body">
                    <form method="post" action="{{ route('settings.update') }}">
                        @csrf @method('put')
                        <x-form.check name="auto_assign" :label="__('AutoAssign')" label-class="fw-semibold" :checked="$autoAssign" :hint="__('AutoAssign_Hint')" role="switch" />
                        <div class="mb-3 ms-4" id="autoAssignTechnicianBox" @unless(old('auto_assign', $autoAssign)) hidden @endunless>
                            <x-form.select name="auto_assign_technician_id" :label="__('AutoAssignTechnician')" label-class="fw-semibold" :wrap="false" :hint="__('AutoAssignTechnician_Hint')" style="max-width:320px"
                                :options="$technicians" :text="fn ($t) => $t->full_name.($t->is_active ? '' : ' ('.__('Inactive').')')" :value="$autoAssignTechnicianId" :placeholder="__('AutoAssignLeastBusy')" />
                        </div>
                        <x-form.check name="escalate_overdue" :label="__('EscalateOverdue')" label-class="fw-semibold" :checked="$escalateOverdue" :hint="__('EscalateOverdue_Hint')" role="switch" />
                        <x-form.input name="backup_keep" :label="__('BackupKeep')" label-class="fw-semibold" :value="$backupKeep" :hint="__('BackupKeep_Hint')" type="number" min="1" max="365" style="max-width:140px" required />
                        <x-form.input name="archive_days" :label="__('ArchiveDays')" label-class="fw-semibold" :value="$archiveDays" :hint="__('ArchiveDays_Hint')" type="number" min="1" max="3650" style="max-width:140px" required />
                        <fieldset class="mb-3">
                            <legend class="fs-6 fw-semibold">{{ __('DashboardWidgets') }}</legend>
                            <input type="hidden" name="dashboard_widgets">
                            <div class="form-text mb-2">{{ __('DashboardWidgetsHint') }}</div>
                            <div class="row">
                                @foreach (\App\Models\Setting::WIDGETS as $widget)
                                    <div class="col-sm-6">
                                        <x-form.check name="dashboard_widgets[]" id="widget_{{ $widget }}" :value="$widget" :label="__('Widget_'.$widget)" :checked="in_array($widget, old('dashboard_widgets', $widgets) ?? [], true)" :switch="false" wrap="" />
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                        <button class="btn btn-primary">{{ __('Save') }}</button>
                    </form>
                </div>
            </x-card>
        </div>
        <div class="col-lg-6">
            <x-card :title="__('Backup')" class="mb-4">
                <div class="card-body">
                    <p class="text-muted small">{{ __('Backup_Hint') }}</p>
                    <form method="post" action="{{ route('settings.backup') }}" data-repeat>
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
            </x-card>
            <x-card :title="__('ActivityLog')">
                <div class="card-body">
                    <p class="text-muted small mb-2">{{ __('ActivityLog_Hint') }}</p>
                    <a class="btn btn-outline-secondary" href="{{ route('settings.activity') }}">{{ __('OpenActivityLog') }}</a>
                </div>
            </x-card>
            <x-card :title="__('ResetData')" class="mt-4 border-danger" header-class="text-danger">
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
            </x-card>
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
