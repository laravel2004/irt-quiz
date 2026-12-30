# Rencana Implementasi: Form Absensi Mentor (`/admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}`) — Materi Pembelajaran Hanya Link (Tanpa Upload File)

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk mengubah bagian **Materi Pembelajaran** pada halaman **Form Absensi Mentor** (`GET /admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}`, contoh: `/admin-sesi/classrooms/17/attendances/121`) agar **hanya menerima input Link Materi (`link_materi`)** dan **tidak lagi menampilkan maupun memproses upload File Materi (`file_materi`)**.

---

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru & JANGAN hapus kolom `file_materi` di tabel `classroom_attendances`!**
>    - Data absensi historis yang sudah pernah disubmit sebelumnya mungkin masih menyimpan path `file_materi` di database & storage.
>    - Biarkan kolom `file_materi` (nullable) tetap ada di database dan tetap terdaftar di `$fillable` pada model `App\Models\ClassroomAttendance`.
> 2. **JANGAN Hapus `enctype="multipart/form-data"` pada Tag `<form>`!**
>    - Meskipun upload **File Materi** dihapus, input **Screenshot Zoom (`screenshoot_zoom`)** masih berupa upload file gambar (`type="file"`). Menghapus `enctype="multipart/form-data"` akan membuat upload Screenshot Zoom selalu gagal.
> 3. **JANGAN Ubah Halaman Tampilan Riwayat / Superadmin / Participant (Backward Compatibility):**
>    - Halaman berikut **TIDAK BOLEH** diubah agar data absensi lama yang memiliki `file_materi` tetap bisa diakses dan dibersihkan dengan benar:
>      - `resources/views/admin_sesi/classrooms/show.blade.php` (hanya menampilkan badge `File Materi` jika record lama memilikinya),
>      - `resources/views/admin/classrooms/attendance_edit.blade.php` & `Admin\ClassroomScheduleController::updateAttendance()` (edit absensi milik Superadmin),
>      - `resources/views/admin/classrooms/schedule.blade.php`, `today_schedules.blade.php`, dan `admin/participants/attendances.blade.php`,
>      - `resources/views/participant/classrooms/show.blade.php` & `activity_show.blade.php`,
>      - `app/Services/MentorAttendanceExportService.php` & `ClassroomScheduleController::destroyAttendance()`.
> 4. **Validasi Backend Harus Diperketat (Jangan Hanya Sembunyikan di UI!):**
>    - Di `AdminSesi\ClassroomController::submitAttendance()`, aturan `link_materi` WAJIB diubah dari `required_without:file_materi` menjadi **`required`** (`['required', 'string', 'max:2048', 'url']`).
>    - Hapus validasi dan logic `->store('attendances/materi', 'public')` untuk `file_materi`. Pastikan saat submit, `'file_materi'` selalu disimpan sebagai `null` meskipun ada request manual yang mencoba mengirim field `file_materi`.
> 5. **Input HTML `link_materi` Harus Menggunakan `required` & Mempertahankan `old('link_materi')`:**
>    - Tambahkan atribut `required` pada `<input type="url" id="linkMateri" name="link_materi" ...>` agar browser ikut memvalidasi sebelum submit, serta pertahankan `value="{{ old('link_materi') }}"` agar input tidak hilang jika validasi field lain gagal.
> 6. **Perbarui Feature Test Eksisting:**
>    - Test lama `ClassroomScheduleAttendanceTest::test_admin_sesi_receives_notification_and_can_submit_attendance_with_either_file_or_link` sebelumnya mengharapkan submit hanya dengan `file_materi` berhasil. Test tersebut **WAJIB** diperbarui agar memverifikasi perilaku baru (form tidak menampilkan `file_materi`, `link_materi` wajib diisi, dan upload `file_materi` diabaikan/ditolak jika tanpa `link_materi`).

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Kondisi Sebelum vs Sesudah Perubahan

