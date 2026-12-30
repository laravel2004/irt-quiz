# Rencana Implementasi: Fitur Preview Rekap Presensi (Excel & CSV) di Modal Export Halaman `/admin/classrooms`

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan fitur **Preview** pada modal **Export Rekap Presensi (Excel & CSV)** di halaman Manajemen Classroom (`GET /admin/classrooms`).

Saat ini, di halaman `/admin/classrooms` sudah terdapat tombol **Export Excel** dan **Export CSV** yang membuka modal **`#exportAttendanceModal`** berisi filter tanggal (`start_date` s/d `end_date`) dan tombol **Download Excel / Download CSV**. Dengan fitur ini, pengguna (`superadmin`) dapat menekan tombol **Preview** di dalam modal tersebut untuk melihat pratinjau tabel matriks rekap presensi (termasuk ringkasan jumlah hari, jumlah mentor, total pertemuan, pewarnaan sel untuk mode Excel, dan baris **TOTAL PERTEMUAN**) terlebih dahulu sebelum men-download file.

---

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru & tidak perlu install package baru.**
>    - Semua data presensi sudah tersimpan di `classroom_attendances`, `classrooms`, dan `users`.
>    - Logika matriks rekap presensi sudah ada di `App\Services\ClassroomAttendanceRecapExportService::buildMatrixData()`.
> 2. **Single Source of Truth — JANGAN Duplikasi Query Matriks di Controller atau Blade:**
>    - Endpoint preview **WAJIB** menggunakan `ClassroomAttendanceRecapExportService::buildMatrixData()` (melalui method helper baru `buildPreviewPayload()`) agar isi preview **100% identik** dengan file `.xlsx` maupun `.csv` yang di-download.
> 3. **Aturan Hak Akses & Urutan Route (KRITIS):**
>    - Route `GET /admin/classrooms/attendances/preview` **WAJIB** didaftarkan di dalam grup `SuperAdminMiddleware` (sama dengan `admin.classrooms.attendances.export`) sehingga guest diredirect ke login (`302`), dan role `basic`, `admin_sesi`, serta `admin` ditolak (`403 Forbidden`).
>    - Route tersebut **WAJIB** ditempatkan **SEBELUM** `Route::get('/admin/classrooms/{id}', ...)` agar segmen `attendances` tidak tertangkap oleh parameter `{id}`.
> 4. **Berbagi Validasi Tanpa Merusak Test Export Eksisting:**
>    - Ekstrak aturan validasi tanggal & format di `ClassroomScheduleController` menjadi helper `private function makeRecapValidator(Request $request)`.
>    - Pada `exportRecap()`, **TETAP** panggil `$validator->validate()` (jangan ubah menjadi JSON response) karena `AdminClassroomRecapExportTest` menguji `assertSessionHasErrors(...)` untuk request GET biasa.
>    - Pada `previewRecap()`, gunakan `if ($validator->fails()) { return $this->validationResponse(...); }` agar endpoint preview selalu mengembalikan JSON HTTP `422` yang rapi untuk `fetch()`.
> 5. **Format Array JSON Terurut (Hindari Map Associative Ber-key Integer):**
>    - Pada `buildPreviewPayload()`, kembalikan `mentors` dan `rows[].cells` sebagai **array 0-indexed terurut** (urutan `cells` sejajar dengan urutan `mentors`). Jangan mengembalikan associative array `[mentorId => cell]` mentah ke JSON agar tidak ambigu antara JSON Array vs JSON Object di JavaScript.
> 6. **Perbedaan Tampilan Preview Excel vs CSV:**
>    - **Mode Excel (`xlsx`)**: Header 2 baris (`Hari` & `Tanggal` `rowspan="2"`, `Nama Mentor` `colspan="N"`), pewarnaan sel hijau (`#bbf7d0`, teks `#166534`) untuk `submitted` dan kuning (`#fef08a`, teks `#854d0e`) untuk `pending`, serta baris bawah `TOTAL PERTEMUAN` (`colspan="2"`).
>    - **Mode CSV (`csv`)**: Header 1 baris (`Hari`, `Tanggal`, nama tiap mentor), sel teks polos berlatar putih (tanpa warna hijau/kuning sesuai file `.csv` asli), dan baris bawah `TOTAL PERTEMUAN` + kolom tanggal kosong `""` + angka total per mentor.
> 7. **Keamanan Frontend (XSS, Race Condition & Session Expired):**
>    - **WAJIB** escape seluruh teks dari server (`mentor.name`, `cell.text`, `row.day_name`, `row.date`) memakai fungsi `escapeExportHtml(...)` sebelum dimasukkan ke `innerHTML`.
>    - **WAJIB** gunakan `AbortController` saat memanggil `fetch()` agar jika user mengklik **Preview** berulang kali atau menutup modal saat loading, request lama dibatalkan dan tidak menimpa state baru.
>    - Karena `AdminMiddleware` / `SuperAdminMiddleware` melakukan redirect `302` ke `/login` saat sesi habis, cek `response.redirected` dan header `content-type` sebelum memanggil `response.json()`.
> 8. **JANGAN Ubah ID Elemen & Route Eksisting:**
>    - Pertahankan `id="exportAttendanceModal"`, `id="exportStartDate"`, `id="exportEndDate"`, teks `Export Excel`, `Export CSV`, dan `route('admin.classrooms.attendances.export')` agar `tests/Feature/AdminClassroomRecapExportTest.php` tetap lulus 100%.
> 9. **Aturan CSS Modal & Tabel Preview (Hindari Bentrok dengan `public/css/app.css`):**
>    - Pindahkan `max-width` modal dari inline style ke class CSS `.export-modal-content` (`max-width: 540px`) dan `.export-modal-content.is-expanded` (`max-width: 1120px`) agar modal dapat melebar mulus saat preview dibuka.
>    - **JANGAN** gunakan class `.data-table` pada tabel preview, karena di `public/css/app.css` `.data-table tr:hover` menggunakan `!important` yang akan menimpa warna hijau/kuning sel Excel. Gunakan class khusus `.export-preview-table`.

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (`superadmin`)
1. Pengguna membuka halaman Manajemen Classroom: `GET /admin/classrooms`.
2. Pengguna mengklik tombol **Export Excel** atau **Export CSV** di header halaman.
3. Modal **`#exportAttendanceModal`** terbuka dalam ukuran ringkas (`540px`) menampilkan:
   - Input **Tanggal Mulai (`#exportStartDate`)** dan **Tanggal Akhir (`#exportEndDate`)** berdampingan dalam grid 2 kolom (default: tanggal awal s/d akhir bulan berjalan WIB).
   - Keterangan rentang maksimal 366 hari & baris **TOTAL PERTEMUAN**.
   - Keterangan warna sel (`#exportColorLegend`) khusus mode Excel (hijau = Sudah Presensi, kuning = Ada Jadwal Belum Presensi).
   - Tiga tombol aksi di footer modal:
     - **Batal** (menutup modal),
     - **Preview** (`#previewExportBtn`, tombol baru berwarna biru lembut dengan ikon mata `fa-eye`),
     - **Download Excel** / **Download CSV** (`#confirmExportBtn`, tetap dapat diklik langsung tanpa harus preview terlebih dahulu).
