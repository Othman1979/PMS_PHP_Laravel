@props(['title' => null, 'titleClass' => ''])
<div {{ $attributes->class(['d-flex justify-content-between align-items-center mb-3']) }}>
    <h2 @class(['mb-0', $titleClass])>{{ $title }}</h2>
    {{ $slot }}
</div>
