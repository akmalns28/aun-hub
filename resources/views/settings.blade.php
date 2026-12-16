<x-layouts.employee title="Settings" :navigation="[]">
    <x-ui.page-header title="Settings" />

    <div class="page-body">
        <div class="container-xl">
            <div class="row">
                <div class="col-lg-8">
                    <x-ui.card title="Appearance">
                        <fieldset>
                            <legend class="visually-hidden">Theme preference</legend>
                            <div class="row g-2">
                                @foreach (['light' => ['Light', 'sun'], 'dark' => ['Dark', 'moon'], 'system' => ['System', 'device-desktop']] as $value => [$label, $icon])
                                    <div class="col-sm-4">
                                        <label class="form-selectgroup-item w-100">
                                            <input type="radio" name="theme" value="{{ $value }}" class="form-selectgroup-input"
                                                data-theme-preference @checked($value === 'system')>
                                            <span class="form-selectgroup-label d-flex align-items-center justify-content-start gap-2 p-3">
                                                <span class="form-selectgroup-check" aria-hidden="true"></span>
                                                <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
                                                {{ $label }}
                                            </span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    </x-ui.card>
                </div>
            </div>
        </div>
    </div>
</x-layouts.employee>