4. Ketika pengguna mengklik tombol **Preview**:
   - Frontend memvalidasi rentang tanggal (wajib diisi, `end_date >= start_date`, maksimal 366 hari).
   - Modal melebar mulus (`class="is-expanded"`, `max-width: 1120px; width: 95%;`) dan menampilkan area **`#exportPreviewSection`** dengan indikator loading.
   - Frontend memanggil `GET /admin/classrooms/attendances/preview?format={xlsx|csv}&start_date={YYYY-MM-DD}&end_date={YYYY-MM-DD}`.
   - Setelah data JSON diterima, modal menampilkan:
     - **Header Preview**: Badge mode (`Preview Excel (.xlsx)` atau `Preview CSV (.csv — Teks Polos)`), ringkasan jumlah hari, jumlah mentor, total pertemuan sudah presensi, dan tombol **Tutup Preview**.
     - **Tabel Matriks Scrollable** (`max-height: 400px; overflow: auto;`) dengan:
       - `<thead>` sticky di atas,
       - kolom **Hari** & **Tanggal** sticky di sisi kiri saat scroll horizontal,
       - `<tfoot>` (**TOTAL PERTEMUAN**) sticky di bawah,
       - layout dan warna sel sesuai format yang dipilih (`xlsx` vs `csv`).
5. Jika setelah preview tampil pengguna mengubah **Tanggal Mulai** atau **Tanggal Akhir**:
   - Muncul banner peringatan kuning lembut (**`#exportPreviewStaleNotice`**): *"Rentang tanggal berubah. Klik Preview untuk memperbarui data pratinjau."* dilengkapi tombol cepat **Perbarui Preview**.
6. Pengguna dapat langsung mengklik **Download Excel** / **Download CSV** kapan saja — browser mengunduh file dengan rentang tanggal yang sedang terpilih dan menutup modal.

### 1.2. Spesifikasi Endpoint Preview

| Item | Spesifikasi |
| :--- | :--- |
| **Method & URL** | `GET /admin/classrooms/attendances/preview` |
| **Route Name** | `admin.classrooms.attendances.preview` |
| **Middleware** | `App\Http\Middleware\AdminMiddleware` + `App\Http\Middleware\SuperAdminMiddleware` |
| **Controller Action** | `App\Http\Controllers\Admin\ClassroomScheduleController::previewRecap` |
| **Role Diizinkan** | Hanya `superadmin` (guest → `302` login; `basic`, `admin_sesi`, `admin` → `403`) |
| **Query Parameters** | `format` (`xlsx` \| `csv`, opsional default `xlsx`), `start_date` (`YYYY-MM-DD`, required), `end_date` (`YYYY-MM-DD`, required, `>= start_date`, max selisih 366 hari) |

**Contoh Response Sukses (`200 OK`):**
```json
{
  "status": "success",
  "message": "Preview rekap presensi berhasil dimuat.",
  "data": {
    "format": "xlsx",
    "start_date": "2026-12-01",
    "end_date": "2026-12-03",
    "summary": {
      "total_days": 3,
      "total_mentors": 2,
      "total_submitted_meetings": 4,
      "total_submitted_cells": 2,
      "total_pending_cells": 2
    },
    "mentors": [
      { "id": 10, "name": "Andi Mentor", "total_meetings": 3 },
      { "id": 11, "name": "Budi Mentor", "total_meetings": 1 }
    ],
    "rows": [
      {
        "day_name": "Selasa",
        "date": "2026-12-01",
        "cells": [
          { "mentor_id": 10, "text": "Kelas Matematika, Kelas Fisika", "status": "submitted" },
          { "mentor_id": 11, "text": "Kelas Kimia", "status": "pending" }
        ]
      }
    ]
  }
}
```

**Contoh Response Validasi Gagal (`422 Unprocessable Entity`):**
```json
{
  "status": "error",
  "message": "Tanggal akhir harus sama atau setelah tanggal mulai.",
  "data": {
    "end_date": ["Tanggal akhir harus sama atau setelah tanggal mulai."]
  }
}
```

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `routes/web.php` | **Edit** | Daftarkan route `GET /admin/classrooms/attendances/preview` (`admin.classrooms.attendances.preview`) di dalam grup `SuperAdminMiddleware`, tepat di bawah route `attendances/export`. |
| 2 | `app/Services/ClassroomAttendanceRecapExportService.php` | **Edit** | Tambahkan method `buildPreviewPayload(string $startDate, string $endDate, string $format = 'xlsx'): array` yang menggunakan ulang `buildMatrixData()`. |
| 3 | `app/Http/Controllers/Admin/ClassroomScheduleController.php` | **Edit** | Ekstrak `makeRecapValidator(Request $request)` untuk dipakai bersama oleh `exportRecap()` dan method baru `previewRecap()`. |
| 4 | `resources/views/admin/classrooms/index.blade.php` | **Edit** | Perbarui modal `#exportAttendanceModal` (tombol **Preview**, container `#exportPreviewSection`, stale notice, layout filter 2 kolom), tambahkan CSS `.export-preview-table` & `.export-modal-content.is-expanded`, serta tambahkan script JS Preview lengkap. |
| 5 | `tests/Feature/AdminClassroomRecapPreviewTest.php` | **File Baru** | Automated Feature Test untuk tampilan tombol/container preview di `/admin/classrooms`, proteksi otorisasi role, validasi JSON `422`, konsistensi matriks `xlsx` & `csv` (termasuk status sel & total), dan edge case 0 mentor. |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

```text
[Task 1] Route: routes/web.php (GET /admin/classrooms/attendances/preview)
    │
    ▼
[Task 2] Service: app/Services/ClassroomAttendanceRecapExportService.php (buildPreviewPayload)
    │
    ▼
[Task 3] Controller: app/Http/Controllers/Admin/ClassroomScheduleController.php (makeRecapValidator + previewRecap)
    │
    ▼
[Checkpoint 1: php -l, php artisan route:list, & jalankan AdminClassroomRecapExportTest eksisting]
    │
    ▼
[Task 4] View: resources/views/admin/classrooms/index.blade.php (Modal HTML, CSS Preview, & JS Fetch/Render)
    │
    ▼
[Checkpoint 2: Verifikasi compile Blade (view:cache)]
    │
    ▼
[Task 5] Feature Test: tests/Feature/AdminClassroomRecapPreviewTest.php
    │
    ▼
[Checkpoint 3 (Final): php artisan test & Verifikasi Manual di Browser]
```

---

## 4. Langkah Implementasi Detail

### Task 1: Tambahkan Route Preview Rekap Presensi
- **File:** `routes/web.php`
- **Lokasi:** Di dalam grup `SuperAdminMiddleware` bagian `// Modul Classroom`, tepat di bawah route `admin.classrooms.attendances.export` dan **SEBELUM** `Route::get('/admin/classrooms/{id}', ...)` (sekitar baris 124–128).

