@props(['value'])
<form method="get" class="row g-2 mb-3" role="search">
    <div class="col-auto"><input type="search" name="q" value="{{ $value }}" class="form-control" placeholder="{{ __('Search') }}" aria-label="{{ __('Search') }}"></div>
    <div class="col-auto"><button class="btn btn-outline-secondary">{{ __('Search') }}</button></div>
</form>