| Aspek | Sebelum Perubahan | Sesudah Perubahan |
| :--- | :--- | :--- |
| **Route Halaman** | `GET /admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}` | Tetap sama (`admin-sesi.classrooms.attendances.form`) |
| **Route Submit** | `POST /admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}` | Tetap sama (`admin-sesi.classrooms.attendances.submit`) |
| **Screenshot Zoom** | Input file wajib (`jpg, jpeg, png, webp`, maks 5 MB) | **Tetap sama** (wajib upload gambar) |
| **Input File Materi** | Ditampilkan (`input[name="file_materi"]`, opsional jika link diisi) | **Dihapus dari tampilan form** |
| **Input Link Materi** | Opsional jika file materi diisi (`required_without:file_materi`) | **Wajib diisi** (`required`, format URL valid, maks 2048 karakter) |
| **Penyimpanan `file_materi`** | Menyimpan file ke `storage/app/public/attendances/materi` jika ada | **Tidak memproses upload file materi**, kolom `file_materi` selalu diisi `null` |
| **Link Record Zoom** | Input URL opsional | **Tetap sama** (opsional) |

### 1.2. Aturan Validasi Backend (`AdminSesi\ClassroomController::submitAttendance`)

| Field | Rules | Pesan Error |
| :--- | :--- | :--- |
| `screenshoot_zoom` | `['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']` | `required`: *"Screenshot Zoom wajib diupload."*<br>`image`: *"Screenshot Zoom harus berupa file gambar (JPG, PNG, WEBP)."*<br>`max`: *"Ukuran Screenshot Zoom maksimal 5 MB."* |
| `link_materi` | `['required', 'string', 'max:2048', 'url']` | `required`: *"Link Materi wajib diisi."*<br>`url`: *"Link Materi harus berupa URL yang valid (misal: https://...)."* |
| `link_record_zoom` | `['nullable', 'string', 'max:2048', 'url']` | `url`: *"Link Record Zoom harus berupa URL yang valid (misal: https://...)."* |

---

## 2. Daftar File yang Akan Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `resources/views/admin_sesi/classrooms/attendance_form.blade.php` | **Edit** | Hapus input upload `file_materi`, perbarui teks panduan form, dan jadikan `link_materi` sebagai field wajib (`required`). |
| 2 | `app/Http/Controllers/AdminSesi/ClassroomController.php` | **Edit** | Perbarui validasi & logic penyimpanan di `submitAttendance()` agar `link_materi` wajib (`required`), hapus validasi/upload `file_materi`, dan simpan `'file_materi' => null`. |
| 3 | `tests/Feature/ClassroomScheduleAttendanceTest.php` | **Edit** | Perbarui test submit absensi `admin_sesi` untuk memverifikasi tampilan form tanpa `file_materi`, validasi wajib `link_materi`, validasi format URL, serta memastikan `file_materi` tidak diproses/disimpan meski dikirim manual. |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

```text
[Task 1] Controller: app/Http/Controllers/AdminSesi/ClassroomController.php (submitAttendance)
    │
    ▼
[Task 2] View: resources/views/admin_sesi/classrooms/attendance_form.blade.php (Hapus input file_materi & wajibkan link_materi)
    │
    ▼
[Checkpoint 1: php -l & php artisan view:cache]
    │
    ▼
[Task 3] Feature Test: tests/Feature/ClassroomScheduleAttendanceTest.php (Update & tambah skenario test)
    │
    ▼
[Checkpoint 2 (Final): php artisan test & Verifikasi Manual di Browser]
```

---

## 4. Langkah Implementasi Detail

### Task 1: Perbarui Validasi & Penyimpanan pada Controller `AdminSesi\ClassroomController`
- **File:** `app/Http/Controllers/AdminSesi/ClassroomController.php`
- **Catatan Import:** Tidak perlu menambah atau menghapus `use` statement apa pun.
- **Lokasi:** Method `submitAttendance(Request $request, int $classroomId, int $attendanceId)` pada baris 157–230.