**Kode Saat Ini:**
```php
        Route::get('/admin/classrooms/today-schedules', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'todaySchedules'])->name('admin.classrooms.today-schedules.index');
        Route::get('/admin/classrooms/attendances/export', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'exportRecap'])->name('admin.classrooms.attendances.export');
        Route::post('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'store'])->name('admin.classrooms.store');
```

**Ubah Menjadi (tambahkan 1 baris `attendances/preview`):**
```php
        Route::get('/admin/classrooms/today-schedules', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'todaySchedules'])->name('admin.classrooms.today-schedules.index');
        Route::get('/admin/classrooms/attendances/export', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'exportRecap'])->name('admin.classrooms.attendances.export');
        Route::get('/admin/classrooms/attendances/preview', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'previewRecap'])->name('admin.classrooms.attendances.preview');
        Route::post('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'store'])->name('admin.classrooms.store');
```

**Acceptance Criteria Task 1:**
- [ ] Route `GET /admin/classrooms/attendances/preview` terdaftar dengan nama `admin.classrooms.attendances.preview` dan berada di dalam `SuperAdminMiddleware`.
- [ ] Route terdaftar sebelum `/admin/classrooms/{id}`.

---

### Task 2: Tambahkan Method `buildPreviewPayload` pada Service Export
- **File:** `app/Services/ClassroomAttendanceRecapExportService.php`
- **Catatan Import:** Tidak perlu menambah `use` statement baru.
- **Lokasi:** Tambahkan method `buildPreviewPayload(...)` tepat di bawah method `buildMatrixData(...)` dan sebelum `buildFilename(...)` (sekitar baris 129–133).

**Tambahkan Method Berikut:**
```php
    /**
     * Membangun payload JSON terstruktur untuk fitur Preview Export Rekap Presensi (Excel / CSV).
     * Menggunakan buildMatrixData() sebagai single source of truth agar isi preview 100% identik dengan file export.
     *
     * @return array{
     *     format: string,
     *     start_date: string,
     *     end_date: string,
     *     summary: array{
     *         total_days: int,
     *         total_mentors: int,
     *         total_submitted_meetings: int,
     *         total_submitted_cells: int,
     *         total_pending_cells: int
     *     },
     *     mentors: array<int, array{id: int, name: string, total_meetings: int}>,
     *     rows: array<int, array{
     *         day_name: string,
     *         date: string,
     *         cells: array<int, array{mentor_id: int, text: string, status: string}>
     *     }>
     * }
     */
    public function buildPreviewPayload(string $startDate, string $endDate, string $format = 'xlsx'): array
    {
        $safeFormat = $format === 'csv' ? 'csv' : 'xlsx';
        $matrix = $this->buildMatrixData($startDate, $endDate);
        $mentors = $matrix['mentors'];

        $submittedCells = 0;
        $pendingCells = 0;
        $rows = [];

        foreach ($matrix['rows'] as $row) {
            $orderedCells = [];

            foreach ($mentors as $mentor) {
                $mentorId = (int) $mentor->id;
                $cell = $row['cells'][$mentorId] ?? [
                    'text' => '',
                    'status' => 'empty',
                ];

                if ($cell['status'] === 'submitted') {
                    $submittedCells++;
                } elseif ($cell['status'] === 'pending') {
                    $pendingCells++;
                }

                $orderedCells[] = [
                    'mentor_id' => $mentorId,
                    'text' => (string) $cell['text'],
                    'status' => (string) $cell['status'],
                ];
            }

            $rows[] = [
                'day_name' => $row['day_name'],
                'date' => $row['date'],
                'cells' => $orderedCells,
            ];
        }

        $mentorPayload = [];
        foreach ($mentors as $mentor) {
            $mentorId = (int) $mentor->id;
            $mentorPayload[] = [
                'id' => $mentorId,
                'name' => (string) $mentor->name,
                'total_meetings' => (int) ($matrix['totals'][$mentorId] ?? 0),
            ];
        }

        return [
            'format' => $safeFormat,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'summary' => [
                'total_days' => count($rows),
                'total_mentors' => count($mentorPayload),
                'total_submitted_meetings' => (int) array_sum($matrix['totals']),
                'total_submitted_cells' => $submittedCells,
                'total_pending_cells' => $pendingCells,
            ],
            'mentors' => $mentorPayload,
            'rows' => $rows,
        ];
    }
```

**Acceptance Criteria Task 2:**
- [ ] `buildPreviewPayload()` memanggil `buildMatrixData()` tanpa menduplikasi query database.
- [ ] Daftar `mentors` dan `rows[].cells` selalu berbentuk array 0-indexed dengan urutan identik.
- [ ] `summary` menghitung `total_days`, `total_mentors`, `total_submitted_meetings`, `total_submitted_cells`, dan `total_pending_cells` secara akurat.

---

### Task 3: Tambahkan Method `previewRecap` & Helper Validasi pada Controller
- **File:** `app/Http/Controllers/Admin/ClassroomScheduleController.php`
- **Catatan Import:** Semua class yang dibutuhkan (`Carbon`, `ClassroomAttendanceRecapExportService`, `Request`, `Validator`, `ResponseTrait`) **sudah di-import** di bagian atas file (baris 10–21). **Jangan** menambahkan import duplikat.
- **Lokasi:** Method `exportRecap(...)` berada di sekitar baris 82–126.

**Kode Saat Ini (baris 82–126):**
```php
    /**
     * Export rekap presensi semua classroom & mentor (format matriks Excel/CSV) sesuai rentang tanggal.
     */
    public function exportRecap(Request $request, ClassroomAttendanceRecapExportService $exportService)
    {
        $validator = Validator::make($request->all(), [
            'format' => ['nullable', 'in:csv,xlsx'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'format.in' => 'Format export harus csv atau xlsx.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.required' => 'Tanggal akhir wajib diisi.',
            'end_date.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        $validator->after(function (\Illuminate\Validation\Validator $v) use ($request) {
            if ($v->errors()->has('start_date') || $v->errors()->has('end_date')) {
                return;
            }

            $start = Carbon::createFromFormat('Y-m-d', (string) $request->input('start_date'))->startOfDay();
            $end = Carbon::createFromFormat('Y-m-d', (string) $request->input('end_date'))->startOfDay();

            if ($start->diffInDays($end) > 366) {
                $v->errors()->add('end_date', 'Rentang tanggal export maksimal 366 hari.');
            }
        });

        $validated = $validator->validate();

        $format = $validated['format'] ?? 'xlsx';
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];

        if ($format === 'csv') {
            return $exportService->exportCsv($startDate, $endDate);
        }

        return $exportService->exportXlsx($startDate, $endDate);
    }
```

