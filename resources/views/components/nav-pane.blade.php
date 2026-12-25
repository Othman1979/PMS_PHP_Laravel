@props(['user'])
<nav class="navpane" id="navPane" aria-label="{{ __('Menu') }}">
    @foreach (\App\Support\Menu::for($user) as $heading => $links)
        @if ($heading !== '')
            <div class="navpane-header">{{ $heading }}</div>
        @endif
        @foreach ($links as $link)
            <a @class(['navpane-item', 'active' => $link['active']]) href="{{ $link['url'] }}" title="{{ $link['label'] }}" @if ($link['active']) aria-current="page" @endif>
                {{ \App\Support\Icons::svg($link['icon']) }}
                <span>{{ $link['label'] }}</span>
            </a>
        @endforeach
    @endforeach
</nav>
<div class="navpane-backdrop" id="paneBackdrop"></div>