**Kode Saat Ini (baris 157–230):**
```php
    /**
     * Memproses submit Form Absensi Mentor.
     * - meeting_date diambil otomatis dari record database (tidak dari input user)
     * - screenshoot_zoom wajib diupload
     * - file_materi dan link_materi wajib diisi minimal salah satu
     * - link_record_zoom opsional
     */
    public function submitAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $user = auth()->user();

        if ($user->role !== 'admin_sesi') {
            abort(403, 'Akses Ditolak. Halaman ini khusus untuk Admin Sesi.');
        }

        $classroom = Classroom::where('id', $classroomId)
            ->where('is_active', true)
            ->whereHas('mentors', fn ($q) => $q->where('users.id', $user->id))
            ->first();

        if (! $classroom) {
            abort(403, 'Anda tidak ditugaskan sebagai mentor di classroom ini atau classroom tidak aktif.');
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->where('mentor_id', $user->id)
            ->first();

        if (! $attendance) {
            abort(403, 'Jadwal absensi ini bukan ditugaskan kepada Anda.');
        }

        if ($attendance->isSubmitted()) {
            return redirect()
                ->route('admin-sesi.classrooms.show', $classroom->id)
                ->with('error', 'Absensi untuk pertemuan ini sudah pernah disubmit.');
        }

        $validated = $request->validate([
            'screenshoot_zoom' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'file_materi' => ['required_without:link_materi', 'nullable', 'file', 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip', 'max:10240'],
            'link_materi' => ['required_without:file_materi', 'nullable', 'string', 'max:2048', 'url'],
            'link_record_zoom' => ['nullable', 'string', 'max:2048', 'url'],
        ], [
            'screenshoot_zoom.required' => 'Screenshot Zoom wajib diupload.',
            'screenshoot_zoom.image' => 'Screenshot Zoom harus berupa file gambar (JPG, PNG, WEBP).',
            'screenshoot_zoom.max' => 'Ukuran Screenshot Zoom maksimal 5 MB.',
            'file_materi.required_without' => 'Wajib mengisi minimal salah satu: File Materi atau Link Materi.',
            'file_materi.mimes' => 'File Materi harus berformat PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, atau ZIP.',
            'file_materi.max' => 'Ukuran File Materi maksimal 10 MB.',
            'link_materi.required_without' => 'Wajib mengisi minimal salah satu: Link Materi atau File Materi.',
            'link_materi.url' => 'Link Materi harus berupa URL yang valid (misal: https://...).',
            'link_record_zoom.url' => 'Link Record Zoom harus berupa URL yang valid (misal: https://...).',
        ]);

        $zoomPath = $request->file('screenshoot_zoom')->store('attendances/zoom', 'public');
        $materiPath = $request->hasFile('file_materi')
            ? $request->file('file_materi')->store('attendances/materi', 'public')
            : null;

        $attendance->update([
            'screenshoot_zoom' => $zoomPath,
            'file_materi' => $materiPath,
            'link_materi' => $validated['link_materi'] ?? null,
            'link_record_zoom' => $validated['link_record_zoom'] ?? null,
            'submitted_at' => now('Asia/Jakarta'),
        ]);

        return redirect()
            ->route('admin-sesi.classrooms.show', $classroom->id)
            ->with('success', 'Absensi pertemuan tanggal '.$attendance->meeting_date->format('d M Y').' berhasil disubmit.');
    }
```

**Ubah Menjadi:**
```php
    /**
     * Memproses submit Form Absensi Mentor.
     * - meeting_date diambil otomatis dari record database (tidak dari input user)
     * - screenshoot_zoom wajib diupload
     * - link_materi wajib diisi (URL valid); upload file_materi tidak digunakan pada form mentor
     * - link_record_zoom opsional
     */
    public function submitAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $user = auth()->user();

        if ($user->role !== 'admin_sesi') {
            abort(403, 'Akses Ditolak. Halaman ini khusus untuk Admin Sesi.');
        }

        $classroom = Classroom::where('id', $classroomId)
            ->where('is_active', true)
            ->whereHas('mentors', fn ($q) => $q->where('users.id', $user->id))
            ->first();

        if (! $classroom) {
            abort(403, 'Anda tidak ditugaskan sebagai mentor di classroom ini atau classroom tidak aktif.');
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->where('mentor_id', $user->id)
            ->first();

        if (! $attendance) {
            abort(403, 'Jadwal absensi ini bukan ditugaskan kepada Anda.');
        }

        if ($attendance->isSubmitted()) {
            return redirect()
                ->route('admin-sesi.classrooms.show', $classroom->id)
                ->with('error', 'Absensi untuk pertemuan ini sudah pernah disubmit.');
        }

        $validated = $request->validate([
            'screenshoot_zoom' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'link_materi' => ['required', 'string', 'max:2048', 'url'],
            'link_record_zoom' => ['nullable', 'string', 'max:2048', 'url'],
        ], [
            'screenshoot_zoom.required' => 'Screenshot Zoom wajib diupload.',
            'screenshoot_zoom.image' => 'Screenshot Zoom harus berupa file gambar (JPG, PNG, WEBP).',
            'screenshoot_zoom.max' => 'Ukuran Screenshot Zoom maksimal 5 MB.',
            'link_materi.required' => 'Link Materi wajib diisi.',
            'link_materi.url' => 'Link Materi harus berupa URL yang valid (misal: https://...).',
            'link_record_zoom.url' => 'Link Record Zoom harus berupa URL yang valid (misal: https://...).',
        ]);

        $zoomPath = $request->file('screenshoot_zoom')->store('attendances/zoom', 'public');

        $attendance->update([
            'screenshoot_zoom' => $zoomPath,
            'file_materi' => null,
            'link_materi' => $validated['link_materi'],
            'link_record_zoom' => $validated['link_record_zoom'] ?? null,
            'submitted_at' => now('Asia/Jakarta'),
        ]);

        return redirect()
            ->route('admin-sesi.classrooms.show', $classroom->id)
            ->with('success', 'Absensi pertemuan tanggal '.$attendance->meeting_date->format('d M Y').' berhasil disubmit.');
    }
```

