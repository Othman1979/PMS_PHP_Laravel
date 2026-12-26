<x-layouts.app :title="__('ChangePassword')">
    <h2>{{ __('ChangePassword') }}</h2>
    <div class="row"><div class="col-md-6 col-lg-4">
        <form method="post" action="{{ route('password.update') }}" class="card card-body">
            @csrf @method('put')
            <x-form.input name="current_password" :label="__('CurrentPassword')" type="password" required autocomplete="current-password" />
            <x-form.input name="password" :label="__('NewPassword')" :hint="__('PasswordMinHint', ['count' => \App\Models\User::PASSWORD_MIN])" type="password" required autocomplete="new-password" minlength="{{ \App\Models\User::PASSWORD_MIN }}" />
            <x-form.input name="password_confirmation" :label="__('ConfirmPassword')" type="password" required autocomplete="new-password" />
            <button class="btn btn-primary">{{ __('Save') }}</button>
        </form>
    </div></div>
</x-layouts.app>
