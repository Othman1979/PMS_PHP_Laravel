@props(['title', 'headerClass' => '', 'note' => null])
<div {{ $attributes->class(['card']) }}>
    <div @class(['card-header', $headerClass])><strong>{{ $title }}</strong>{{ $note }}</div>
    {{ $slot }}
</div>