**Acceptance Criteria Task 1:**
- [ ] `link_materi` wajib diisi dan tervalidasi sebagai URL valid (maks 2048 karakter).
- [ ] `file_materi` tidak lagi divalidasi maupun disimpan ke storage saat mentor submit absensi; nilainya selalu `null`.
- [ ] `screenshoot_zoom` tetap wajib diupload dan `link_record_zoom` tetap opsional.

---

### Task 2: Hapus Input Upload File Materi pada View `attendance_form.blade.php`
- **File:** `resources/views/admin_sesi/classrooms/attendance_form.blade.php`
- **Lokasi:** Baris 24–95.
- **Perhatian:** Pastikan tag `<form ... enctype="multipart/form-data">` **TETAP ADA** karena `screenshoot_zoom` masih membutuhkan upload file.

**Kode Saat Ini (baris 24–95):**
```html
    <div class="glass animate-fade-in" style="padding: 32px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 6px;">Absensi Pertemuan — {{ $classroom->name }}</h3>
        <p style="color: var(--text-secondary); font-size: 0.9rem; margin-bottom: 24px;">
            Lengkapi bukti pertemuan di bawah ini. Untuk materi, Anda wajib mengisi minimal salah satu: <strong>File Materi</strong> atau <strong>Link Materi</strong>.
        </p>

        @if($attendance->isSubmitted())
            <div style="padding: 18px; border-radius: 12px; background: rgba(16, 185, 129, 0.1); border: 1px solid #86efac; color: #065f46; margin-bottom: 20px;">
                <i class="fas fa-check-circle" style="margin-right: 6px;"></i>
                Absensi pertemuan ini sudah disubmit pada <strong>{{ $attendance->submitted_at->format('d M Y, H:i') }} WIB</strong>.
            </div>
        @else
            <form action="{{ route('admin-sesi.classrooms.attendances.submit', [$classroom->id, $attendance->id]) }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="form-group">
                    <label for="meetingDate">Tanggal Pertemuan</label>
                    <input type="date"
                           id="meetingDate"
                           class="form-input"
                           value="{{ $attendance->meeting_date->format('Y-m-d') }}"
                           readonly
                           style="background: #f1f5f9; cursor: not-allowed;">
                </div>

                <div class="form-group">
                    <label for="screenshootZoom">Screenshot Zoom <span style="color: #ef4444;">*</span></label>
                    <input type="file"
                           id="screenshootZoom"
                           name="screenshoot_zoom"
                           class="form-input"
                           accept="image/jpeg,image/png,image/webp"
                           required>
                    <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Format: JPG, PNG, atau WEBP (Maksimal 5 MB).</small>
                </div>

                <div style="padding: 16px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 20px;">
                    <div style="font-weight: 600; font-size: 0.9rem; color: var(--text-primary); margin-bottom: 4px;">
                        Materi Pembelajaran <span style="color: #ef4444;">*</span>
                    </div>
                    <p style="font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 16px;">
                        Isi <strong>salah satu</strong> saja (File Materi <em>atau</em> Link Materi), atau isi keduanya.
                    </p>

                    <div class="form-group" style="margin-bottom: 16px;">
                        <label for="fileMateri">File Materi <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional jika Link Materi diisi)</span></label>
                        <input type="file"
                               id="fileMateri"
                               name="file_materi"
                               class="form-input"
                               accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip">
                        <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Format: PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, ZIP (Maksimal 10 MB).</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="linkMateri">Link Materi <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional jika File Materi diisi)</span></label>
                        <input type="url"
                               id="linkMateri"
                               name="link_materi"
                               class="form-input"
                               value="{{ old('link_materi') }}"
                               placeholder="https://drive.google.com/...">
                    </div>
                </div>
```

