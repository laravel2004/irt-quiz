# Rencana Implementasi: Redirect Tombol Preview Export Rekap Presensi ke Halaman Baru (Bukan di Dalam Modal)

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk memindahkan tampilan **Preview Rekap Presensi (Excel & CSV)** pada halaman `/admin/classrooms` (termasuk halaman ber-paginasi seperti `/admin/classrooms?page=2`) dari yang sebelumnya tampil di dalam modal `#exportAttendanceModal` menjadi **redirect ke halaman baru khusus (`GET /admin/classrooms/attendances/preview`)**.

Dengan perubahan ini:
- Modal `#exportAttendanceModal` pada `/admin/classrooms` kembali **ringkas dan bersih** (hanya berisi filter rentang tanggal, keterangan warna Excel, serta tombol **Batal**, **Preview**, dan **Download Excel / Download CSV**).
- Saat pengguna mengklik tombol **Preview** di dalam modal, browser melakukan validasi rentang tanggal lalu **berpindah (redirect) ke halaman baru** `GET /admin/classrooms/attendances/preview?format=...&start_date=...&end_date=...&return_page=...` yang menampilkan tabel matriks rekap presensi secara lega (*full-width*), lengkap dengan filter ubah tanggal/format langsung di halaman preview, tombol **Download Excel** & **Download CSV**, serta tombol **Kembali ke Daftar Classroom** yang mengingat posisi halaman asal (misalnya `/admin/classrooms?page=2`).

---

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru, tidak perlu route baru, dan tidak perlu install package baru.**
>    - Route `GET /admin/classrooms/attendances/preview` (`admin.classrooms.attendances.preview`) **sudah terdaftar** di `routes/web.php` di dalam grup `SuperAdminMiddleware` dan berada sebelum `/admin/classrooms/{id}`.
>    - Service `App\Services\ClassroomAttendanceRecapExportService::buildPreviewPayload()` **sudah ada** dan tetap dipakai sebagai *single source of truth* agar isi halaman preview 100% identik dengan file export.
> 2. **Dual Response di `previewRecap()` (HTML Halaman Baru + Backward-Compatible JSON):**
>    - Jika request adalah browser GET biasa (`! $request->ajax() && ! $request->wantsJson()`), `previewRecap()` melakukan validasi standar `$validator->validate()` lalu merender view baru `resources/views/admin/classrooms/attendance_preview.blade.php`.
>    - Jika request adalah AJAX/JSON (`$request->ajax() || $request->wantsJson()`), tetap kembalikan JSON (`validationResponse` 422 saat error, `successResponse` 200 saat sukses).
> 3. **Proteksi Open-Redirect pada Tombol "Kembali ke Daftar Classroom":**
>    - Jangan menerima parameter `return_url` mentah dari query string!
>    - Hanya terima parameter query yang di-whitelist (`return_page` integer > 0, `return_search` string, `return_status` hanya `'active'` atau `'inactive'`), lalu bangun `$backUrl` secara aman melalui `route('admin.classrooms.index', $backQuery)`.
>    - Dengan cara ini, pengguna yang membuka Preview dari `/admin/classrooms?page=2` akan kembali persis ke `/admin/classrooms?page=2` saat menekan tombol **Kembali ke Daftar Classroom**.
> 4. **Bersihkan Kode Preview Lama dari `resources/views/admin/classrooms/index.blade.php`:**
>    - Hapus `#exportPreviewSection`, `#exportPreviewTable`, CSS `.export-preview-*`, `.export-modal-content.is-expanded`, serta fungsi JS AJAX (`loadExportAttendancePreview`, `renderExportPreview`, `resetExportPreview`, `checkExportPreviewStale`, `escapeExportHtml`, `AbortController`) dari `index.blade.php` agar tidak ada *dead code*.
> 5. **JANGAN Ubah ID Elemen & Route Eksisting yang Diuji `AdminClassroomRecapExportTest`:**
>    - Pertahankan `id="exportAttendanceModal"`, `id="exportStartDate"`, `id="exportEndDate"`, tombol `Export Excel`, `Export CSV`, dan `route('admin.classrooms.attendances.export')` di `index.blade.php`.
> 6. **JANGAN Gunakan Class `.data-table` pada Tabel Matriks di Halaman Preview:**
>    - Di `public/css/app.css`, `.data-table tr:hover` menggunakan `!important` yang akan menimpa warna hijau/kuning sel Excel. Gunakan class khusus `.preview-matrix-table` dengan `border-collapse: separate; border-spacing: 0;` agar *sticky header* & *sticky column* rapi.
> 7. **Keamanan XSS di Blade:**
>    - Di `attendance_preview.blade.php`, selalu tampilkan data dinamis (`$mentor['name']`, `$cell['text']`, `$row['day_name']`, `$row['date']`) memakai `{{ ... }}` (bukan `{!! ... !!}`).

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (`superadmin`)
1. Pengguna membuka `/admin/classrooms` atau halaman ber-paginasi seperti `/admin/classrooms?page=2`.
2. Pengguna mengklik **Export Excel** atau **Export CSV** → modal **`#exportAttendanceModal`** terbuka dalam ukuran ringkas (`max-width: 500px`).
3. Pengguna memilih **Tanggal Mulai** & **Tanggal Akhir**, lalu mengklik tombol **Preview** (`#previewExportBtn`):
   - Frontend memvalidasi rentang tanggal (`start_date`, `end_date`, `end_date >= start_date`, maks 366 hari).
   - Modal ditutup dan browser langsung diarahkan (*redirect*) ke:
     `GET /admin/classrooms/attendances/preview?format={xlsx|csv}&start_date={YYYY-MM-DD}&end_date={YYYY-MM-DD}&return_page={page}`
4. Halaman baru **`Preview Rekap Presensi Classroom`** (`attendance_preview.blade.php`) tampil penuh:
   - **Bar Atas**: Tombol **Kembali ke Daftar Classroom** (mengembalikan ke `/admin/classrooms?page=2` jika berasal dari halaman 2) serta tombol langsung **Download Excel** dan **Download CSV**.
   - **Form Filter**: Pengguna bisa langsung mengubah **Tanggal Mulai**, **Tanggal Akhir**, atau **Format Preview** (`Excel (.xlsx)` / `CSV (.csv)`) lalu klik **Tampilkan Preview** tanpa perlu kembali ke halaman daftar classroom.
   - **4 Kartu Ringkasan**: Periode & Jumlah Hari, Jumlah Mentor, Total Pertemuan Sudah Presensi, dan Format Preview aktif.
   - **Card Tabel Matriks Full-Width** (`max-height: 68vh; overflow: auto;`):
     - **Mode Excel (`xlsx`)**: Header 2 baris (`Hari`, `Tanggal` `rowspan="2"`, `Nama Mentor` `colspan="N"`), sel hijau (`#bbf7d0`) untuk `submitted` & kuning (`#fef08a`) untuk `pending`, baris bawah `TOTAL PERTEMUAN` (`colspan="2"`).
     - **Mode CSV (`csv`)**: Header 1 baris datar (`Hari`, `Tanggal`, nama mentor), sel teks polos putih, baris bawah `TOTAL PERTEMUAN` + kolom tanggal kosong + angka total.
     - **0 Mentor**: Menampilkan pesan kosong yang rapi (*"Belum ada mentor (Admin Sesi) yang terdaftar."*).
