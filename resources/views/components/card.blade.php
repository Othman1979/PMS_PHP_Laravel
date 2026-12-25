@props(['title', 'headerClass' => ''])
<div {{ $attributes->class(['card']) }}>
    <div @class(['card-header', $headerClass])><strong>{{ $title }}</strong></div>
    {{ $slot }}
</div>