**Ubah Menjadi:**
```html
    <div class="glass animate-fade-in" style="padding: 32px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 6px;">Absensi Pertemuan — {{ $classroom->name }}</h3>
        <p style="color: var(--text-secondary); font-size: 0.9rem; margin-bottom: 24px;">
            Lengkapi bukti pertemuan di bawah ini dengan mengupload <strong>Screenshot Zoom</strong> dan mengisi <strong>Link Materi</strong> pembelajaran.
        </p>

        @if($attendance->isSubmitted())
            <div style="padding: 18px; border-radius: 12px; background: rgba(16, 185, 129, 0.1); border: 1px solid #86efac; color: #065f46; margin-bottom: 20px;">
                <i class="fas fa-check-circle" style="margin-right: 6px;"></i>
                Absensi pertemuan ini sudah disubmit pada <strong>{{ $attendance->submitted_at->format('d M Y, H:i') }} WIB</strong>.
            </div>
        @else
            <form action="{{ route('admin-sesi.classrooms.attendances.submit', [$classroom->id, $attendance->id]) }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="form-group">
                    <label for="meetingDate">Tanggal Pertemuan</label>
                    <input type="date"
                           id="meetingDate"
                           class="form-input"
                           value="{{ $attendance->meeting_date->format('Y-m-d') }}"
                           readonly
                           style="background: #f1f5f9; cursor: not-allowed;">
                </div>

                <div class="form-group">
                    <label for="screenshootZoom">Screenshot Zoom <span style="color: #ef4444;">*</span></label>
                    <input type="file"
                           id="screenshootZoom"
                           name="screenshoot_zoom"
                           class="form-input"
                           accept="image/jpeg,image/png,image/webp"
                           required>
                    <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Format: JPG, PNG, atau WEBP (Maksimal 5 MB).</small>
                </div>

                <div style="padding: 16px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 20px;">
                    <div style="font-weight: 600; font-size: 0.9rem; color: var(--text-primary); margin-bottom: 4px;">
                        Materi Pembelajaran <span style="color: #ef4444;">*</span>
                    </div>
                    <p style="font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 14px;">
                        Masukkan tautan (link) materi pembelajaran yang digunakan pada pertemuan ini.
                    </p>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="linkMateri">Link Materi <span style="color: #ef4444;">*</span></label>
                        <input type="url"
                               id="linkMateri"
                               name="link_materi"
                               class="form-input"
                               value="{{ old('link_materi') }}"
                               placeholder="https://drive.google.com/..."
                               required>
                        <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Format URL valid (contoh: Google Drive, Canva, Notion, atau link materi lainnya).</small>
                    </div>
                </div>
```

**Acceptance Criteria Task 2:**
- [ ] Tidak ada lagi elemen `id="fileMateri"` maupun `name="file_materi"` di `attendance_form.blade.php`.
- [ ] Input `link_materi` bertipe `url`, memiliki atribut `required`, dan tetap memakai `value="{{ old('link_materi') }}"`.
- [ ] Input `screenshoot_zoom` tetap ada (`type="file"`, `required`) dan `<form>` tetap memiliki `enctype="multipart/form-data"`.

#### Checkpoint 1 (Verifikasi Syntax PHP & Compile Blade)
Jalankan perintah berikut di terminal (atau di dalam container Docker `irt_quiz_app_dev`):
```bash
php -l app/Http/Controllers/AdminSesi/ClassroomController.php
php artisan view:clear
php artisan view:cache
php artisan view:clear
```
**Kriteria Lulus:**
- Tidak ada syntax error pada controller maupun Blade view.

---