**Ubah Menjadi (refactor ke `makeRecapValidator()` + tambahkan `previewRecap()`):**
```php
    /**
     * Export rekap presensi semua classroom & mentor (format matriks Excel/CSV) sesuai rentang tanggal.
     */
    public function exportRecap(Request $request, ClassroomAttendanceRecapExportService $exportService)
    {
        $validated = $this->makeRecapValidator($request)->validate();

        $format = $validated['format'] ?? 'xlsx';
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];

        if ($format === 'csv') {
            return $exportService->exportCsv($startDate, $endDate);
        }

        return $exportService->exportXlsx($startDate, $endDate);
    }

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

    /**
     * Validator bersama untuk endpoint export & preview rekap presensi classroom.
     */
    private function makeRecapValidator(Request $request): \Illuminate\Validation\Validator
    {
        $validator = Validator::make($request->all(), [
            'format' => ['nullable', 'in:csv,xlsx'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'format.in' => 'Format export harus csv atau xlsx.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.required' => 'Tanggal akhir wajib diisi.',
            'end_date.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        $validator->after(function (\Illuminate\Validation\Validator $v) use ($request) {
            if ($v->errors()->has('start_date') || $v->errors()->has('end_date')) {
                return;
            }

            $start = Carbon::createFromFormat('Y-m-d', (string) $request->input('start_date'))->startOfDay();
            $end = Carbon::createFromFormat('Y-m-d', (string) $request->input('end_date'))->startOfDay();

            if ($start->diffInDays($end) > 366) {
                $v->errors()->add('end_date', 'Rentang tanggal export maksimal 366 hari.');
            }
        });

        return $validator;
    }
```

**Acceptance Criteria Task 3:**
- [ ] `exportRecap()` tetap berfungsi identik seperti sebelumnya (termasuk redirect + session errors jika dipanggil tanpa `Accept: application/json`).
- [ ] `previewRecap()` mengembalikan JSON `200` dengan struktur `status: 'success'` dan `data` dari `buildPreviewPayload()`.
- [ ] `previewRecap()` mengembalikan JSON `422` saat tanggal kosong, `end_date < start_date`, format tidak valid, atau rentang `> 366` hari.

#### Checkpoint 1 (Verifikasi Backend Syntax, Route & Regresi Export)
Jalankan perintah berikut di terminal:
```bash
php -l routes/web.php
php -l app/Services/ClassroomAttendanceRecapExportService.php
php -l app/Http/Controllers/Admin/ClassroomScheduleController.php
php artisan route:list --path=admin/classrooms/attendances
php artisan test tests/Feature/AdminClassroomRecapExportTest.php
```
**Kriteria Lulus:**
- Tidak ada syntax error pada ketiga file PHP.
- `route:list` menampilkan `GET admin/classrooms/attendances/export` dan `GET admin/classrooms/attendances/preview`.
- Seluruh test pada `AdminClassroomRecapExportTest.php` tetap hijau (**0 failed**).

---

### Task 4: Perbarui Modal Export (UI Tombol Preview, Tabel Preview, CSS & JavaScript)
- **File:** `resources/views/admin/classrooms/index.blade.php`
- Terdapat **3 sub-edit terpisah** di file ini. Kerjakan berurutan dari 4.1 sampai 4.3.

#### Sub-Edit 4.1: Perbarui Markup Modal `#exportAttendanceModal`
- **Lokasi:** Baris 177–247 di `resources/views/admin/classrooms/index.blade.php`.
- **Perubahan utama:**
  1. Ganti inline `max-width: 500px;` menjadi class `export-modal-content` + `id="exportAttendanceModalContent"` agar bisa melebar saat preview aktif.
  2. Susun `Tanggal Mulai` dan `Tanggal Akhir` dalam 2 kolom (`.export-date-grid`) agar ruang vertikal modal tetap lega saat preview dibuka.
  3. Tambahkan section `#exportPreviewSection` (header ringkasan, stale notice, loading, error, dan wrapper tabel `#exportPreviewTable`).
  4. Tambahkan tombol **`#previewExportBtn`** (*Preview*) di footer modal berdampingan dengan tombol **Batal** dan **Download Excel / Download CSV**.

**Kode Saat Ini (baris 177–247):**
```html
<!-- Modal Filter Export Rekap Presensi (Excel / CSV) -->
<div class="modal-overlay" id="exportAttendanceModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 500px; width: 92%; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <div>
                <h3 id="exportModalTitle" style="font-family: 'Outfit', sans-serif; margin: 0;">Export Rekap Presensi</h3>
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin: 4px 0 0 0;">
                    Pilih rentang tanggal pertemuan untuk diekspor (baris = tanggal, kolom = mentor).
                </p>
            </div>
            <button type="button" class="btn-icon" onclick="closeExportAttendanceModal()" title="Tutup">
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

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button"
                        class="btn-primary"
                        style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border);"
                        onclick="closeExportAttendanceModal()">
                    Batal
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

#### Sub-Edit 4.2: Tambahkan CSS untuk Modal Expandable & Tabel Preview Matriks
- **Lokasi:** Di dalam tag `<style>` pada `resources/views/admin/classrooms/index.blade.php` (tepat sebelum tag penutup `</style>`, sekitar baris 301).
- **Tujuan:** Menangani lebar modal normal vs expanded, grid tanggal responsif, sticky header/footer/kolom kiri, serta pewarnaan sel Excel vs mode teks polos CSV tanpa bentrok dengan `.data-table`.

**Tambahkan CSS Berikut Tepat Sebelum `</style>`:**
```css
    /* Export Modal & Preview Matrix Styles */
    .export-modal-content {
        width: 92%;
        max-width: 540px;
        transition: max-width 0.25s ease;
    }
    .export-modal-content.is-expanded {
        width: 95%;
        max-width: 1120px;
    }
    .export-date-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }
    @media (max-width: 640px) {
        .export-date-grid {
            grid-template-columns: 1fr;
        }
    }
    .export-preview-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 10px;
    }
    .export-preview-summary {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        font-size: 0.78rem;
        color: var(--text-secondary);
    }
    .export-preview-pill {
        background: #f1f5f9;
        color: #334155;
        padding: 3px 9px;
        border-radius: 999px;
        font-weight: 600;
    }
    .export-preview-stale {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        padding: 10px 12px;
        margin-bottom: 10px;
        border-radius: 8px;
        background: #fffbeb;
        border: 1px solid #fcd34d;
        color: #92400e;
        font-size: 0.82rem;
    }
    .export-preview-refresh-btn {
        background: #ffffff;
        color: #92400e;
        border: 1px solid #f59e0b;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
    }
    .export-preview-refresh-btn:hover {
        background: #fef3c7;
    }
    .export-preview-state {
        padding: 28px 16px;
        border-radius: 10px;
        border: 1px solid var(--glass-border);
        background: #f8fafc;
        text-align: center;
        color: var(--text-secondary);
        font-size: 0.88rem;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .export-preview-state.is-error {
        background: #fef2f2;
        border-color: #fecaca;
        color: #b91c1c;
    }
    .export-preview-table-wrapper {
        max-height: 400px;
        overflow: auto;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #ffffff;
    }
    .export-preview-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.8rem;
        color: #0f172a;
    }
    .export-preview-table thead {
        position: sticky;
        top: 0;
        z-index: 4;
    }
    .export-preview-table tfoot {
        position: sticky;
        bottom: 0;
        z-index: 4;
    }
    .export-preview-table th,
    .export-preview-table td {
        padding: 7px 10px;
        border-right: 1px solid #cbd5e1;
        border-bottom: 1px solid #cbd5e1;
        vertical-align: middle;
    }
    .export-preview-table thead th {
        background: #e2e8f0;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        white-space: nowrap;
    }
    .export-preview-table .col-day {
        min-width: 88px;
        width: 88px;
        text-align: center;
        white-space: nowrap;
    }
    .export-preview-table .col-date {
        min-width: 108px;
        width: 108px;
        text-align: center;
        white-space: nowrap;
    }
    .export-preview-table .col-mentor {
        min-width: 155px;
    }
    .export-preview-table .sticky-col-day {
        position: sticky;
        left: 0;
        z-index: 2;
        background: #ffffff;
    }
    .export-preview-table .sticky-col-date {
        position: sticky;
        left: 88px;
        z-index: 2;
        background: #ffffff;
    }
    .export-preview-table thead .sticky-col-day,
    .export-preview-table thead .sticky-col-date {
        z-index: 6;
        background: #e2e8f0;
    }
    .export-preview-table tfoot td {
        background: #f1f5f9;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        border-top: 2px solid #94a3b8;
    }
    .export-preview-table tfoot .sticky-col-day,
    .export-preview-table tfoot .sticky-col-date {
        z-index: 5;
        background: #f1f5f9;
    }
    /* Mode Excel: Pewarnaan sel hijau & kuning sesuai SimpleXlsxBuilder */
    .export-preview-table.mode-xlsx td.cell-submitted {
        background: #bbf7d0;
        color: #166534;
        font-weight: 500;
    }
    .export-preview-table.mode-xlsx td.cell-pending {
        background: #fef08a;
        color: #854d0e;
        font-weight: 500;
    }
    .export-preview-table.mode-xlsx td.cell-empty {
        background: #ffffff;
    }
    /* Mode CSV: Teks polos tanpa warna sel */
    .export-preview-table.mode-csv td.cell-mentor {
        background: #ffffff;
        color: #0f172a;
    }
