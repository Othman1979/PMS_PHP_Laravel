<x-layouts.app :title="__('Login')">
    <div class="login-wrap">
        <div class="login-card">
            <div class="login-hero">
                @if ($logo = \App\Support\Branding::logoUrl())
                    <img class="hero-logo" src="{{ $logo }}" alt="">
                @else
                    <span class="hero-icon"><x-brand-icon size="30" /></span>
                @endif
                <h2>{{ \App\Support\Branding::name() }}</h2>
                <div class="hero-app">{{ __('AppName') }}</div>
                <p>{{ __('LoginTagline') }}</p>
            </div>
            <div class="login-form-side">
                <h3>{{ __('Login') }}</h3>
                <form method="post" action="{{ route('login') }}">
                    @csrf
                    <x-form.input name="username" :label="__('UserName')" autocomplete="username" autocapitalize="none" autofocus required />
                    <x-form.input name="password" :label="__('Password')" type="password" autocomplete="current-password" required />
                    <x-form.check name="remember" :label="__('RememberMe')" :checked="true" :switch="false" wrap="mb-4" />
                    <button type="submit" class="btn btn-primary w-100 py-2">{{ __('Login') }}</button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
