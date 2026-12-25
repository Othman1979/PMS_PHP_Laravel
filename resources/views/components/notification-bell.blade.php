<div class="dropdown" id="notifBell">
    <button type="button" class="titlebar-btn position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="{{ __('Notifications') }}">
        <x-bell-icon size="17" />
        <span class="notif-count badge rounded-pill bg-danger d-none">0</span>
    </button>
    <div class="dropdown-menu dropdown-menu-end notif-menu">
        <div class="d-flex justify-content-between align-items-center px-3 py-2">
            <strong>{{ __('Notifications') }}</strong>
            <a href="#" id="notifReadAll" class="small">{{ __('MarkAllRead') }}</a>
        </div>
        <div class="dropdown-divider m-0"></div>
        <div id="notifList" class="notif-list"><div class="dropdown-item-text text-muted small">{{ __('NoNotifications') }}</div></div>
    </div>
</div>