5. Jika pengguna langsung mengklik **Download Excel** / **Download CSV** di dalam modal (tanpa klik Preview), perilaku download langsung tetap bekerja identik seperti sebelumnya.

### 1.2. Kontrak Endpoint `GET /admin/classrooms/attendances/preview`

| Item | Spesifikasi |
| :--- | :--- |
| **Route** | `GET /admin/classrooms/attendances/preview` (`admin.classrooms.attendances.preview`) — *sudah ada di `routes/web.php`* |
| **Middleware** | `AdminMiddleware` + `SuperAdminMiddleware` (hanya `superadmin`) |
| **Query Parameters** | `format` (`xlsx` \| `csv`, opsional default `xlsx`), `start_date` (`YYYY-MM-DD`, wajib), `end_date` (`YYYY-MM-DD`, wajib, `>= start_date`, maks 366 hari), `return_page` (opsional, int > 0), `return_search` (opsional, string), `return_status` (opsional, `active`\|`inactive`) |
| **Response HTML (Browser)** | `200 OK` merender `resources/views/admin/classrooms/attendance_preview.blade.php` (atau redirect dengan session errors jika validasi gagal) |
| **Response JSON (`Accept: application/json`)** | `200 OK` JSON `successResponse($preview)` (atau `422` JSON `validationResponse` jika validasi gagal) |

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `app/Http/Controllers/Admin/ClassroomScheduleController.php` | **Edit** | Ubah `previewRecap()` agar merender view baru `admin.classrooms.attendance_preview` untuk request HTML (lengkap dengan `$backUrl` aman dari `return_page`/`return_search`/`return_status`), sambil tetap mendukung response JSON untuk request AJAX/JSON. |
| 2 | `resources/views/admin/classrooms/attendance_preview.blade.php` | **File Baru** | Halaman dedicated full-width untuk Preview Rekap Presensi (Excel & CSV), berisi bar navigasi & download cepat, form ubah filter tanggal/format, 4 kartu ringkasan, legenda warna, dan tabel matriks sticky scrollable. |
| 3 | `resources/views/admin/classrooms/index.blade.php` | **Edit** | Hapus seluruh elemen/CSS/JS preview di dalam modal `#exportAttendanceModal`, kembalikan modal ke ukuran ringkas `500px`, ubah tombol **Preview** agar redirect ke `admin.classrooms.attendances.preview` sambil membawa query halaman asal (`return_page`, `return_search`, `return_status`), dan tampilkan alert error validasi bila ada. |
| 4 | `tests/Feature/AdminClassroomRecapPreviewTest.php` | **Edit** | Perbarui test agar memverifikasi modal tidak lagi berisi tabel preview inline, verifikasi halaman HTML baru (`xlsx`, `csv`, validasi redirect, 0 mentor, dan `return_page=2`), serta tetap menguji backward-compatibility response JSON. |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

```text
[Task 1] Controller: app/Http/Controllers/Admin/ClassroomScheduleController.php (previewRecap -> HTML view + JSON)
    │
    ▼
[Task 2] View Baru: resources/views/admin/classrooms/attendance_preview.blade.php (Halaman Preview Full-Width)
    │
    ▼
[Task 3] View Modal: resources/views/admin/classrooms/index.blade.php (Redirect ke halaman baru & hapus preview inline modal)
    │
    ▼
[Checkpoint 1: php -l & php artisan view:cache]
    │
    ▼
[Task 4] Feature Test: tests/Feature/AdminClassroomRecapPreviewTest.php (Update & tambah test halaman HTML + return_page)
    │
    ▼
[Checkpoint 2 (Final): php artisan test & Verifikasi Manual di Browser]
```

---

## 4. Langkah Implementasi Detail

### Task 1: Perbarui `previewRecap()` pada `ClassroomScheduleController`
- **File:** `app/Http/Controllers/Admin/ClassroomScheduleController.php`
- **Catatan Import:** Tidak perlu menambah `use` statement baru.
- **Lokasi:** Method `previewRecap(Request $request, ClassroomAttendanceRecapExportService $exportService)` (sekitar baris 104–126).

**Kode Saat Ini (baris 104–126):**
```php
    /**
     * Mengembalikan data preview matriks rekap presensi (JSON) untuk ditampilkan di dalam modal sebelum download.
     */
    public function previewRecap(Request $request, ClassroomAttendanceRecapExportService $exportService)
    {
        $validator = $this->makeRecapValidator($request);

        if ($validator->fails()) {
            return $this->validationResponse(
                $validator->errors(),
                $validator->errors()->first() ?: 'Parameter preview tidak valid.'
            );
        }

        $validated = $validator->validated();
        $format = $validated['format'] ?? 'xlsx';
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];

        $payload = $exportService->buildPreviewPayload($startDate, $endDate, $format);

        return $this->successResponse($payload, 'Preview rekap presensi berhasil dimuat.');
    }
```