```

#### Sub-Edit 4.3: Perbarui JavaScript Export & Tambahkan Logika Preview
- **Lokasi:** Baris 347–419 di `resources/views/admin/classrooms/index.blade.php` (dari `const exportRecapBaseUrl = ...` sampai akhir tag `</script>`).

**Kode Saat Ini (baris 347–419):**
```javascript
    const exportRecapBaseUrl = "{{ route('admin.classrooms.attendances.export') }}";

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

    function submitExportAttendance(event) {
        event.preventDefault();

        const format = document.getElementById('exportFormatInput').value || 'xlsx';
        const startDate = document.getElementById('exportStartDate').value;
        const endDate = document.getElementById('exportEndDate').value;

        if (!startDate || !endDate) {
            showToast('Tanggal mulai dan tanggal akhir wajib diisi.', 'error');
            return;
        }

        if (endDate < startDate) {
            showToast('Tanggal akhir harus sama atau setelah tanggal mulai.', 'error');
            return;
        }

        const startMs = new Date(`${startDate}T00:00:00`).getTime();
        const endMs = new Date(`${endDate}T00:00:00`).getTime();
        const diffDays = Math.round((endMs - startMs) / (1000 * 60 * 60 * 24));
        if (diffDays > 366) {
            showToast('Rentang tanggal export maksimal 366 hari.', 'error');
            return;
        }

        const params = new URLSearchParams({
            format: format,
            start_date: startDate,
            end_date: endDate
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

**Ubah Menjadi:**
```javascript
    const exportRecapBaseUrl = "{{ route('admin.classrooms.attendances.export') }}";
    const exportPreviewBaseUrl = "{{ route('admin.classrooms.attendances.preview') }}";

    let exportPreviewAbortController = null;
    let lastLoadedPreviewKey = null;

    function escapeExportHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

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

    function resetExportPreview() {
        if (exportPreviewAbortController) {
            exportPreviewAbortController.abort();
            exportPreviewAbortController = null;
        }

        lastLoadedPreviewKey = null;

        const modalContent = document.getElementById('exportAttendanceModalContent');
        if (modalContent) modalContent.classList.remove('is-expanded');

        const section = document.getElementById('exportPreviewSection');
        if (section) section.style.display = 'none';

        const loadingEl = document.getElementById('exportPreviewLoading');
        if (loadingEl) loadingEl.style.display = 'none';

        const errorEl = document.getElementById('exportPreviewError');
        if (errorEl) {
            errorEl.style.display = 'none';
            errorEl.innerText = '';
        }

        const staleEl = document.getElementById('exportPreviewStaleNotice');
        if (staleEl) staleEl.style.display = 'none';

        const tableWrapper = document.getElementById('exportPreviewTableWrapper');
        if (tableWrapper) tableWrapper.style.display = 'none';

        const tableEl = document.getElementById('exportPreviewTable');
        if (tableEl) tableEl.innerHTML = '';

        const summaryEl = document.getElementById('exportPreviewSummary');
        if (summaryEl) summaryEl.innerHTML = '';

        const previewBtn = document.getElementById('previewExportBtn');
        if (previewBtn) {
            previewBtn.disabled = false;
            previewBtn.innerHTML = '<i class="fas fa-eye"></i> Preview';
        }
    }

    function checkExportPreviewStale() {
        const staleEl = document.getElementById('exportPreviewStaleNotice');
        if (!staleEl || !lastLoadedPreviewKey) return;

        const format = document.getElementById('exportFormatInput').value === 'csv' ? 'csv' : 'xlsx';
        const startDate = document.getElementById('exportStartDate').value;
        const endDate = document.getElementById('exportEndDate').value;
        const currentKey = `${format}|${startDate}|${endDate}`;

        staleEl.style.display = currentKey !== lastLoadedPreviewKey ? 'flex' : 'none';
    }

    function openExportAttendanceModal(format) {
        const safeFormat = format === 'csv' ? 'csv' : 'xlsx';
        const isExcel = safeFormat === 'xlsx';

        resetExportPreview();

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
        resetExportPreview();
        document.getElementById('exportAttendanceModal').classList.remove('active');
    }

    function renderExportPreview(data) {
        const isCsv = data.format === 'csv';
        const mentors = Array.isArray(data.mentors) ? data.mentors : [];
        const rows = Array.isArray(data.rows) ? data.rows : [];
        const summary = data.summary || {};

        const modeBadge = document.getElementById('exportPreviewModeBadge');
        if (modeBadge) {
            if (isCsv) {
                modeBadge.style.background = 'rgba(15, 118, 110, 0.12)';
                modeBadge.style.color = '#0f766e';
                modeBadge.innerText = 'Preview CSV (.csv — Teks Polos)';
            } else {
                modeBadge.style.background = 'rgba(5, 150, 105, 0.12)';
                modeBadge.style.color = '#047857';
                modeBadge.innerText = 'Preview Excel (.xlsx)';
            }
        }

        const summaryEl = document.getElementById('exportPreviewSummary');
        if (summaryEl) {
            summaryEl.innerHTML = `
                <span class="export-preview-pill">${escapeExportHtml(data.start_date)} s/d ${escapeExportHtml(data.end_date)}</span>
                <span class="export-preview-pill">${Number(summary.total_days || rows.length)} Hari</span>
                <span class="export-preview-pill">${Number(summary.total_mentors || mentors.length)} Mentor</span>
                <span class="export-preview-pill">Total Presensi: ${Number(summary.total_submitted_meetings || 0)}</span>
            `;
        }

        const tableEl = document.getElementById('exportPreviewTable');
        if (!tableEl) return;

        tableEl.className = `export-preview-table ${isCsv ? 'mode-csv' : 'mode-xlsx'}`;

        if (mentors.length === 0) {
            tableEl.innerHTML = `
                <thead>
                    <tr>
                        <th class="col-day sticky-col-day">Hari</th>
                        <th class="col-date sticky-col-date">Tanggal</th>
                        <th>Informasi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 28px; color: var(--text-secondary);">
                            Belum ada mentor (Admin Sesi) yang terdaftar.
                        </td>
                    </tr>
                </tbody>
            `;
            return;
        }

        // Bangun thead sesuai format (Excel = 2 baris dengan merge Nama Mentor; CSV = 1 baris datar)
        let theadHtml = '';
        if (isCsv) {
            theadHtml = `
                <thead>
                    <tr>
                        <th class="col-day sticky-col-day">Hari</th>
                        <th class="col-date sticky-col-date">Tanggal</th>
                        ${mentors.map(m => `<th class="col-mentor">${escapeExportHtml(m.name)}</th>`).join('')}
                    </tr>
                </thead>
            `;
        } else {
            theadHtml = `
                <thead>
                    <tr>
                        <th rowspan="2" class="col-day sticky-col-day">Hari</th>
                        <th rowspan="2" class="col-date sticky-col-date">Tanggal</th>
                        <th colspan="${mentors.length}">Nama Mentor</th>
                    </tr>
                    <tr>
                        ${mentors.map(m => `<th class="col-mentor">${escapeExportHtml(m.name)}</th>`).join('')}
                    </tr>
                </thead>
            `;
        }

        // Bangun tbody (baris tanggal x kolom mentor)
        const tbodyRowsHtml = rows.map(row => {
            const cells = Array.isArray(row.cells) ? row.cells : [];
            const mentorCellsHtml = cells.map(cell => {
                const statusClass = cell.status === 'submitted'
                    ? 'cell-submitted'
                    : (cell.status === 'pending' ? 'cell-pending' : 'cell-empty');
                return `<td class="col-mentor cell-mentor ${statusClass}">${escapeExportHtml(cell.text)}</td>`;
            }).join('');

            return `
                <tr>
                    <td class="col-day sticky-col-day">${escapeExportHtml(row.day_name)}</td>
                    <td class="col-date sticky-col-date">${escapeExportHtml(row.date)}</td>
                    ${mentorCellsHtml}
                </tr>
            `;
        }).join('');

        // Bangun tfoot (TOTAL PERTEMUAN) sesuai format
        const totalMentorCellsHtml = mentors
            .map(m => `<td class="col-mentor">${Number(m.total_meetings || 0)}</td>`)
            .join('');

        const tfootHtml = isCsv
            ? `
                <tfoot>
                    <tr>
                        <td class="col-day sticky-col-day">TOTAL PERTEMUAN</td>
                        <td class="col-date sticky-col-date"></td>
                        ${totalMentorCellsHtml}
                    </tr>
                </tfoot>
            `
            : `
                <tfoot>
                    <tr>
                        <td colspan="2" class="sticky-col-day">TOTAL PERTEMUAN</td>
                        ${totalMentorCellsHtml}
                    </tr>
                </tfoot>
            `;

        tableEl.innerHTML = `${theadHtml}<tbody>${tbodyRowsHtml}</tbody>${tfootHtml}`;
    }

    async function loadExportAttendancePreview() {
        const range = validateExportDateRange();
        if (!range) return;

        if (exportPreviewAbortController) {
            exportPreviewAbortController.abort();
        }
        const controller = new AbortController();
        exportPreviewAbortController = controller;

        const modalContent = document.getElementById('exportAttendanceModalContent');
        const section = document.getElementById('exportPreviewSection');
        const loadingEl = document.getElementById('exportPreviewLoading');
        const errorEl = document.getElementById('exportPreviewError');
        const staleEl = document.getElementById('exportPreviewStaleNotice');
        const tableWrapper = document.getElementById('exportPreviewTableWrapper');
        const previewBtn = document.getElementById('previewExportBtn');

        if (modalContent) modalContent.classList.add('is-expanded');
        if (section) section.style.display = 'block';
        if (loadingEl) loadingEl.style.display = 'flex';
        if (errorEl) {
            errorEl.style.display = 'none';
            errorEl.innerText = '';
        }
        if (staleEl) staleEl.style.display = 'none';
        if (tableWrapper) tableWrapper.style.display = 'none';

        if (previewBtn) {
            previewBtn.disabled = true;
            previewBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memuat...';
        }

        const params = new URLSearchParams({
            format: range.format,
            start_date: range.startDate,
            end_date: range.endDate
        });

        try {
            const response = await fetch(`${exportPreviewBaseUrl}?${params.toString()}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                signal: controller.signal
            });

            const contentType = response.headers.get('content-type') || '';
            if (response.redirected || !contentType.includes('application/json')) {
                throw new Error('Sesi Anda telah berakhir. Silakan muat ulang halaman dan login kembali.');
            }

            const payload = await response.json();

            if (!response.ok || payload.status !== 'success' || !payload.data) {
                let errorMessage = payload.message || 'Gagal memuat preview rekap presensi.';
                if (payload.data && typeof payload.data === 'object') {
                    const firstErrors = Object.values(payload.data).flat();
                    if (firstErrors.length > 0 && typeof firstErrors[0] === 'string') {
                        errorMessage = firstErrors[0];
                    }
                }
                throw new Error(errorMessage);
            }

            renderExportPreview(payload.data);
            lastLoadedPreviewKey = `${range.format}|${range.startDate}|${range.endDate}`;

            if (loadingEl) loadingEl.style.display = 'none';
            if (tableWrapper) tableWrapper.style.display = 'block';
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            const message = err?.message || 'Terjadi kesalahan saat memuat preview rekap presensi.';
            if (loadingEl) loadingEl.style.display = 'none';
            if (errorEl) {
                errorEl.innerText = message;
                errorEl.style.display = 'flex';
            }
            showToast(message, 'error');
        } finally {
            if (exportPreviewAbortController === controller) {
                exportPreviewAbortController = null;
                if (previewBtn) {
                    previewBtn.disabled = false;
                    previewBtn.innerHTML = '<i class="fas fa-eye"></i> Preview';
                }
            }
        }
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

    // Pantau perubahan tanggal untuk menampilkan peringatan stale jika preview sedang terbuka
    document.getElementById('exportStartDate').addEventListener('change', checkExportPreviewStale);
    document.getElementById('exportEndDate').addEventListener('change', checkExportPreviewStale);

    // Tutup modal jika klik area overlay di luar kotak modal
    document.getElementById('exportAttendanceModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeExportAttendanceModal();
        }
    });
