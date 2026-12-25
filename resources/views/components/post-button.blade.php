@props(['action', 'formClass' => 'd-inline', 'confirm' => null, 'fields' => []])
<form action="{{ $action }}" method="post" class="{{ $formClass }}" @if ($confirm) onsubmit="return confirm(@js($confirm))" @endif>
    @csrf
    @foreach ($fields as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <button {{ $attributes }}>{{ $slot }}</button>
</form>
