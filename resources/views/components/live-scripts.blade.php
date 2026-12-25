@auth
    @php
        $app = config('reverb.apps.apps.0', []);
        $live = config('broadcasting.default') === 'reverb' && filled($app['key'] ?? null);
        $server = $app['options'] ?? [];
    @endphp
    <meta name="cmms-live" content="{{ json_encode([
        'key' => $live ? $app['key'] : null,
        'host' => $server['host'] ?? request()->getHost(),
        'port' => (int) ($server['port'] ?? 443),
        'scheme' => $server['scheme'] ?? 'https',
        'authEndpoint' => url('/broadcasting/auth'),
        'userId' => auth()->id(),
        'listUrl' => route('notifications.index'),
        'changesUrl' => route('live.changes'),
        'now' => now()->toIso8601String(),
        'readAllUrl' => route('notifications.read-all'),
        'openUrl' => route('notifications.open', '__ID__'),
        't' => [
            'view' => __('ViewDetails'), 'changed' => __('RequestChanged'), 'reloading' => __('Live_Reloading'),
            'refresh' => __('Live_Refresh'), 'updatedElsewhere' => __('Live_UpdatedElsewhere'), 'none' => __('NoNotifications'), 'error' => __('Error_Generic'),
        ],
    ], JSON_UNESCAPED_UNICODE) }}">
    @if ($live)
        <x-script src="lib/pusher/pusher.min.js" />
        <x-script src="lib/echo/echo.iife.js" />
    @endif
    <x-script src="js/live.js" />
@endauth