```

**Acceptance Criteria Task 4:**
- [ ] Modal `#exportAttendanceModal` menampilkan tombol **Preview** (`#previewExportBtn`) berdampingan dengan **Batal** dan **Download Excel / Download CSV**.
- [ ] Mengklik **Preview** melebarkan modal, memuat data dari `admin.classrooms.attendances.preview`, dan merender matriks sesuai format (`xlsx` berwarna hijau/kuning + header 2 baris; `csv` teks polos + header 1 baris).
- [ ] Mengubah tanggal saat preview terbuka memunculkan peringatan `#exportPreviewStaleNotice`.
- [ ] Menutup modal atau membuka ulang modal mereset preview dan membatalkan request yang belum selesai.
- [ ] Semua teks dinamis di-escape dengan `escapeExportHtml()`.

#### Checkpoint 2 (Verifikasi Compile Blade)
Jalankan perintah berikut di terminal:
```bash
php artisan view:clear
php artisan view:cache
php artisan view:clear
```
**Kriteria Lulus:**
- Tidak ada Blade syntax / compile error.

---

### Task 5: Buat Automated Feature Test untuk Preview Rekap Presensi
- **File Baru:** `tests/Feature/AdminClassroomRecapPreviewTest.php`
- Buat file baru dengan isi lengkap di bawah ini:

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

    public function test_classrooms_index_displays_preview_button_container_and_endpoint_in_export_modal(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('id="previewExportBtn"', false)
            ->assertSee('id="exportPreviewSection"', false)
            ->assertSee('id="exportPreviewTable"', false)
            ->assertSee(route('admin.classrooms.attendances.preview'), false);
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

        // Role selain superadmin -> 403 Forbidden
        foreach ([$this->student, $this->mentorAndi, $this->regularAdmin] as $user) {
            $this->actingAs($user)
                ->getJson(route('admin.classrooms.attendances.preview', $params))
                ->assertForbidden();
        }
    }

    public function test_preview_returns_json_422_for_invalid_parameters(): void
    {
        // Tanpa start_date & end_date
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', ['format' => 'xlsx']))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['status', 'message', 'data' => ['start_date', 'end_date']]);

        // end_date < start_date
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['end_date']]);

        // Format tidak valid
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'pdf',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['format']]);

        // Rentang lebih dari 366 hari
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2025-01-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['data' => ['end_date']]);
    }

    public function test_preview_returns_accurate_matrix_payload_matching_export_logic(): void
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

        // 2026-12-02 (Rabu): Andi campuran (1 submitted + 1 pending -> status pending, total +1), Budi kosong
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-02',
            'submitted_at' => '2026-12-02 19:15:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-02',
            'submitted_at' => null,
        ]);

        // 2026-12-03 (Kamis): Budi 1 kelas submitted
        ClassroomAttendance::create([
            'schedule_id' => $schedChem->id,
            'classroom_id' => $classChem->id,
            'mentor_id' => $this->mentorBudi->id,
            'meeting_date' => '2026-12-03',
            'submitted_at' => '2026-12-03 18:00:00',
        ]);

        // Data di luar rentang (2026-12-05) -> tidak boleh ikut terhitung
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-05',
            'submitted_at' => '2026-12-05 19:00:00',
        ]);

        // 1. Mode Excel (xlsx)
        $response = $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ]));

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.format', 'xlsx')
            ->assertJsonPath('data.start_date', '2026-12-01')
            ->assertJsonPath('data.end_date', '2026-12-03')
            ->assertJsonPath('data.summary.total_days', 3)
            ->assertJsonPath('data.summary.total_mentors', 2)
            ->assertJsonPath('data.summary.total_submitted_meetings', 4)
            ->assertJsonPath('data.summary.total_submitted_cells', 2)
            ->assertJsonPath('data.summary.total_pending_cells', 2)
            ->assertJsonPath('data.mentors.0.name', 'Andi Mentor')
            ->assertJsonPath('data.mentors.0.total_meetings', 3)
            ->assertJsonPath('data.mentors.1.name', 'Budi Mentor')
            ->assertJsonPath('data.mentors.1.total_meetings', 1)
            // Baris 1: 2026-12-01 (Selasa)
            ->assertJsonPath('data.rows.0.day_name', 'Selasa')
            ->assertJsonPath('data.rows.0.date', '2026-12-01')
            ->assertJsonPath('data.rows.0.cells.0.text', 'Kelas Matematika, Kelas Fisika')
            ->assertJsonPath('data.rows.0.cells.0.status', 'submitted')
            ->assertJsonPath('data.rows.0.cells.1.text', 'Kelas Kimia')
            ->assertJsonPath('data.rows.0.cells.1.status', 'pending')
            // Baris 2: 2026-12-02 (Rabu)
            ->assertJsonPath('data.rows.1.day_name', 'Rabu')
            ->assertJsonPath('data.rows.1.date', '2026-12-02')
            ->assertJsonPath('data.rows.1.cells.0.text', 'Kelas Matematika, Kelas Fisika')
            ->assertJsonPath('data.rows.1.cells.0.status', 'pending')
            ->assertJsonPath('data.rows.1.cells.1.text', '')
            ->assertJsonPath('data.rows.1.cells.1.status', 'empty')
            // Baris 3: 2026-12-03 (Kamis)
            ->assertJsonPath('data.rows.2.day_name', 'Kamis')
            ->assertJsonPath('data.rows.2.date', '2026-12-03')
            ->assertJsonPath('data.rows.2.cells.0.text', '')
            ->assertJsonPath('data.rows.2.cells.0.status', 'empty')
            ->assertJsonPath('data.rows.2.cells.1.text', 'Kelas Kimia')
            ->assertJsonPath('data.rows.2.cells.1.status', 'submitted');

        // 2. Mode CSV & default format (tanpa parameter format -> xlsx)
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'csv',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ]))
            ->assertOk()
            ->assertJsonPath('data.format', 'csv')
            ->assertJsonPath('data.summary.total_submitted_meetings', 4);

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-01',
            ]))
            ->assertOk()
            ->assertJsonPath('data.format', 'xlsx')
            ->assertJsonPath('data.summary.total_days', 1);
    }

    public function test_preview_handles_zero_mentors_gracefully(): void
    {
        User::where('role', 'admin_sesi')->delete();

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.classrooms.attendances.preview', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.summary.total_days', 2)
            ->assertJsonPath('data.summary.total_mentors', 0)
            ->assertJsonPath('data.summary.total_submitted_meetings', 0)
            ->assertJsonCount(0, 'data.mentors')
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonCount(0, 'data.rows.0.cells');
    }
}
```

**Acceptance Criteria Task 5:**
- [ ] Seluruh 5 skenario test pada `AdminClassroomRecapPreviewTest` berjalan dan lulus tanpa error.

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan test baru bersama seluruh test classroom eksisting:

```bash
php artisan test tests/Feature/AdminClassroomRecapPreviewTest.php tests/Feature/AdminClassroomRecapExportTest.php tests/Feature/ClassroomModuleTest.php tests/Feature/ClassroomScheduleAttendanceTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser
Jalankan server lokal (`php artisan serve`), login sebagai **Superadmin**, lalu uji checklist berikut di `http://localhost:8000/admin/classrooms`:

