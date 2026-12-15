<!doctype html>
<html lang="id" data-bs-theme="light">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>AUN Hub - UI Preview</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body data-ui-preview>
    <div class="page">
        <header class="navbar">
            <div class="container-xl justify-content-between gap-2">
                <a class="navbar-brand" href="{{ url('/') }}">
                    <i class="ti ti-apps me-2" aria-hidden="true"></i>
                    AUN Hub
                </a>
                <button type="button" class="btn btn-outline-secondary" data-preview-theme aria-pressed="false">
                    <i class="ti ti-moon me-1" aria-hidden="true"></i>
                    Mode gelap
                </button>
            </div>
        </header>

        <main class="page-wrapper">
            <div class="page-header">
                <div class="container-xl">
                    <div class="page-pretitle">Design System</div>
                    <h1 class="page-title">Component Preview</h1>
                </div>
            </div>

            <div class="page-body">
                <div class="container-xl">
                    <div class="row row-cards">
                        <section class="col-lg-6">
                            <div class="card h-100">
                                <div class="card-body">
                                    <span class="avatar avatar-lg bg-primary-lt mb-3">
                                        <i class="ti ti-apps" aria-hidden="true"></i>
                                    </span>
                                    <h2 class="card-title">Odoo ERP</h2>
                                    <p class="text-secondary">Enterprise Resource Planning</p>
                                    <div class="d-flex flex-wrap gap-2">
                                        <span class="badge bg-blue-lt">Public</span>
                                        <span class="badge bg-green-lt">Online</span>
                                    </div>
                                    <button type="button" class="btn btn-primary mt-3"
                                        data-toast="info" data-message="Ini kartu contoh. Tidak ada aplikasi yang dibuka.">
                                        <i class="ti ti-external-link me-1" aria-hidden="true"></i>
                                        Open Application
                                    </button>
                                </div>
                            </div>
                        </section>

                        <section class="col-lg-6">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h2 class="card-title">Tombol dan badge</h2>
                                </div>
                                <div class="card-body">
                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        <button type="button" class="btn btn-primary">Primary</button>
                                        <button type="button" class="btn btn-success">Success</button>
                                        <button type="button" class="btn btn-danger">Danger</button>
                                        <button type="button" class="btn btn-outline-secondary">Secondary</button>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <span class="badge bg-blue-lt">Public</span>
                                        <span class="badge bg-secondary-lt">Private</span>
                                        <span class="badge bg-green-lt">Online</span>
                                        <span class="badge bg-yellow-lt">Maintenance</span>
                                    </div>
                                </div>
                            </div>
                        </section>

                        @php
                            $variants = [
                                'success' => ['Berhasil', 'success', 'Tindakan contoh berhasil.'],
                                'error' => ['Gagal', 'danger', 'Tindakan contoh gagal.'],
                                'warning' => ['Peringatan', 'warning', 'Periksa kembali pilihan Anda.'],
                                'info' => ['Informasi', 'info', 'Ini pesan informasi dari pratinjau.'],
                            ];
                        @endphp

                        <section class="col-lg-6">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h2 class="card-title">Toastify</h2>
                                </div>
                                <div class="card-body d-flex flex-wrap align-content-start gap-2">
                                    @foreach ($variants as $type => [$label, $color, $message])
                                        <button type="button" class="btn btn-outline-{{ $color }}"
                                            data-toast="{{ $type }}" data-message="{{ $message }}">{{ $label }}</button>
                                    @endforeach
                                </div>
                            </div>
                        </section>

                        <section class="col-lg-6">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h2 class="card-title">SweetAlert2</h2>
                                </div>
                                <div class="card-body">
                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        @foreach ($variants as $type => [$label, $color, $message])
                                            <button type="button" class="btn btn-outline-{{ $color }}"
                                                data-alert="{{ $type }}" data-title="{{ $label }}"
                                                data-message="{{ $message }}">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-outline-primary" data-confirm="action"
                                            data-title="Lanjutkan tindakan contoh?"
                                            data-message="Konfirmasi untuk mencoba alur persetujuan.">Konfirmasi</button>
                                        <button type="button" class="btn btn-outline-danger" data-confirm="delete"
                                            data-title="Hapus aplikasi contoh?"
                                            data-message="Ini simulasi. Daftar aplikasi akan tetap utuh.">Simulasi hapus</button>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <div class="col-12">
                            <form class="row row-cards" data-preview-validation>
                                <section class="col-lg-6">
                                    <div class="card h-100">
                                        <div class="card-header">
                                            <h2 class="card-title">Validasi formulir</h2>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-3">
                                                <label class="form-label required" for="application-name">Nama aplikasi</label>
                                                <input class="form-control" id="application-name" name="application_name"
                                                    type="text" placeholder="Nama aplikasi" required minlength="3"
                                                    aria-describedby="application-name-feedback">
                                                <div class="invalid-feedback" id="application-name-feedback">
                                                    Masukkan nama aplikasi dengan minimal 3 karakter.
                                                </div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label required" for="application-email">Email penanggung jawab</label>
                                                <input class="form-control" id="application-email" name="email" type="email"
                                                    placeholder="tim@example.test" required aria-describedby="application-email-feedback">
                                                <div class="invalid-feedback" id="application-email-feedback">
                                                    Masukkan alamat email yang valid.
                                                </div>
                                            </div>
                                            <div>
                                                <label class="form-label required" for="application-url">URL aplikasi</label>
                                                <input class="form-control" id="application-url" name="url" type="url"
                                                    placeholder="https://aplikasi.example.test" required data-http-url
                                                    aria-describedby="application-url-feedback">
                                                <div class="invalid-feedback" id="application-url-feedback">
                                                    Masukkan URL lengkap dengan skema http:// atau https://.
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </section>

                                <section class="col-lg-6">
                                    <div class="card h-100">
                                        <div class="card-header">
                                            <h2 class="card-title">Komponen pilihan</h2>
                                        </div>
                                        <div class="card-body">
                                            <div class="mb-3">
                                                <label class="form-label required" for="application-visibility">Visibilitas · Pilihan bawaan</label>
                                                <select class="form-select" id="application-visibility" name="visibility" required
                                                    aria-describedby="application-visibility-feedback">
                                                    <option value="">Pilih visibilitas</option>
                                                    <option value="public">Public</option>
                                                    <option value="private">Private</option>
                                                </select>
                                                <div class="invalid-feedback" id="application-visibility-feedback">Pilih visibilitas aplikasi.</div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label required" for="application-department">Departemen · Pilihan tunggal</label>
                                                <select class="form-select" id="application-department" name="department" required
                                                    data-tom-select data-placeholder="Cari departemen"
                                                    aria-describedby="application-department-feedback">
                                                    <option value="">Pilih departemen</option>
                                                    <option value="cakrawala">Departemen Cakrawala</option>
                                                    <option value="nusa">Departemen Nusa</option>
                                                    <option value="samudra">Departemen Samudra</option>
                                                    <option value="andara">Departemen Andara</option>
                                                </select>
                                                <div class="invalid-feedback" id="application-department-feedback">Pilih satu departemen.</div>
                                            </div>
                                            <div>
                                                <label class="form-label required" for="application-divisions">Divisi · Pilihan ganda</label>
                                                <select class="form-select" id="application-divisions" name="divisions[]" multiple required
                                                    data-tom-select data-placeholder="Cari divisi"
                                                    aria-describedby="application-divisions-feedback">
                                                    <option value="arunika">Divisi Inovasi Arunika</option>
                                                    <option value="meridian">Divisi Operasi Meridian</option>
                                                    <option value="lentera">Divisi Layanan Lentera</option>
                                                    <option value="purnama">Divisi Analitik Purnama</option>
                                                    <option value="segara">Divisi Riset Segara</option>
                                                </select>
                                                <div class="invalid-feedback" id="application-divisions-feedback">Pilih minimal satu divisi.</div>
                                            </div>
                                        </div>
                                    </div>
                                </section>

                                <div class="col-12 d-flex flex-wrap gap-2">
                                    <button type="submit" class="btn btn-primary" disabled>Simpan contoh</button>
                                    <button type="reset" class="btn btn-outline-secondary">Atur ulang</button>
                                </div>
                            </form>
                        </div>

                        @php
                            $applications = [
                                ['Arsip Arunika', 'Dokumen', 'Departemen Cakrawala', 'Private', 'Online'],
                                ['Atlas Meridian', 'Pemetaan', 'Departemen Nusa', 'Public', 'Online'],
                                ['Bursa Lentera', 'Pengadaan', 'Departemen Samudra', 'Private', 'Maintenance'],
                                ['Data Purnama', 'Analitik', 'Departemen Andara', 'Private', 'Online'],
                                ['Gerbang Segara', 'Operasional', 'Departemen Samudra', 'Private', 'Online'],
                                ['Hub Cendana', 'Kolaborasi', 'Departemen Andara', 'Public', 'Online'],
                                ['Inventaris Bimasena', 'Aset', 'Departemen Nusa', 'Private', 'Maintenance'],
                                ['Jadwal Kirana', 'Penjadwalan', 'Departemen Cakrawala', 'Public', 'Online'],
                                ['Kanvas Tera', 'Desain', 'Departemen Andara', 'Private', 'Online'],
                                ['Katalog Sembada', 'Dokumen', 'Departemen Nusa', 'Public', 'Online'],
                                ['Kendali Ranu', 'Operasional', 'Departemen Samudra', 'Private', 'Online'],
                                ['Laporan Mahika', 'Analitik', 'Departemen Cakrawala', 'Private', 'Online'],
                                ['Meja Bantu Sagara', 'Dukungan', 'Departemen Samudra', 'Public', 'Maintenance'],
                                ['Portal Widyatama', 'Kolaborasi', 'Departemen Cakrawala', 'Public', 'Online'],
                                ['Register Senandika', 'Aset', 'Departemen Andara', 'Private', 'Online'],
                                ['Ruang Belajar Nirmala', 'Pelatihan', 'Departemen Nusa', 'Public', 'Online'],
                                ['Sistem Tiket Kencana', 'Dukungan', 'Departemen Cakrawala', 'Private', 'Maintenance'],
                                ['Survei Binar', 'Analitik', 'Departemen Andara', 'Public', 'Online'],
                            ];
                        @endphp

                        <section class="col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h2 class="card-title" id="preview-table-title">DataTables · Aplikasi fiktif</h2>
                                </div>
                                <div class="card-body aun-table-panel">
                                    <table class="table table-vcenter table-striped w-100" data-preview-table
                                        aria-labelledby="preview-table-title">
                                        <thead>
                                            <tr>
                                                <th scope="col" data-priority="1">Aplikasi</th>
                                                <th scope="col">Kategori</th>
                                                <th scope="col">Departemen</th>
                                                <th scope="col">Visibilitas</th>
                                                <th scope="col" data-priority="2">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($applications as [$name, $category, $department, $visibility, $status])
                                                <tr>
                                                    <td>{{ $name }}</td>
                                                    <td>{{ $category }}</td>
                                                    <td>{{ $department }}</td>
                                                    <td><span class="badge {{ $visibility === 'Public' ? 'bg-blue-lt' : 'bg-secondary-lt' }}">{{ $visibility }}</span></td>
                                                    <td><span class="badge {{ $status === 'Online' ? 'bg-green-lt' : 'bg-yellow-lt' }}">{{ $status }}</span></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>

</html>