### Task 3: Perbarui Automated Feature Test pada `ClassroomScheduleAttendanceTest`
- **File:** `tests/Feature/ClassroomScheduleAttendanceTest.php`
- **Lokasi:** Method `test_admin_sesi_receives_notification_and_can_submit_attendance_with_either_file_or_link` pada baris 172–248.
- **Perubahan:**
  1. Ganti nama test menjadi `test_admin_sesi_receives_notification_and_can_submit_attendance_with_link_materi_only` agar mencerminkan perilaku baru.
  2. Tambahkan pengecekan tampilan form (`GET /admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}`):
     - Menampilkan `name="screenshoot_zoom"` dan `name="link_materi"`.
     - **Tidak** menampilkan `name="file_materi"` maupun `id="fileMateri"`.
  3. Verifikasi submit gagal dengan error `link_materi` saat:
     - `link_materi` kosong,
     - `link_materi` bukan URL valid,
     - Request mencoba mengirim `file_materi` tanpa `link_materi` (harus ditolak & `submitted_at` tetap `null`, serta tidak ada file tersimpan di `attendances/materi`).
  4. Verifikasi submit berhasil ketika `screenshoot_zoom` + `link_materi` valid diisi (dan bila ada request manual yang menyelipkan `file_materi` bersamaan dengan `link_materi`, kolom `file_materi` tetap `null` dan tidak menyimpan file materi ke storage).

**Kode Saat Ini (baris 172–248):**
```php
    public function test_admin_sesi_receives_notification_and_can_submit_attendance_with_either_file_or_link(): void
    {
        Storage::fake('public');

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_friday' => true,
        ]);

        $today = now('Asia/Jakarta')->toDateString();

        $attendance1 = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'meeting_date' => $today,
        ]);

        // 1. Pemberitahuan muncul di dashboard admin_sesi
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertSee('Pemberitahuan Jadwal Absensi')
            ->assertSee('Kelas Intensif UTBK')
            ->assertSee('Isi Absensi');

        // 2. Mentor lain tidak bisa membuka form absensi milik primaryMentor
        $this->actingAs($this->secondMentor)
            ->get(route('admin-sesi.classrooms.attendances.form', [$this->classroom->id, $attendance1->id]))
            ->assertForbidden();

        // 3. Validasi gagal jika file_materi dan link_materi KEDUANYA kosong
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
            ])
            ->assertSessionHasErrors(['file_materi', 'link_materi']);

        // 4. Berhasil submit hanya dengan link_materi (tanpa file_materi)
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
                'link_materi' => 'https://drive.google.com/file/d/example',
                'link_record_zoom' => 'https://zoom.us/rec/example',
            ])
            ->assertRedirect(route('admin-sesi.classrooms.show', $this->classroom->id));

        $attendance1->refresh();
        $this->assertTrue($attendance1->isSubmitted());
        $this->assertNotNull($attendance1->screenshoot_zoom);
        $this->assertNull($attendance1->file_materi);
        $this->assertEquals('https://drive.google.com/file/d/example', $attendance1->link_materi);
        Storage::disk('public')->assertExists($attendance1->screenshoot_zoom);

        // 5. Setelah disubmit, pemberitahuan di dashboard hilang
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertDontSee('Pemberitahuan Jadwal Absensi');

        // 6. Berhasil submit hanya dengan file_materi (tanpa link_materi)
        $attendance2 = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'meeting_date' => Carbon::parse($today)->subDay()->toDateString(),
        ]);

        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance2->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom2.jpg'),
                'file_materi' => UploadedFile::fake()->create('materi.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('admin-sesi.classrooms.show', $this->classroom->id));

        $attendance2->refresh();
        $this->assertTrue($attendance2->isSubmitted());
        $this->assertNotNull($attendance2->file_materi);
        $this->assertNull($attendance2->link_materi);
        Storage::disk('public')->assertExists($attendance2->file_materi);
    }
```