- [ ] **Modal Export Excel + Preview:**
  1. Klik tombol **Export Excel** → modal terbuka dalam ukuran ringkas (`540px`) menampilkan 2 input tanggal berdampingan, keterangan warna Excel, serta tombol **Batal**, **Preview**, dan **Download Excel**.
  2. Klik **Preview** → tombol berubah menjadi loading (*Memuat...*), modal melebar mulus (`1120px`), lalu tabel matriks tampil dengan:
     - Header 2 baris (**Hari**, **Tanggal**, dan **Nama Mentor** ter-merge di atas nama-nama mentor),
     - Sel hijau (`#bbf7d0`) untuk pertemuan yang sudah presensi, sel kuning (`#fef08a`) untuk jadwal yang belum presensi,
     - Ringkasan periode, jumlah hari, jumlah mentor, dan total presensi,
     - Baris bawah **TOTAL PERTEMUAN** (sticky saat di-scroll ke bawah).
  3. Scroll tabel secara vertikal & horizontal → pastikan header atas, baris **TOTAL PERTEMUAN** bawah, serta kolom **Hari** & **Tanggal** di sisi kiri tetap menempel (sticky).
  4. Klik **Download Excel** → file `.xlsx` terunduh dan isinya identik dengan preview.
- [ ] **Modal Export CSV + Preview:**
  1. Klik tombol **Export CSV** → keterangan warna Excel tersembunyi, tombol konfirmasi bertuliskan **Download CSV**.
  2. Klik **Preview** → badge menunjukkan *Preview CSV (.csv — Teks Polos)*, header 1 baris datar, sel berlatar putih tanpa warna hijau/kuning, dan baris bawah `TOTAL PERTEMUAN` + kolom tanggal kosong + angka total.
  3. Klik **Download CSV** → file `.csv` terunduh dan isinya identik dengan preview.