**Ubah Menjadi:**
```php
    /**
     * Menampilkan halaman dedicated Preview Rekap Presensi Classroom (HTML) atau payload JSON untuk request AJAX/JSON.
     */
    public function previewRecap(Request $request, ClassroomAttendanceRecapExportService $exportService)
    {
        $validator = $this->makeRecapValidator($request);

        if ($request->ajax() || $request->wantsJson()) {
            if ($validator->fails()) {
                return $this->validationResponse(
                    $validator->errors(),
                    $validator->errors()->first() ?: 'Parameter preview tidak valid.'
                );
            }

            $validated = $validator->validated();
            $format = $validated['format'] ?? 'xlsx';
            $payload = $exportService->buildPreviewPayload($validated['start_date'], $validated['end_date'], $format);

            return $this->successResponse($payload, 'Preview rekap presensi berhasil dimuat.');
        }

        $validated = $validator->validate();

        $format = $validated['format'] ?? 'xlsx';
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];

        $preview = $exportService->buildPreviewPayload($startDate, $endDate, $format);

        // Bangun URL kembali ke /admin/classrooms secara aman (whitelist query agar bebas open-redirect)
        $returnParams = [];
        $backQuery = [];

        $rawReturnPage = (string) $request->query('return_page', '');
        if ($rawReturnPage !== '' && ctype_digit($rawReturnPage) && (int) $rawReturnPage > 0) {
            $returnParams['return_page'] = (int) $rawReturnPage;
            $backQuery['page'] = (int) $rawReturnPage;
        }

        $rawReturnSearch = trim((string) $request->query('return_search', ''));
        if ($rawReturnSearch !== '') {
            $returnParams['return_search'] = $rawReturnSearch;
            $backQuery['search'] = $rawReturnSearch;
        }

        $rawReturnStatus = (string) $request->query('return_status', '');
        if (in_array($rawReturnStatus, ['active', 'inactive'], true)) {
            $returnParams['return_status'] = $rawReturnStatus;
            $backQuery['status'] = $rawReturnStatus;
        }

        $backUrl = route('admin.classrooms.index', $backQuery);

        return view('admin.classrooms.attendance_preview', compact('preview', 'backUrl', 'returnParams'));
    }
```

**Acceptance Criteria Task 1:**
- [ ] Request GET browser ke `GET /admin/classrooms/attendances/preview?format=xlsx&start_date=...&end_date=...` merender view `admin.classrooms.attendance_preview` dengan status `200`.
- [ ] Parameter `return_page=2`, `return_search=...`, `return_status=active|inactive` dipetakan aman ke `$backUrl = route('admin.classrooms.index', $backQuery)` tanpa menerima URL bebas.
- [ ] Request validasi invalid dari browser menghasilkan redirect + session errors (`$validator->validate()`).
- [ ] Request `getJson()` tetap mengembalikan JSON `200` (sukses) dan JSON `422` (validasi gagal).

---

### Task 2: Buat Halaman Baru `resources/views/admin/classrooms/attendance_preview.blade.php`
- **File Baru:** `resources/views/admin/classrooms/attendance_preview.blade.php`
- Buat file baru dengan isi lengkap di bawah ini:

