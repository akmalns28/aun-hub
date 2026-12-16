@php($signedIn = auth('web')->check())

<x-layouts.public :navigation="[['label' => 'Beranda']]"
    :login-url="route($signedIn ? 'portal' : 'login')"
    :login-label="$signedIn ? 'Portal karyawan' : 'Masuk dengan SSO'">
    <x-ui.page-header title="AUN Hub" />

    <div class="page-body">
        <div class="container-xl">
            @if (session('keycloak.auth_error'))
                <div class="alert alert-danger" role="alert" data-auth-error>{{ session('keycloak.auth_error') }}</div>
            @endif

            <p class="text-secondary">Gunakan akun organisasi Anda untuk mengakses portal karyawan.</p>
        </div>
    </div>
</x-layouts.public>