**Ubah Menjadi:**
```php
    public function test_admin_sesi_receives_notification_and_can_submit_attendance_with_link_materi_only(): void
    {
        Storage::fake('public');

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_friday' => true,
        ]);

        $today = now('Asia/Jakarta')->toDateString();

        $attendance1 = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'meeting_date' => $today,
        ]);

        // 1. Pemberitahuan muncul di dashboard admin_sesi
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertSee('Pemberitahuan Jadwal Absensi')
            ->assertSee('Kelas Intensif UTBK')
            ->assertSee('Isi Absensi');

        // 2. Mentor lain tidak bisa membuka form absensi milik primaryMentor
        $this->actingAs($this->secondMentor)
            ->get(route('admin-sesi.classrooms.attendances.form', [$this->classroom->id, $attendance1->id]))
            ->assertForbidden();

        // 3. Halaman form absensi hanya menampilkan input link_materi (tanpa upload file_materi)
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.classrooms.attendances.form', [$this->classroom->id, $attendance1->id]))
            ->assertOk()
            ->assertSee('name="screenshoot_zoom"', false)
            ->assertSee('name="link_materi"', false)
            ->assertDontSee('name="file_materi"', false)
            ->assertDontSee('id="fileMateri"', false);

        // 4. Validasi gagal jika link_materi kosong atau bukan URL valid
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
            ])
            ->assertSessionHasErrors('link_materi');

        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
                'link_materi' => 'bukan-link-valid',
            ])
            ->assertSessionHasErrors('link_materi');

        // 5. Submit hanya mengirim file_materi tanpa link_materi harus DITOLAK
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
                'file_materi' => UploadedFile::fake()->create('materi.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('link_materi');

        $this->assertFalse($attendance1->fresh()->isSubmitted());
        $this->assertEmpty(Storage::disk('public')->files('attendances/materi'));

        // 6. Berhasil submit dengan screenshoot_zoom & link_materi (file_materi yang diselipkan tetap diabaikan)
        $this->actingAs($this->primaryMentor)
            ->post(route('admin-sesi.classrooms.attendances.submit', [$this->classroom->id, $attendance1->id]), [
                'screenshoot_zoom' => UploadedFile::fake()->image('zoom.png'),
                'file_materi' => UploadedFile::fake()->create('ignored.pdf', 100, 'application/pdf'),
                'link_materi' => 'https://drive.google.com/file/d/example',
                'link_record_zoom' => 'https://zoom.us/rec/example',
            ])
            ->assertRedirect(route('admin-sesi.classrooms.show', $this->classroom->id));

        $attendance1->refresh();
        $this->assertTrue($attendance1->isSubmitted());
        $this->assertNotNull($attendance1->screenshoot_zoom);
        $this->assertNull($attendance1->file_materi);
        $this->assertEquals('https://drive.google.com/file/d/example', $attendance1->link_materi);
        $this->assertEquals('https://zoom.us/rec/example', $attendance1->link_record_zoom);
        Storage::disk('public')->assertExists($attendance1->screenshoot_zoom);
        $this->assertEmpty(Storage::disk('public')->files('attendances/materi'));

        // 7. Setelah disubmit, pemberitahuan di dashboard hilang
        $this->actingAs($this->primaryMentor)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertDontSee('Pemberitahuan Jadwal Absensi');
    }
```

**Acceptance Criteria Task 3:**
- [ ] Test memverifikasi form absensi mentor tidak merender input `file_materi`.
- [ ] Test memverifikasi validasi gagal saat `link_materi` kosong, bukan URL, atau hanya mengirim `file_materi`.
- [ ] Test memverifikasi submit sukses hanya menyimpan `screenshoot_zoom`, `link_materi`, dan `link_record_zoom`, sementara `file_materi` tetap `null` dan tidak ada file tersimpan di `attendances/materi`.

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan seluruh test classroom terkait untuk memastikan fitur baru lulus dan tidak ada regresi pada fitur Superadmin maupun Participant:

**Jika menjalankan langsung di PHP >= 8.4 lokal:**
```bash
php artisan test tests/Feature/ClassroomScheduleAttendanceTest.php tests/Feature/ParticipantClassroomActivityTest.php tests/Feature/AdminMentorAttendanceExportTest.php tests/Feature/AdminClassroomTodaySchedulesTest.php
```

