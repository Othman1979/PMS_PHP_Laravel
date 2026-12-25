<x-layouts.app :title="__('DeveloperSettings')">
    <h2 class="mb-1">{{ __('DeveloperSettings') }}</h2>
    <p class="text-muted small mb-3">{{ __('DeveloperSettings_Hint') }}</p>
    <div class="row g-4">
        <div class="col-lg-7">
            <x-card :title="__('Branding')">
                <div class="card-body">
                    <form method="post" action="{{ route('developer.settings.update') }}" enctype="multipart/form-data">
                        @csrf @method('put')
                        <div class="row g-3">
                            <x-form.input name="company_name_ar" :label="__('CompanyNameAr')" label-class="fw-semibold" :value="$nameAr" wrap="col-md-6" dir="rtl" maxlength="120" placeholder="{{ __('AppName', [], 'ar') }}" />
                            <x-form.input name="company_name_en" :label="__('CompanyNameEn')" label-class="fw-semibold" :value="$nameEn" wrap="col-md-6" dir="ltr" maxlength="120" placeholder="{{ __('AppName', [], 'en') }}" />
                            <x-form.input name="company_address" :label="__('CompanyAddress')" label-class="fw-semibold" :value="$address" wrap="col-md-7" maxlength="200" />
                            <x-form.input name="company_phone" :label="__('CompanyPhone')" label-class="fw-semibold" :value="$phone" wrap="col-md-5" dir="ltr" maxlength="40" />
                            <div class="col-12">
                                <label class="form-label fw-semibold" for="logo">{{ __('CompanyLogo') }}</label>
                                @if ($logoUrl)
                                    <div class="d-flex align-items-center gap-3 mb-2">
                                        <img src="{{ $logoUrl }}" alt="" style="height:56px;max-width:180px;object-fit:contain;background:#fff;border:1px solid var(--cmms-border);border-radius:6px;padding:4px">
                                        <x-form.check name="remove_logo" :label="__('RemoveLogo')" :switch="false" wrap="" />
                                    </div>
                                @endif
                                <x-form.file name="logo" :wrap="false" :hint="__('CompanyLogo_Hint')" accept=".png,.jpg,.jpeg,.webp,.svg" />
                            </div>
                        </div>
                        <button class="btn btn-primary mt-3">{{ __('Save') }}</button>
                    </form>
                </div>
            </x-card>
        </div>
        <div class="col-lg-5">
            <x-card :title="__('BrandingPreview')" class="mb-4">
                <div class="card-body">
                    <div class="small text-muted mb-1">العربية</div>
                    <div class="fw-bold fs-5" dir="rtl">{{ \App\Support\Branding::name('ar') }}</div>
                    <div class="small text-muted mt-3 mb-1">English</div>
                    <div class="fw-bold fs-5" dir="ltr">{{ \App\Support\Branding::name('en') }}</div>
                    <p class="text-muted small mt-3 mb-0">{{ __('BrandingWhere') }}</p>
                </div>
            </x-card>
            <x-card :title="__('DeveloperAccounts')">
                <div class="card-body">
                    <ul class="list-unstyled small mb-2">
                        @foreach ($developers as $dev)
                            <li class="d-flex justify-content-between"><span>{{ $dev->full_name }} <span class="text-muted">({{ $dev->username }})</span></span><x-active-badge :active="$dev->is_active" /></li>
                        @endforeach
                    </ul>
                    <p class="text-muted small mb-0">{{ __('DeveloperAccounts_Hint') }}</p>
                </div>
            </x-card>
        </div>
    </div>
</x-layouts.app>