- [ ] **Download Langsung Tanpa Preview:**
  1. Buka modal **Export Excel** atau **Export CSV**, langsung klik **Download** tanpa klik **Preview** → file tetap terunduh normal seperti sebelumnya.
- [ ] **Perubahan Tanggal Setelah Preview (Stale Detection):**
  1. Muat preview untuk rentang tanggal pertama.
  2. Ubah **Tanggal Mulai** atau **Tanggal Akhir** → muncul banner kuning *"Rentang tanggal berubah. Klik Preview untuk memperbarui data pratinjau."* beserta tombol **Perbarui Preview**.
  3. Klik **Perbarui Preview** → banner hilang dan tabel preview diperbarui sesuai rentang baru.
- [ ] **Validasi & Tutup Preview:**
  1. Set `Tanggal Akhir < Tanggal Mulai` lalu klik **Preview** → muncul toast error dan tidak menembak request sia-sia.
  2. Klik **Tutup Preview** → area preview tertutup dan ukuran modal kembali ringkas (`540px`).
  3. Tutup modal lalu buka lagi → kondisi modal bersih (preview tertutup).

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Mengubah `exportRecap()` Menjadi JSON Validation Response:**
   - *Jebakan:* Mengganti `$validator->validate()` di `exportRecap()` menjadi `validationResponse()` akan membuat test eksisting `AdminClassroomRecapExportTest::test_export_validates_required_dates_range_and_format` gagal karena test tersebut menguji `assertSessionHasErrors(...)`.
   - *Solusi:* Gunakan `makeRecapValidator()` untuk berbagi aturan, lalu biarkan `exportRecap()` memanggil `->validate()` dan hanya `previewRecap()` yang mengembalikan `validationResponse()`.
2. **Route Preview Diletakkan Setelah `/admin/classrooms/{id}`:**
   - *Jebakan:* Menaruh `GET /admin/classrooms/attendances/preview` di bawah `GET /admin/classrooms/{id}` berisiko bentrok pola route.
   - *Solusi:* Daftarkan tepat di bawah `GET /admin/classrooms/attendances/export` di dalam `SuperAdminMiddleware`.
3. **Inline `max-width: 500px` Menghalangi Modal Melebar:**
   - *Jebakan:* Jika `style="max-width: 500px;"` masih tertinggal di HTML modal, menambahkan class `.is-expanded` tidak akan melebarkan modal karena kalah spesifisitas inline style.
   - *Solusi:* Hapus `max-width: 500px;` dari atribut `style` dan kontrol lebar sepenuhnya lewat class `.export-modal-content` & `.export-modal-content.is-expanded`.
4. **Menggunakan Class `.data-table` pada Tabel Preview:**
   - *Jebakan:* `public/css/app.css` memiliki `.data-table tr:hover { background: rgba(37, 99, 235, 0.06) !important; }` yang menimpa warna hijau/kuning sel Excel serta padding `16px` yang terlalu lebar untuk matriks.
   - *Solusi:* Gunakan class khusus `.export-preview-table`.
5. **Tidak Meng-escape Nama Mentor / Classroom di JavaScript:**
   - *Jebakan:* Memasukkan `mentor.name` atau `cell.text` langsung ke template string `innerHTML` membuka celah XSS jika ada karakter `<`, `>`, atau `"`.
   - *Solusi:* Selalu bungkus dengan `escapeExportHtml(...)`.
6. **Crash `Unexpected token '<'` Saat Sesi Login Habis:**
   - *Jebakan:* `SuperAdminMiddleware` melakukan redirect `302` ke halaman HTML login saat sesi habis; langsung memanggil `response.json()` akan melempar error parsing yang membingungkan user.
   - *Solusi:* Cek `response.redirected || !contentType.includes('application/json')` sebelum `response.json()`.
7. **Border Sticky Hilang pada `border-collapse: collapse`:**
   - *Jebakan:* Di Chrome/Edge, tabel dengan `border-collapse: collapse` dan `position: sticky` sering kehilangan garis batas sel saat di-scroll.
   - *Solusi:* Gunakan `border-collapse: separate; border-spacing: 0;` sebagaimana tercantum pada Sub-Edit 4.2.
