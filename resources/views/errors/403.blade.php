@extends('errors.layout', [
    'status' => 403,
    'title' => 'Akses ditolak',
    'message' => 'Halaman ini tidak tersedia untuk akun Anda.',
])

@section('error-actions')
    @auth('web')
        <div class="d-flex flex-wrap justify-content-center gap-2">
            @can('portal.access')
                @unless (request()->routeIs('portal'))
                    <a class="btn btn-outline-secondary" href="{{ route('portal') }}">Portal karyawan</a>
                @endunless
            @endcan
            @can('admin.access')
                @unless (request()->routeIs('admin.dashboard'))
                    <a class="btn btn-outline-secondary" href="{{ route('admin.dashboard') }}">Administrasi</a>
                @endunless
            @endcan
            @can('settings.manage')
                @unless (request()->routeIs('settings'))
                    <a class="btn btn-outline-secondary" href="{{ route('settings') }}">Settings</a>
                @endunless
            @endcan
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-primary">Keluar</button>
            </form>
        </div>
    @else
        <a class="btn btn-primary" href="{{ route('home') }}">Kembali ke beranda</a>
    @endauth
@endsection