```blade
@extends('layouts.admin')

@section('title', 'Preview Rekap Presensi Classroom')
@section('header_title', 'Preview Rekap Presensi Classroom')

@section('content')
@php
    $isCsv = ($preview['format'] ?? 'xlsx') === 'csv';
    $mentors = $preview['mentors'] ?? [];
    $rows = $preview['rows'] ?? [];
    $summary = $preview['summary'] ?? [];
    $exportParamsBase = [
        'start_date' => $preview['start_date'],
        'end_date' => $preview['end_date'],
    ];
@endphp

<!-- Bar Navigasi Atas & Tombol Download Cepat -->
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ $backUrl }}"
       id="backToClassroomsBtn"
       class="btn-primary"
       style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>

    <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
        <a href="{{ route('admin.classrooms.attendances.export', array_merge($exportParamsBase, ['format' => 'xlsx'])) }}"
           id="previewDownloadXlsxBtn"
           class="btn-primary"
           style="background: #059669; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-file-excel"></i> Download Excel
        </a>
        <a href="{{ route('admin.classrooms.attendances.export', array_merge($exportParamsBase, ['format' => 'csv'])) }}"
           id="previewDownloadCsvBtn"
           class="btn-primary"
           style="background: #ffffff; color: #0f766e; border: 1px solid #0f766e; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-file-csv"></i> Download CSV
        </a>
    </div>
</div>

@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <strong style="display: block; margin-bottom: 6px;">Parameter filter preview tidak valid:</strong>
        <ul style="margin: 0; padding-left: 18px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<!-- Filter Rentang Tanggal & Format Preview -->
<div class="glass animate-fade-in" style="padding: 24px; margin-bottom: 24px;">
    <form method="GET" action="{{ route('admin.classrooms.attendances.preview') }}" style="margin: 0;">
        @foreach($returnParams as $paramKey => $paramValue)
            <input type="hidden" name="{{ $paramKey }}" value="{{ $paramValue }}">
        @endforeach

        <div class="preview-filter-grid">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="previewStartDate">Tanggal Mulai <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="previewStartDate"
                       name="start_date"
                       class="form-input"
                       value="{{ old('start_date', $preview['start_date']) }}"
                       required>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="previewEndDate">Tanggal Akhir <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="previewEndDate"
                       name="end_date"
                       class="form-input"
                       value="{{ old('end_date', $preview['end_date']) }}"
                       required>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="previewFormat">Mode Tampilan Preview</label>
                <select id="previewFormat" name="format" class="form-input" style="margin-bottom: 0;">
                    <option value="xlsx" {{ ! $isCsv ? 'selected' : '' }}>Excel (.xlsx — Berwarna)</option>
                    <option value="csv" {{ $isCsv ? 'selected' : '' }}>CSV (.csv — Teks Polos)</option>
                </select>
            </div>

            <div style="display: flex; align-items: flex-end;">
                <button type="submit" class="btn-primary" style="width: 100%; height: 45px;">
                    <i class="fas fa-sync-alt"></i> Tampilkan Preview
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Kartu Ringkasan -->
<div class="glass animate-fade-in" style="padding: 24px; margin-bottom: 24px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px;">
        <div style="padding: 16px 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
            <div style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 4px;">Periode Rekap</div>
            <div style="font-size: 1.05rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: var(--text-primary);">
                {{ $preview['start_date'] }} s/d {{ $preview['end_date'] }}
            </div>
            <div style="font-size: 0.78rem; color: var(--text-secondary); margin-top: 2px;">
                {{ number_format($summary['total_days'] ?? count($rows)) }} Hari
            </div>
        </div>

        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(59, 130, 246, 0.06); border: 1px solid rgba(59, 130, 246, 0.22);">
            <div style="font-size: 0.8rem; color: #1d4ed8; margin-bottom: 4px;">Jumlah Mentor</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #2563eb;">
                {{ number_format($summary['total_mentors'] ?? count($mentors)) }}
            </div>
        </div>

        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.25);">
            <div style="font-size: 0.8rem; color: #047857; margin-bottom: 4px;">Total Pertemuan Presensi</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #059669;">
                {{ number_format($summary['total_submitted_meetings'] ?? 0) }}
            </div>
        </div>

        <div style="padding: 16px 20px; border-radius: 12px; background: {{ $isCsv ? 'rgba(15, 118, 110, 0.06)' : 'rgba(5, 150, 105, 0.06)' }}; border: 1px solid {{ $isCsv ? 'rgba(15, 118, 110, 0.25)' : 'rgba(5, 150, 105, 0.25)' }};">
            <div style="font-size: 0.8rem; color: {{ $isCsv ? '#0f766e' : '#047857' }}; margin-bottom: 6px;">Format Preview</div>
            <span class="badge" style="background: {{ $isCsv ? 'rgba(15, 118, 110, 0.14)' : 'rgba(5, 150, 105, 0.14)' }}; color: {{ $isCsv ? '#0f766e' : '#047857' }}; font-size: 0.85rem; padding: 6px 12px; font-weight: 600;">
                <i class="fas {{ $isCsv ? 'fa-file-csv' : 'fa-file-excel' }}" style="margin-right: 5px;"></i>
                {{ $isCsv ? 'CSV (.csv — Teks Polos)' : 'Excel (.xlsx)' }}
            </span>
        </div>
    </div>
</div>

<!-- Tabel Matriks Preview Full-Width -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Matriks Rekap Presensi Mentor</h3>
            <p style="color: var(--text-secondary); font-size: 0.86rem; margin: 0;">
                Baris = tanggal pertemuan (ascending), Kolom = mentor (Admin Sesi), baris paling bawah = <strong>TOTAL PERTEMUAN</strong> sudah presensi.
            </p>
        </div>

        @if(! $isCsv)
            <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: center; padding: 8px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); font-size: 0.82rem; color: var(--text-secondary);">
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 14px; height: 14px; border-radius: 4px; background: #bbf7d0; border: 1px solid #86efac; display: inline-block;"></span>
                    Sudah Presensi
                </span>
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 14px; height: 14px; border-radius: 4px; background: #fef08a; border: 1px solid #fde047; display: inline-block;"></span>
                    Ada Jadwal (Belum Presensi)
                </span>
            </div>
        @else
            <div style="padding: 8px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); font-size: 0.82rem; color: var(--text-secondary);">
                <i class="fas fa-info-circle" style="margin-right: 5px; color: #0f766e;"></i>
                Mode CSV menampilkan data teks polos tanpa pewarnaan sel sesuai file <code>.csv</code>.
            </div>
        @endif
    </div>

    <div class="preview-matrix-wrapper">
        <table id="recapPreviewTable" class="preview-matrix-table {{ $isCsv ? 'mode-csv' : 'mode-xlsx' }}">
            @if(count($mentors) === 0)
                <thead>
                    <tr>
                        <th class="col-day sticky-col-day">Hari</th>
                        <th class="col-date sticky-col-date">Tanggal</th>
                        <th>Informasi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                            Belum ada mentor (Admin Sesi) yang terdaftar.
                        </td>
                    </tr>
                </tbody>
            @else
                <thead>
                    @if($isCsv)
                        <tr>
                            <th class="col-day sticky-col-day">Hari</th>
                            <th class="col-date sticky-col-date">Tanggal</th>
                            @foreach($mentors as $mentor)
                                <th class="col-mentor">{{ $mentor['name'] }}</th>
                            @endforeach
                        </tr>
                    @else
                        <tr>
                            <th rowspan="2" class="col-day sticky-col-day">Hari</th>
                            <th rowspan="2" class="col-date sticky-col-date">Tanggal</th>
                            <th colspan="{{ count($mentors) }}">Nama Mentor</th>
                        </tr>
                        <tr>
                            @foreach($mentors as $mentor)
                                <th class="col-mentor">{{ $mentor['name'] }}</th>
                            @endforeach
                        </tr>
                    @endif
                </thead>

                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td class="col-day sticky-col-day">{{ $row['day_name'] }}</td>
                            <td class="col-date sticky-col-date">{{ $row['date'] }}</td>
                            @foreach($row['cells'] as $cell)
                                @php
                                    $statusClass = match ($cell['status']) {
                                        'submitted' => 'cell-submitted',
                                        'pending' => 'cell-pending',
                                        default => 'cell-empty',
                                    };
                                @endphp
                                <td class="col-mentor cell-mentor {{ $statusClass }}">{{ $cell['text'] }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>

                <tfoot>
                    <tr>
                        @if($isCsv)
                            <td class="col-day sticky-col-day">TOTAL PERTEMUAN</td>
                            <td class="col-date sticky-col-date"></td>
                        @else
                            <td colspan="2" class="sticky-col-day">TOTAL PERTEMUAN</td>
                        @endif
                        @foreach($mentors as $mentor)
                            <td class="col-mentor">{{ (int) ($mentor['total_meetings'] ?? 0) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<style>
    .preview-filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }
    @media (max-width: 900px) {
        .preview-filter-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 560px) {
        .preview-filter-grid {
            grid-template-columns: 1fr;
        }
    }
    .preview-matrix-wrapper {
        max-height: 68vh;
        overflow: auto;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        background: #ffffff;
    }
    .preview-matrix-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.84rem;
        color: #0f172a;
    }
    .preview-matrix-table thead {
        position: sticky;
        top: 0;
        z-index: 4;
    }
    .preview-matrix-table tfoot {
        position: sticky;
        bottom: 0;
        z-index: 4;
    }
    .preview-matrix-table th,
    .preview-matrix-table td {
        padding: 9px 12px;
        border-right: 1px solid #cbd5e1;
        border-bottom: 1px solid #cbd5e1;
        vertical-align: middle;
    }
    .preview-matrix-table thead th {
        background: #e2e8f0;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        white-space: nowrap;
    }
    .preview-matrix-table .col-day {
        min-width: 94px;
        width: 94px;
        text-align: center;
        white-space: nowrap;
    }
    .preview-matrix-table .col-date {
        min-width: 114px;
        width: 114px;
        text-align: center;
        white-space: nowrap;
    }
    .preview-matrix-table .col-mentor {
        min-width: 170px;
    }
    .preview-matrix-table .sticky-col-day {
        position: sticky;
        left: 0;
        z-index: 2;
        background: #ffffff;
    }
    .preview-matrix-table .sticky-col-date {
        position: sticky;
        left: 94px;
        z-index: 2;
        background: #ffffff;
    }
    .preview-matrix-table thead .sticky-col-day,
    .preview-matrix-table thead .sticky-col-date {
        z-index: 6;
        background: #e2e8f0;
    }
    .preview-matrix-table tfoot td {
        background: #f1f5f9;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        border-top: 2px solid #94a3b8;
    }
    .preview-matrix-table tfoot .sticky-col-day,
    .preview-matrix-table tfoot .sticky-col-date {
        z-index: 5;
        background: #f1f5f9;
    }
    /* Mode Excel: Pewarnaan sel hijau & kuning sesuai SimpleXlsxBuilder */
    .preview-matrix-table.mode-xlsx td.cell-submitted {
        background: #bbf7d0;
        color: #166534;
        font-weight: 500;
    }
    .preview-matrix-table.mode-xlsx td.cell-pending {
        background: #fef08a;
        color: #854d0e;
        font-weight: 500;
    }
    .preview-matrix-table.mode-xlsx td.cell-empty {
        background: #ffffff;
    }
    /* Mode CSV: Teks polos tanpa warna sel */
    .preview-matrix-table.mode-csv td.cell-mentor {
        background: #ffffff;
        color: #0f172a;
    }
</style>
@endsection
```

