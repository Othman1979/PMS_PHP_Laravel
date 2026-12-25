{{-- The joined scripts of every page; the attributes are read by form-dialog.js, push.js and combo-select.js. --}}
<script src="{{ \App\Support\AssetBundle::url('app.js') }}" data-user="{{ auth()->id() }}" data-empty="{{ __('NoResults') }}" {{ $attributes }}></script>
