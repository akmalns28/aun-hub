@php
    $identity = ['name' => 'Rani Adikara', 'department' => 'Departemen Cakrawala', 'division' => 'Divisi Operasi Meridian'];
    $applications = [
        ['Arsip Arunika', 'Dokumen', 'Departemen Cakrawala', 'Private', 'Online'],
        ['Atlas Meridian', 'Pemetaan', 'Departemen Nusa', 'Public', 'Online'],
        ['Bursa Lentera', 'Pengadaan', 'Departemen Samudra', 'Private', 'Maintenance'],
        ['Data Purnama', 'Analitik', 'Departemen Cakrawala', 'Private', 'Online'],
        ['Gerbang Segara', 'Operasional', 'Departemen Samudra', 'Private', 'Online'],
        ['Hub Cendana', 'Kolaborasi', 'Departemen Nusa', 'Public', 'Online'],
        ['Inventaris Bimasena', 'Aset', 'Departemen Nusa', 'Private', 'Maintenance'],
        ['Jadwal Kirana', 'Penjadwalan', 'Departemen Cakrawala', 'Public', 'Online'],
        ['Kanvas Tera', 'Desain', 'Departemen Samudra', 'Private', 'Online'],
        ['Katalog Sembada', 'Dokumen', 'Departemen Nusa', 'Public', 'Online'],
        ['Kendali Ranu', 'Operasional', 'Departemen Samudra', 'Private', 'Online'],
        ['Laporan Mahika', 'Analitik', 'Departemen Cakrawala', 'Private', 'Online'],
    ];
@endphp

<x-layouts.admin title="Dashboard"
    description="Ringkasan aplikasi fiktif dan pratinjau komponen administrasi."
    :breadcrumbs="[['label' => 'UI Preview', 'route' => 'ui.preview'], ['label' => 'Administrasi']]"
    :identity="$identity" :route-overrides="['admin.dashboard' => 'ui.preview.admin']"
    :can-view="fn (array $item): bool => true" show-unavailable
    home-route="ui.preview.admin" data-ui-preview>
    <x-slot:actions>
        <a class="btn btn-outline-secondary" href="{{ route('ui.preview.portal') }}">Portal karyawan</a>
        <x-ui.button icon="list-details" data-bs-toggle="modal" data-bs-target="#admin-form-preview">Pratinjau formulir</x-ui.button>
    </x-slot:actions>

    <div class="row row-cards">
        <section class="col-12">
            <x-ui.card title="Daftar aplikasi">
                <x-ui.datatable label="Daftar aplikasi fiktif">
                    <x-slot:head>
                        <tr>
                            <th scope="col" data-priority="1">Aplikasi</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Departemen</th>
                            <th scope="col">Visibilitas</th>
                            <th scope="col" data-priority="2">Status</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($applications as [$name, $category, $department, $visibility, $status])
                        <tr>
                            <td>{{ $name }}</td>
                            <td>{{ $category }}</td>
                            <td>{{ $department }}</td>
                            <td><x-ui.badge :color="$visibility === 'Public' ? 'blue' : 'secondary'">{{ $visibility }}</x-ui.badge></td>
                            <td><x-ui.badge :color="$status === 'Online' ? 'green' : 'yellow'">{{ $status }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-ui.datatable>
            </x-ui.card>
        </section>
        <section class="col-md-6">
            <x-ui.card title="Pengumuman" class="h-100">
                <x-ui.empty-state title="Belum ada pengumuman" icon="speakerphone" />
            </x-ui.card>
        </section>
        <section class="col-md-6">
            <x-ui.card title="Contoh status pemuatan" class="h-100">
                <x-ui.spinner label="Memuat ringkasan" small class="mb-3" />
                <x-ui.skeleton label="Memuat daftar" :lines="2" />
            </x-ui.card>
        </section>
    </div>

    <x-ui.modal id="admin-form-preview" title="Pratinjau formulir aplikasi" size="lg">
        <form id="admin-preview-form" class="row g-3" data-validate data-preview-submit>
            <div class="col-md-6">
                <x-form.input name="name" label="Nama aplikasi" required minlength="3" feedback="Masukkan minimal 3 karakter." />
            </div>
            <div class="col-md-6">
                <x-form.input type="url" name="url" label="URL aplikasi" placeholder="https://aplikasi.example.test"
                    required data-http-url feedback="Masukkan URL HTTP atau HTTPS yang valid." />
            </div>
            <div class="col-12">
                <x-form.textarea name="description" label="Deskripsi" rows="2" />
            </div>
            <div class="col-md-6">
                <x-form.select name="visibility" label="Visibilitas" :options="['public' => 'Public', 'private' => 'Private']"
                    required feedback="Pilih visibilitas aplikasi." />
            </div>
            <div class="col-md-6">
                <x-form.searchable-select name="department" label="Departemen" placeholder="Cari departemen"
                    :options="['cakrawala' => 'Departemen Cakrawala', 'nusa' => 'Departemen Nusa', 'samudra' => 'Departemen Samudra']"
                    required feedback="Pilih satu departemen." />
            </div>
            <div class="col-12">
                <x-form.multiple-select name="divisions" label="Divisi" placeholder="Cari divisi"
                    :options="['arunika' => 'Divisi Inovasi Arunika', 'meridian' => 'Divisi Operasi Meridian', 'lentera' => 'Divisi Layanan Lentera']"
                    required feedback="Pilih minimal satu divisi." />
            </div>
            <div class="col-md-6">
                <x-form.checkbox name="requires_auth" label="Perlu login" checked />
            </div>
            <div class="col-md-6">
                <x-form.switch name="available" label="Aplikasi tersedia" />
            </div>
        </form>
        <x-slot:footer>
            <x-ui.button type="reset" variant="outline-secondary" form="admin-preview-form">Atur ulang</x-ui.button>
            <x-ui.button type="submit" form="admin-preview-form" data-preview-submit-button disabled>Simpan contoh</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-layouts.admin>