**Acceptance Criteria Task 2:**
- [ ] Halaman `attendance_preview.blade.php` menampilkan tombol **Kembali ke Daftar Classroom** (`$backUrl`), **Download Excel**, dan **Download CSV**.
- [ ] Form filter di halaman preview dapat mengganti rentang tanggal & mode (`xlsx`/`csv`) sambil mempertahankan `$returnParams`.
- [ ] Tabel matriks menampilkan header 2 baris + warna hijau/kuning untuk Excel, header 1 baris + teks polos untuk CSV, sticky header/footer/kolom kiri, serta empty state saat 0 mentor.

---

### Task 3: Sederhanakan Modal Export di `resources/views/admin/classrooms/index.blade.php` (Redirect ke Halaman Preview)
- **File:** `resources/views/admin/classrooms/index.blade.php`
- Terdapat **4 sub-edit** yang terpisah jelas di file ini. Kerjakan berurutan dari 3.1 sampai 3.4.

#### Sub-Edit 3.1: Tambahkan Alert Error Validasi di Bagian Atas `@section('content')`
- **Lokasi:** Tepat di bawah `@section('content')` (baris 6–8).
- **Tujuan:** Jika validasi parameter gagal saat redirect kembali ke `/admin/classrooms`, pengguna langsung melihat pesan error yang jelas.

**Kode Saat Ini (baris 6–8):**
```blade
@section('content')
<div class="glass animate-fade-in" style="padding: 32px; margin-bottom: 24px;">
```

**Ubah Menjadi:**
```blade
@section('content')
@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i>
        {{ $errors->first() }}
    </div>
@endif

<div class="glass animate-fade-in" style="padding: 32px; margin-bottom: 24px;">
```

#### Sub-Edit 3.2: Kembalikan Modal `#exportAttendanceModal` ke Ukuran Ringkas & Hapus `#exportPreviewSection`
- **Lokasi:** Baris 177–300 di `resources/views/admin/classrooms/index.blade.php`.
- **Perubahan:** Hapus `#exportPreviewSection` (loading, error, stale notice, tabel preview) dari dalam modal, kembalikan `max-width: 500px; width: 92%;`, dan ubah `onclick` tombol `#previewExportBtn` menjadi `openExportAttendancePreview()`.

**Kode Saat Ini (baris 177–300):**
```html
<!-- Modal Filter Export Rekap Presensi (Excel / CSV) + Preview -->
<div class="modal-overlay" id="exportAttendanceModal">
    <div class="modal-content glass animate-fade-in export-modal-content" id="exportAttendanceModalContent" style="text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 18px;">
            <div>
                <h3 id="exportModalTitle" style="font-family: 'Outfit', sans-serif; margin: 0;">Export Rekap Presensi</h3>
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin: 4px 0 0 0;">
                    Pilih rentang tanggal pertemuan untuk melihat pratinjau atau mengekspor data (baris = tanggal, kolom = mentor).
                </p>
            </div>
            <button type="button" class="btn-icon" onclick="closeExportAttendanceModal()" title="Tutup" style="flex-shrink: 0;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="exportAttendanceForm" onsubmit="submitExportAttendance(event)">
            <input type="hidden" id="exportFormatInput" name="format" value="xlsx">

            <div class="export-date-grid">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="exportStartDate">Tanggal Mulai <span style="color: #ef4444;">*</span></label>
                    <input type="date"
                           id="exportStartDate"
                           name="start_date"
                           class="form-input"
                           value="{{ $defaultExportStartDate }}"
                           required>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="exportEndDate">Tanggal Akhir <span style="color: #ef4444;">*</span></label>
                    <input type="date"
                           id="exportEndDate"
                           name="end_date"
                           class="form-input"
                           value="{{ $defaultExportEndDate }}"
                           required>
                </div>
            </div>

            <small style="color: var(--text-secondary); display: block; margin: 8px 0 14px 0;">
                Rentang maksimal 366 hari. Baris paling bawah berisi <strong>TOTAL PERTEMUAN</strong> per mentor.
            </small>

            <div id="exportColorLegend" style="padding: 12px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 16px; font-size: 0.82rem; color: var(--text-secondary);">
                <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 6px;">Keterangan Warna Excel:</div>
                <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: center;">
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 14px; height: 14px; border-radius: 4px; background: #bbf7d0; border: 1px solid #86efac; display: inline-block;"></span>
                        Sudah Presensi
                    </span>
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 14px; height: 14px; border-radius: 4px; background: #fef08a; border: 1px solid #fde047; display: inline-block;"></span>
                        Ada Jadwal (Belum Presensi)
                    </span>
                </div>
            </div>

            <!-- Area Preview Matriks Rekap Presensi -->
            <div id="exportPreviewSection" style="display: none; margin-bottom: 18px;">
                <div class="export-preview-header">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <span id="exportPreviewModeBadge" class="badge" style="background: rgba(5, 150, 105, 0.12); color: #047857; font-weight: 600;">
                            Preview Excel (.xlsx)
                        </span>
                        <div id="exportPreviewSummary" class="export-preview-summary"></div>
                    </div>
                    <button type="button"
                            onclick="resetExportPreview()"
                            style="background: none; border: none; color: var(--text-secondary); font-size: 0.82rem; cursor: pointer; text-decoration: underline; padding: 2px 4px;">
                        Tutup Preview
                    </button>
                </div>

                <!-- Peringatan jika tanggal diubah setelah preview dimuat -->
                <div id="exportPreviewStaleNotice" class="export-preview-stale" style="display: none;">
                    <span>
                        <i class="fas fa-info-circle" style="margin-right: 6px;"></i>
                        Rentang tanggal berubah. Klik <strong>Preview</strong> untuk memperbarui data pratinjau.
                    </span>
                    <button type="button"
                            onclick="loadExportAttendancePreview()"
                            class="export-preview-refresh-btn">
                        <i class="fas fa-sync-alt"></i> Perbarui Preview
                    </button>
                </div>

                <!-- State Loading -->
                <div id="exportPreviewLoading" class="export-preview-state" style="display: none;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 1.2rem; color: var(--accent); margin-right: 8px;"></i>
                    <span>Memuat preview rekap presensi...</span>
                </div>

                <!-- State Error -->
                <div id="exportPreviewError" class="export-preview-state is-error" style="display: none;"></div>

                <!-- Tabel Matriks Preview -->
                <div id="exportPreviewTableWrapper" class="export-preview-table-wrapper" style="display: none;">
                    <table id="exportPreviewTable" class="export-preview-table"></table>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                <button type="button"
                        class="btn-primary"
                        style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border);"
                        onclick="closeExportAttendanceModal()">
                    Batal
                </button>
                <button type="button"
                        id="previewExportBtn"
                        class="btn-primary"
                        style="background: #eff6ff; color: #1d4ed8; border: 1px solid #93c5fd;"
                        onclick="loadExportAttendancePreview()">
                    <i class="fas fa-eye"></i> Preview
                </button>
                <button type="submit" id="confirmExportBtn" class="btn-primary" style="background: #059669;">
                    <i class="fas fa-download"></i> Download Excel
                </button>
            </div>
        </form>
    </div>
</div>
```

