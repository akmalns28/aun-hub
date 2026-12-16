<x-layouts.public :navigation="[]" :login-url="route('login')">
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
