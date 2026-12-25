@props(['action', 'label' => null, 'confirm' => null, 'formClass' => 'd-inline'])
<form action="{{ $action }}" method="post" class="{{ $formClass }}" onsubmit="return confirm(@js($confirm ?? __('AreYouSure')))">
    @csrf
    @method('DELETE')
    <button {{ $attributes->class(['btn btn-sm btn-outline-danger']) }}>{{ $label ?? __('Delete') }}</button>
</form>