**Ubah Menjadi:**
```html
<!-- Modal Filter Export Rekap Presensi (Excel / CSV) -->
<div class="modal-overlay" id="exportAttendanceModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 500px; width: 92%; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 18px;">
            <div>
                <h3 id="exportModalTitle" style="font-family: 'Outfit', sans-serif; margin: 0;">Export Rekap Presensi</h3>
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin: 4px 0 0 0;">
                    Pilih rentang tanggal pertemuan untuk melihat pratinjau di halaman baru atau langsung download (baris = tanggal, kolom = mentor).
                </p>
            </div>
            <button type="button" class="btn-icon" onclick="closeExportAttendanceModal()" title="Tutup" style="flex-shrink: 0;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="exportAttendanceForm" onsubmit="submitExportAttendance(event)">
            <input type="hidden" id="exportFormatInput" name="format" value="xlsx">

            <div class="form-group">
                <label for="exportStartDate">Tanggal Mulai <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="exportStartDate"
                       name="start_date"
                       class="form-input"
                       value="{{ $defaultExportStartDate }}"
                       required>
            </div>

            <div class="form-group">
                <label for="exportEndDate">Tanggal Akhir <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="exportEndDate"
                       name="end_date"
                       class="form-input"
                       value="{{ $defaultExportEndDate }}"
                       required>
                <small style="color: var(--text-secondary); display: block; margin-top: 4px;">
                    Rentang maksimal 366 hari. Baris paling bawah berisi <strong>TOTAL PERTEMUAN</strong> per mentor.
                </small>
            </div>

            <div id="exportColorLegend" style="padding: 12px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 18px; font-size: 0.82rem; color: var(--text-secondary);">
                <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 6px;">Keterangan Warna Excel:</div>
                <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: center;">
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 14px; height: 14px; border-radius: 4px; background: #bbf7d0; border: 1px solid #86efac; display: inline-block;"></span>
                        Sudah Presensi
                    </span>
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 14px; height: 14px; border-radius: 4px; background: #fef08a; border: 1px solid #fde047; display: inline-block;"></span>
                        Ada Jadwal (Belum Presensi)
                    </span>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                <button type="button"
                        class="btn-primary"
                        style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border);"
                        onclick="closeExportAttendanceModal()">
                    Batal
                </button>
                <button type="button"
                        id="previewExportBtn"
                        class="btn-primary"
                        style="background: #eff6ff; color: #1d4ed8; border: 1px solid #93c5fd;"
                        onclick="openExportAttendancePreview()">
                    <i class="fas fa-eye"></i> Preview
                </button>
                <button type="submit" id="confirmExportBtn" class="btn-primary" style="background: #059669;">
                    <i class="fas fa-download"></i> Download Excel
                </button>
            </div>
        </form>
    </div>
</div>
```

#### Sub-Edit 3.3: Hapus CSS Preview Modal Lama dari `<style>` di `index.blade.php`
- **Lokasi:** Baris 356–542 di `resources/views/admin/classrooms/index.blade.php` (dari komentar `/* Export Modal & Preview Matrix Styles */` sampai tepat sebelum `</style>`).
- **Perubahan:** Hapus seluruh blok `/* Export Modal & Preview Matrix Styles */ ...` karena seluruh gaya tabel preview kini berada di `attendance_preview.blade.php`. Pertahankan CSS `.classroom-pagination` di atasnya.

#### Sub-Edit 3.4: Sederhanakan JavaScript Export & Ubah Preview Menjadi Redirect Halaman Baru
- **Lokasi:** Baris 591–964 di `resources/views/admin/classrooms/index.blade.php` (dari `const exportRecapBaseUrl = ...` sampai tepat sebelum `</script>`).

