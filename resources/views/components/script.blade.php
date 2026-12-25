@props(['src', 'config' => null])
<script src="{{ \App\Support\Asset::url($src) }}" {{ $attributes }}@if ($config !== null) data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE) }}"@endif></script>