**Jika menjalankan melalui container Docker dev (`irt_quiz_app_dev`):**
*(Wajib sertakan `-e APP_ENV=testing` agar middleware CSRF tidak memblokir request POST/PUT pada test karena container dev memakai `APP_ENV=local`.)*
```bash
docker exec -e APP_ENV=testing -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync irt_quiz_app_dev php artisan test tests/Feature/ClassroomScheduleAttendanceTest.php tests/Feature/ParticipantClassroomActivityTest.php tests/Feature/AdminMentorAttendanceExportTest.php tests/Feature/AdminClassroomTodaySchedulesTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser
Login sebagai user dengan role **`admin_sesi`** yang memiliki jadwal absensi belum disubmit, lalu buka halaman `/admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}` (mis. `/admin-sesi/classrooms/17/attendances/121`):

- [ ] **Tampilan Form Absensi Mentor:**
  1. Teks panduan di bagian atas tidak lagi menyebut *File Materi*, melainkan hanya **Screenshot Zoom** dan **Link Materi**.
  2. Field **Screenshot Zoom** (`type="file"`, wajib) masih tampil normal.
  3. Di dalam kotak **Materi Pembelajaran**, **tidak ada** input upload **File Materi**; yang tampil hanya input **Link Materi** bertanda bintang merah wajib (`*`).
  4. Field **Link Record Zoom** (opsional) masih tampil normal.
- [ ] **Validasi & Submit:**
  1. Coba submit dengan **Link Materi** kosong → tertahan oleh validasi browser (`required`) dan/atau validasi server (*"Link Materi wajib diisi."*).
  2. Isi **Link Materi** dengan teks bukan URL (mis. `materi pertemuan 1`) → tertahan validasi URL (*"Link Materi harus berupa URL yang valid..."*).
  3. Upload **Screenshot Zoom** (JPG/PNG/WEBP) + isi **Link Materi** valid (mis. `https://drive.google.com/file/d/contoh`) + klik **Submit Absensi** → redirect ke halaman Detail Classroom (`/admin-sesi/classrooms/{id}`) dengan pesan sukses, dan badge **Zoom** + **Link Materi** tampil pada baris pertemuan tersebut.
- [ ] **Kompatibilitas Data Lama:**
  1. Buka halaman Detail Classroom (`/admin-sesi/classrooms/{id}`) atau halaman Superadmin (`/admin/classrooms/{id}/schedule`) yang memiliki riwayat absensi lama dengan `file_materi` → tautan download `File Materi` lama tetap tampil dan tidak error.

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Menghapus `enctype="multipart/form-data"` pada `<form>`:**
   - *Jebakan:* Karena upload file materi dihapus, programmer keliru ikut menghapus `enctype="multipart/form-data"`, akibatnya upload `screenshoot_zoom` selalu gagal validasi.
   - *Solusi:* Biarkan `enctype="multipart/form-data"` tetap terpasang di tag `<form>`.
2. **Hanya Menghapus Input di Blade Tanpa Mengubah Validasi Controller:**
   - *Jebakan:* Jika controller masih memakai `required_without:file_materi` dan `$request->hasFile('file_materi')`, maka API/endpoint masih menerima upload `file_materi` secara manual dan pesan error masih menyebut *"File Materi atau Link Materi"*.
   - *Solusi:* Ubah aturan validasi di `AdminSesi\ClassroomController::submitAttendance()` menjadi `'link_materi' => ['required', 'string', 'max:2048', 'url']`, hapus aturan & logic `file_materi`, dan set `'file_materi' => null`.
3. **Ikut Mengubah Halaman Edit Superadmin atau Menghapus Kolom `file_materi` di Database:**
   - *Jebakan:* Mengubah `Admin\ClassroomScheduleController::updateAttendance()` atau membuat migration drop column `file_materi` akan merusak data historis dan menggagalkan test eksisting (`test_superadmin_can_edit_submitted_attendance_uploads_and_links`, `ParticipantClassroomActivityTest`, `AdminMentorAttendanceExportTest`).
   - *Solusi:* Batasi perubahan hanya pada form & endpoint submit milik `admin_sesi` (`attendance_form.blade.php`, `AdminSesi\ClassroomController::submitAttendance()`, dan test terkait di `ClassroomScheduleAttendanceTest.php`).
4. **Lupa Memperbarui Test Lama di `ClassroomScheduleAttendanceTest.php`:**
   - *Jebakan:* Test lama masih menuntut `assertSessionHasErrors(['file_materi', 'link_materi'])` dan menguji submit hanya dengan `file_materi`.
   - *Solusi:* Terapkan Task 3 secara lengkap agar seluruh suite test tetap sinkron dan hijau.