**Ganti Seluruh Blok Export/Preview JS Menjadi:**
```javascript
    const exportRecapBaseUrl = "{{ route('admin.classrooms.attendances.export') }}";
    const exportPreviewBaseUrl = "{{ route('admin.classrooms.attendances.preview') }}";

    function validateExportDateRange() {
        const format = document.getElementById('exportFormatInput').value === 'csv' ? 'csv' : 'xlsx';
        const startDate = document.getElementById('exportStartDate').value;
        const endDate = document.getElementById('exportEndDate').value;

        if (!startDate || !endDate) {
            showToast('Tanggal mulai dan tanggal akhir wajib diisi.', 'error');
            return null;
        }

        if (endDate < startDate) {
            showToast('Tanggal akhir harus sama atau setelah tanggal mulai.', 'error');
            return null;
        }

        const startMs = new Date(`${startDate}T00:00:00`).getTime();
        const endMs = new Date(`${endDate}T00:00:00`).getTime();
        const diffDays = Math.round((endMs - startMs) / (1000 * 60 * 60 * 24));
        if (diffDays > 366) {
            showToast('Rentang tanggal export maksimal 366 hari.', 'error');
            return null;
        }

        return { format, startDate, endDate };
    }

    function openExportAttendanceModal(format) {
        const safeFormat = format === 'csv' ? 'csv' : 'xlsx';
        const isExcel = safeFormat === 'xlsx';

        document.getElementById('exportFormatInput').value = safeFormat;
        document.getElementById('exportModalTitle').innerText = isExcel
            ? 'Export Rekap Presensi (Excel)'
            : 'Export Rekap Presensi (CSV)';

        const legendEl = document.getElementById('exportColorLegend');
        if (legendEl) {
            legendEl.style.display = isExcel ? 'block' : 'none';
        }

        const confirmBtn = document.getElementById('confirmExportBtn');
        if (confirmBtn) {
            confirmBtn.style.background = isExcel ? '#059669' : '#0f766e';
            confirmBtn.innerHTML = isExcel
                ? '<i class="fas fa-file-excel"></i> Download Excel'
                : '<i class="fas fa-file-csv"></i> Download CSV';
        }

        document.getElementById('exportAttendanceModal').classList.add('active');
    }

    function closeExportAttendanceModal() {
        document.getElementById('exportAttendanceModal').classList.remove('active');
    }

    function openExportAttendancePreview() {
        const range = validateExportDateRange();
        if (!range) return;

        const params = new URLSearchParams({
            format: range.format,
            start_date: range.startDate,
            end_date: range.endDate
        });

        // Simpan query halaman asal (mis. ?page=2) agar tombol Kembali bisa kembali ke posisi semula
        const currentParams = new URLSearchParams(window.location.search);
        if (currentParams.get('page')) {
            params.set('return_page', currentParams.get('page'));
        }
        if (currentParams.get('search')) {
            params.set('return_search', currentParams.get('search'));
        }
        if (currentParams.get('status')) {
            params.set('return_status', currentParams.get('status'));
        }

        closeExportAttendanceModal();
        window.location.href = `${exportPreviewBaseUrl}?${params.toString()}`;
    }

    function submitExportAttendance(event) {
        event.preventDefault();

        const range = validateExportDateRange();
        if (!range) return;

        const params = new URLSearchParams({
            format: range.format,
            start_date: range.startDate,
            end_date: range.endDate
        });

        closeExportAttendanceModal();
        window.location.href = `${exportRecapBaseUrl}?${params.toString()}`;
    }

    // Tutup modal jika klik area overlay di luar kotak modal
    document.getElementById('exportAttendanceModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeExportAttendanceModal();
        }
    });
```

**Acceptance Criteria Task 3:**
- [ ] Modal `#exportAttendanceModal` tidak lagi mengandung `#exportPreviewSection` maupun `#exportPreviewTable`.
- [ ] Klik tombol **Preview** (`#previewExportBtn`) melakukan validasi tanggal lalu mengarahkan (`window.location.href`) ke `GET /admin/classrooms/attendances/preview` dengan membawa `format`, `start_date`, `end_date`, serta `return_page` / `return_search` / `return_status` jika ada.
- [ ] Klik **Download Excel / Download CSV** tetap langsung mengunduh file seperti sebelumnya.

#### Checkpoint 1 (Verifikasi Syntax PHP & Compile Blade)
Jalankan perintah berikut (atau melalui container Docker `irt_quiz_app_dev`):
```bash
php -l app/Http/Controllers/Admin/ClassroomScheduleController.php
php artisan view:clear
php artisan view:cache
php artisan view:clear
```
**Kriteria Lulus:**
- Tidak ada syntax error PHP maupun error kompilasi Blade pada kedua view (`index.blade.php` & `attendance_preview.blade.php`).

---

### Task 4: Perbarui Automated Feature Test pada `AdminClassroomRecapPreviewTest`
- **File:** `tests/Feature/AdminClassroomRecapPreviewTest.php`
- Ganti isi file dengan skenario lengkap berikut (menguji halaman HTML baru, `return_page=2`, mode `xlsx` & `csv`, validasi HTML & JSON, 0 mentor, serta memastikan modal di `index.blade.php` tidak lagi merender tabel preview inline):

```php
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminClassroomRecapPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentorAndi;
    protected User $mentorBudi;
    protected User $regularAdmin;
    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentorAndi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Andi Mentor']);
        $this->mentorBudi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Budi Mentor']);
        $this->regularAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Biasa']);
        $this->student = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
    }

    public function test_classrooms_index_displays_preview_redirect_button_and_no_inline_modal_preview(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('id="previewExportBtn"', false)
            ->assertSee('openExportAttendancePreview()', false)
            ->assertSee(route('admin.classrooms.attendances.preview'), false)
            ->assertDontSee('id="exportPreviewSection"', false)
            ->assertDontSee('id="exportPreviewTable"', false);
    }

    public function test_only_superadmin_can_access_classroom_recap_preview(): void
    {
        $params = [
            'format' => 'xlsx',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-03',
        ];

        // Guest -> redirect ke halaman login
        $this->get(route('admin.classrooms.attendances.preview', $params))
            ->assertRedirect(route('login'));

        // Role selain superadmin -> 403 Forbidden (baik HTML maupun JSON)
        foreach ([$this->student, $this->mentorAndi, $this->regularAdmin] as $user) {
            $this->actingAs($user)
                ->get(route('admin.classrooms.attendances.preview', $params))
                ->assertForbidden();

            $this->actingAs($user)
                ->getJson(route('admin.classrooms.attendances.preview', $params))
                ->assertForbidden();
        }
    }

    public function test_preview_validates_invalid_parameters_for_both_html_and_json(): void
    {
        // 1. HTML request -> session validation errors
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', ['format' => 'xlsx']))
            ->assertSessionHasErrors(['start_date', 'end_date']);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('end_date');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'pdf',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('format');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2025-01-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertSessionHasErrors('end_date');

        // 2. JSON request -> 422 JSON response
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['end_date']]);
    }

    public function test_preview_renders_dedicated_html_page_for_xlsx_and_csv_and_preserves_return_page(): void
    {
        $classMath = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
        $classPhysics = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);
        $classChem = Classroom::create(['name' => 'Kelas Kimia', 'is_active' => true]);

        $schedMath = ClassroomSchedule::create(['classroom_id' => $classMath->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedPhysics = ClassroomSchedule::create(['classroom_id' => $classPhysics->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedChem = ClassroomSchedule::create(['classroom_id' => $classChem->id, 'mentor_id' => $this->mentorBudi->id]);

        // 2026-12-01 (Selasa): Andi 2 kelas submitted, Budi 1 kelas pending
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 19:30:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 20:45:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedChem->id,
            'classroom_id' => $classChem->id,
            'mentor_id' => $this->mentorBudi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => null,
        ]);

        // 1. Halaman HTML Mode Excel (xlsx) dengan return_page=2
        $expectedBackUrl = route('admin.classrooms.index', ['page' => 2]);
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
                'return_page' => 2,
            ]))
            ->assertOk()
            ->assertSee('Preview Rekap Presensi Classroom')
            ->assertSee('Kembali ke Daftar Classroom')
            ->assertSee('href="'.$expectedBackUrl.'"', false)
            ->assertSee('class="preview-matrix-table mode-xlsx"', false)
            ->assertSee('Nama Mentor')
            ->assertSee('Andi Mentor')
            ->assertSee('Budi Mentor')
            ->assertSee('Kelas Matematika, Kelas Fisika')
            ->assertSee('Kelas Kimia')
            ->assertSee('cell-submitted', false)
            ->assertSee('cell-pending', false)
            ->assertSee('TOTAL PERTEMUAN')
            ->assertSee('id="previewDownloadXlsxBtn"', false)
            ->assertSee('id="previewDownloadCsvBtn"', false);

        // 2. Halaman HTML Mode CSV (csv)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertSee('class="preview-matrix-table mode-csv"', false)
            ->assertSee('CSV (.csv — Teks Polos)')
            ->assertSee('Kelas Matematika, Kelas Fisika')
            ->assertSee('TOTAL PERTEMUAN');

        // 3. Backward-compatibility response JSON
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.format', 'xlsx')
            ->assertJsonPath('data.summary.total_days', 2)
            ->assertJsonPath('data.summary.total_mentors', 2)
            ->assertJsonPath('data.summary.total_submitted_meetings', 2)
            ->assertJsonPath('data.rows.0.cells.0.text', 'Kelas Matematika, Kelas Fisika')
            ->assertJsonPath('data.rows.0.cells.0.status', 'submitted')
            ->assertJsonPath('data.rows.0.cells.1.text', 'Kelas Kimia')
            ->assertJsonPath('data.rows.0.cells.1.status', 'pending');
    }

    public function test_preview_handles_zero_mentors_gracefully_for_html_and_json(): void
    {
        User::where('role', 'admin_sesi')->delete();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertSee('Belum ada mentor (Admin Sesi) yang terdaftar.');

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.summary.total_mentors', 0)
            ->assertJsonCount(0, 'data.mentors');
    }
}
```

**Acceptance Criteria Task 4:**
- [ ] Seluruh 5 test pada `AdminClassroomRecapPreviewTest` berjalan dan lulus tanpa error.

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan test baru bersama test export & classroom eksisting:

**Jika menjalankan langsung di PHP >= 8.4 lokal:**
```bash
php artisan test tests/Feature/AdminClassroomRecapPreviewTest.php tests/Feature/AdminClassroomRecapExportTest.php tests/Feature/ClassroomModuleTest.php
```

**Jika menjalankan melalui container Docker dev (`irt_quiz_app_dev`):**
```bash
docker exec -e APP_ENV=testing -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync irt_quiz_app_dev php artisan test tests/Feature/AdminClassroomRecapPreviewTest.php tests/Feature/AdminClassroomRecapExportTest.php tests/Feature/ClassroomModuleTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser
Login sebagai **Superadmin**, buka `http://localhost:8000/admin/classrooms?page=2`, lalu uji checklist berikut:

- [ ] **Redirect dari Modal ke Halaman Preview Baru:**
  1. Klik **Export Excel** → modal terbuka ringkas (`500px`), tidak ada area tabel preview di dalam modal.
  2. Pilih rentang tanggal lalu klik **Preview** → browser berpindah ke halaman baru `/admin/classrooms/attendances/preview?format=xlsx&start_date=...&end_date=...&return_page=2`.
  3. Pastikan tabel matriks tampil lega (*full-width*) dengan header 2 baris (**Nama Mentor** ter-merge), warna hijau/kuning sesuai status presensi, dan baris **TOTAL PERTEMUAN** di bawah.
- [ ] **Tombol Kembali Mempertahankan Halaman Asal (`?page=2`):**
  1. Klik tombol **Kembali ke Daftar Classroom** di kiri atas halaman preview → browser kembali ke `/admin/classrooms?page=2`.
- [ ] **Ganti Filter & Mode CSV Langsung di Halaman Preview:**
  1. Ubah dropdown **Mode Tampilan Preview** menjadi **CSV (.csv — Teks Polos)** atau ubah rentang tanggal lalu klik **Tampilkan Preview** → halaman memuat ulang dengan header 1 baris dan teks polos tanpa warna sel.
  2. Klik **Download Excel** atau **Download CSV** di kanan atas halaman preview → file langsung terunduh sesuai rentang tanggal yang ditampilkan.
- [ ] **Download Langsung dari Modal:**
  1. Kembali ke `/admin/classrooms?page=2`, buka modal **Export Excel** / **Export CSV**, lalu klik langsung **Download Excel** / **Download CSV** tanpa preview → file tetap terunduh normal.

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Celah Open-Redirect dari Parameter `return_url`:**
   - *Jebakan:* Mengirim `return_url=https://evil.com` dan langsung memasukkannya ke `href="{{ request('return_url') }}"`.
   - *Solusi:* Hanya terima `return_page`, `return_search`, dan `return_status` yang tervalidasi, lalu selalu bangun URL lewat `route('admin.classrooms.index', $backQuery)`.
2. **Menyisakan Dead Code Preview Modal di `index.blade.php`:**
   - *Jebakan:* Hanya mengganti `onclick` tombol Preview menjadi redirect, tetapi membiarkan `#exportPreviewSection`, ratusan baris CSS `.export-preview-*`, dan fungsi JS `loadExportAttendancePreview()` tertinggal di `index.blade.php`.
   - *Solusi:* Terapkan Sub-Edit 3.2, 3.3, dan 3.4 secara penuh agar `index.blade.php` kembali bersih dan ringan.
3. **Parameter `return_page` Hilang Saat Mengubah Filter di Halaman Preview:**
   - *Jebakan:* Setelah user mengubah tanggal/format di form filter halaman preview, `return_page=2` ikut hilang sehingga tombol Kembali selalu mengarah ke halaman 1.
   - *Solusi:* Pertahankan hidden input `@foreach($returnParams as $paramKey => $paramValue)` di dalam form filter `attendance_preview.blade.php`.
4. **Mengubah Perilaku `AdminClassroomRecapExportTest`:**
   - *Jebakan:* Menghapus `id="exportAttendanceModal"`, `id="exportStartDate"`, atau `id="exportEndDate"` dari `index.blade.php`.
   - *Solusi:* Pertahankan seluruh ID elemen dan tombol export eksisting sebagaimana tercantum di Sub-Edit 3.2.
