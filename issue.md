# Rencana Implementasi: Aksi "Lihat Jadwal" (Jadwal Absensi Hari Ini Semua Classroom) di `/admin/classrooms`

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan aksi **Lihat Jadwal** di samping tombol **Tambah Classroom** pada halaman `/admin/classrooms`.

Halaman baru tersebut menampilkan **seluruh jadwal absensi di semua classroom untuk hari ini (WIB)**, serta memungkinkan **Superadmin** melakukan **Edit** dan **Delete** terhadap setiap jadwal absensi tersebut.

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru.** Data jadwal absensi harian sudah tersimpan pada tabel `classroom_attendances` (`id`, `schedule_id`, `classroom_id`, `mentor_id`, `meeting_date`, `screenshoot_zoom`, `file_materi`, `link_materi`, `link_record_zoom`, `submitted_at`).
> 2. **URUTAN ROUTE SANGAT KRITIS!** Di `routes/web.php`, terdapat route dinamis `Route::get('/admin/classrooms/{id}', ...)`. Route statis `GET /admin/classrooms/today-schedules` **WAJIB** diletakkan **DI ATAS** route `/admin/classrooms/{id}` agar kata `today-schedules` tidak tertangkap sebagai parameter `{id}`.
> 3. **Timezone Hari Ini:** Seluruh fitur jadwal classroom di project ini menggunakan timezone **`Asia/Jakarta` (WIB)** (`now('Asia/Jakarta')->toDateString()`). Jangan gunakan `now()` tanpa timezone.
> 4. **Kompatibilitas MySQL & SQLite (Test):** Filter dan pengecekan tanggal **WAJIB** menggunakan `whereDate('meeting_date', ...)` — jangan pakai `where('meeting_date', ...)` atau `Rule::unique` langsung pada kolom `meeting_date`, karena SQLite menyimpan cast `date` sebagai `YYYY-MM-DD 00:00:00`.
> 5. **Aturan Bisnis Edit (2 Kondisi):**
>    - Jika status **Belum Absen** (`submitted_at === null`): tombol **Edit** membuka **Modal Edit** untuk mengganti **Mentor Bertugas** (hanya mentor yang terdaftar di `classroom_mentor` kelas tersebut) dan/atau mengubah **Tanggal Pertemuan (`meeting_date`)**.
>    - Jika status **Sudah Absen** (`submitted_at !== null`): mentor sudah terkunci (aturan sistem existing). Tombol **Edit** mengarahkan ke halaman Edit Absensi existing (`admin.classrooms.attendances.edit`) dengan parameter `?redirect_to=today_schedules` agar bisa mengedit bukti upload & link, lalu setelah disimpan kembali ke halaman **Jadwal Absensi Hari Ini**.
> 6. **Aturan Bisnis Delete:** Superadmin dapat menghapus jadwal absensi (baik **Belum Absen** maupun **Sudah Absen**). Jika jadwal sudah memiliki file upload (`screenshoot_zoom` atau `file_materi`), file tersebut **WAJIB** ikut dihapus dari `Storage::disk('public')` agar tidak meninggalkan file sampah.

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (Superadmin)
1. Superadmin membuka halaman **Manajemen Classroom**: `GET /admin/classrooms` (`admin.classrooms.index`).
2. Di pojok kanan atas card **Daftar Classroom**, tepat di samping tombol **Tambah Classroom**, terdapat tombol baru **Lihat Jadwal** (warna teal `#0d9488`, ikon `fa-calendar-day`).
3. Ketika tombol **Lihat Jadwal** diklik, Superadmin diarahkan ke halaman baru:
   - `GET /admin/classrooms/today-schedules` (`admin.classrooms.today-schedules.index`).
4. Pada halaman **Jadwal Absensi Hari Ini**:
   - Menampilkan tombol **Kembali ke Daftar Classroom** dan informasi tanggal hari ini (WIB).
   - Menampilkan **3 kartu ringkasan** hari ini (di semua classroom):
     - **Total Jadwal Hari Ini**
     - **Sudah Absen**
     - **Belum Absen**
   - Menyediakan form filter ringan:
     - `search`: pencarian berdasarkan nama classroom atau nama mentor (case-insensitive).
     - `status`: `Semua Status`, `Belum Absen` (`pending`), `Sudah Absen` (`submitted`).
     - Tombol **Filter** dan tombol **Reset**.
   - Menampilkan tabel seluruh jadwal absensi hari ini (`meeting_date = hari ini WIB`) lintas semua classroom dengan pagination `15` baris/halaman (`withQueryString()`).
   - Urutan data: baris **Belum Absen** ditampilkan lebih dulu, lalu **Sudah Absen**, diurutkan berdasarkan `classroom_id` dan `id`.
   - Setiap baris menampilkan kolom: `NO`, `CLASSROOM`, `MENTOR BERTUGAS`, `STATUS`, `BUKTI & MATERI`, dan `AKSI` (**Edit** & **Hapus**).
5. **Aksi Edit:**
   - Pada baris **Belum Absen**: klik tombol ikon **Edit** $\rightarrow$ muncul **Modal Edit Jadwal Absensi** $\rightarrow$ Superadmin dapat mengubah **Mentor Bertugas** dan **Tanggal Pertemuan** $\rightarrow$ klik **Simpan Perubahan** $\rightarrow$ request `PATCH /admin/classrooms/{classroomId}/attendances/{attendanceId}/pending` $\rightarrow$ tampil toast sukses dan halaman refresh.
   - Pada baris **Sudah Absen**: klik tombol ikon **Edit** $\rightarrow$ diarahkan ke `GET /admin/classrooms/{classroomId}/attendances/{attendanceId}/edit?redirect_to=today_schedules` $\rightarrow$ Superadmin mengedit upload/link absensi $\rightarrow$ setelah klik **Simpan Perubahan**, diarahkan kembali ke `/admin/classrooms/today-schedules` dengan pesan flash sukses.
6. **Aksi Delete (Hapus):**
   - Pada **semua** baris (baik Belum Absen maupun Sudah Absen): klik tombol ikon **Hapus** $\rightarrow$ muncul dialog konfirmasi (`customConfirm`) $\rightarrow$ jika dikonfirmasi, kirim `DELETE /admin/classrooms/{classroomId}/attendances/{attendanceId}` $\rightarrow$ record dan file terkait (jika ada) dihapus permanen $\rightarrow$ tampil toast sukses dan halaman refresh agar kartu ringkasan ikut diperbarui.

### 1.2. Aturan Hak Akses & Validasi
- Semua route berada di dalam middleware `AdminMiddleware` + `SuperAdminMiddleware`. Role non-superadmin (`admin_sesi`, `admin`, `basic`) otomatis mendapat **403 Forbidden**.
- Validasi Edit Pending (`updatePendingAttendance`):
  - Hanya berlaku jika `! $attendance->isSubmitted()` (jika sudah disubmit $\rightarrow$ `422 Unprocessable Entity`).
  - `mentor_id`: boleh `null` (jika classroom belum punya mentor), jika diisi wajib merupakan `user_id` yang terdaftar di tabel `classroom_mentor` untuk `classroom_id` tersebut.
  - `meeting_date`: wajib format `Y-m-d`. Tidak boleh bentrok dengan jadwal absensi lain pada `schedule_id` yang sama di tanggal tujuan (cek memakai `whereDate`, bukan `Rule::unique`, agar aman di SQLite & MySQL).
- Sidebar menu **Classroom** di `resources/views/layouts/admin.blade.php` sudah menggunakan `request()->routeIs('admin.classrooms.*')`, sehingga dengan penamaan route `admin.classrooms.today-schedules.index`, menu sidebar **Classroom** otomatis aktif tanpa perlu mengubah file layout.

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `routes/web.php` | Edit | Daftarkan route `todaySchedules`, `updatePendingAttendance`, dan `destroyAttendance` di dalam grup `SuperAdminMiddleware` |
| 2 | `app/Http/Controllers/Admin/ClassroomScheduleController.php` | Edit | Tambahkan method `todaySchedules()`, `updatePendingAttendance()`, `destroyAttendance()`, serta dukung parameter opsional `redirect_to` pada `editAttendance()` & `updateAttendance()` |
| 3 | `resources/views/admin/classrooms/index.blade.php` | Edit | Tambahkan tombol aksi **Lihat Jadwal** di samping tombol **Tambah Classroom** |
| 4 | `resources/views/admin/classrooms/today_schedules.blade.php` | File Baru | Halaman daftar jadwal absensi hari ini semua classroom lengkap dengan kartu ringkasan, filter, modal edit, dan konfirmasi hapus |
| 5 | `resources/views/admin/classrooms/attendance_edit.blade.php` | Edit | Dukung `redirect_to=today_schedules` pada tombol Kembali, Batal, dan hidden input form |
| 6 | `tests/Feature/AdminClassroomTodaySchedulesTest.php` | File Baru | Automated Feature Test untuk tombol, hak akses, tampilan jadwal hari ini, filter, edit (pending & submitted), dan delete (termasuk hapus file storage) |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

Kerjakan tahapan secara berurutan dari atas ke bawah agar setiap langkah langsung bisa diuji tanpa error:

```text
Task 1: Daftarkan Route (routes/web.php)
   │
   ▼
Task 2: Logic Controller (ClassroomScheduleController.php)
   │
   ├──▶ Task 3: Tombol "Lihat Jadwal" di /admin/classrooms (index.blade.php)
   │
   ├──▶ Task 4: Halaman Baru Jadwal Hari Ini + Modal Edit & Delete (today_schedules.blade.php)
   │
   └──▶ Task 5: Dukungan redirect_to pada Edit Absensi Existing (attendance_edit.blade.php)
           │
           ▼
Checkpoint 1: Verifikasi UI & Manual Flow
           │
           ▼
Task 6: Automated Feature Test (AdminClassroomTodaySchedulesTest.php)
           │
           ▼
Checkpoint 2: Jalankan Seluruh Test Suite (php artisan test)
```

---

## 4. Rincian Langkah Implementasi (Step-by-Step)

### Task 1: Daftarkan Route di `routes/web.php`

**Dependencies:** None | **Scope:** XS (1 file)

Buka file `routes/web.php`.

1. Cari blok `// Modul Classroom` (sekitar baris **117–126**):
```php
        // Modul Classroom
        Route::get('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'index'])->name('admin.classrooms.index');
        Route::get('/admin/classrooms/create', [\App\Http\Controllers\Admin\ClassroomController::class, 'create'])->name('admin.classrooms.create');
        Route::get('/admin/classrooms/users/search', [\App\Http\Controllers\Admin\ClassroomController::class, 'searchUsers'])->name('admin.classrooms.users.search');
        Route::post('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'store'])->name('admin.classrooms.store');
        Route::get('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'show'])->name('admin.classrooms.show');
```

Tambahkan route `today-schedules` **TEPAT DI ATAS** `Route::post('/admin/classrooms', ...)` / `Route::get('/admin/classrooms/{id}', ...)`:

```php
        // Modul Classroom
        Route::get('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'index'])->name('admin.classrooms.index');
        Route::get('/admin/classrooms/create', [\App\Http\Controllers\Admin\ClassroomController::class, 'create'])->name('admin.classrooms.create');
        Route::get('/admin/classrooms/users/search', [\App\Http\Controllers\Admin\ClassroomController::class, 'searchUsers'])->name('admin.classrooms.users.search');
        Route::get('/admin/classrooms/today-schedules', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'todaySchedules'])->name('admin.classrooms.today-schedules.index');
        Route::post('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'store'])->name('admin.classrooms.store');
        Route::get('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'show'])->name('admin.classrooms.show');
```

2. Selanjutnya cari blok `// Jadwal & Absensi Mentor Classroom (Superadmin)` (sekitar baris **135–142**):
```php
        // Jadwal & Absensi Mentor Classroom (Superadmin)
        Route::get('/admin/classrooms/{id}/schedule', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'edit'])->name('admin.classrooms.schedule.edit');
        Route::put('/admin/classrooms/{id}/schedule', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'update'])->name('admin.classrooms.schedule.update');
        Route::post('/admin/classrooms/{id}/schedule/generate-today', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'generateToday'])->name('admin.classrooms.schedule.generate-today');
        Route::patch('/admin/classrooms/{classroomId}/attendances/{attendanceId}/mentor', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'updateAttendanceMentor'])->name('admin.classrooms.attendances.update-mentor');
        Route::get('/admin/classrooms/{classroomId}/attendances/{attendanceId}/edit', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'editAttendance'])->name('admin.classrooms.attendances.edit');
        Route::put('/admin/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'updateAttendance'])->name('admin.classrooms.attendances.update');
```

Tambahkan 2 route baru (Edit Pending & Delete) di bagian bawah blok tersebut:
```php
        Route::patch('/admin/classrooms/{classroomId}/attendances/{attendanceId}/pending', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'updatePendingAttendance'])->name('admin.classrooms.attendances.update-pending');
        Route::delete('/admin/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'destroyAttendance'])->name('admin.classrooms.attendances.destroy');
```

**Acceptance Criteria Task 1:**
- [ ] Route `admin.classrooms.today-schedules.index` berada di atas `/admin/classrooms/{id}`.
- [ ] Ketiga route baru berada di dalam `SuperAdminMiddleware`.
- [ ] Perintah `php artisan route:list --path=admin/classrooms` menampilkan ketiga route tanpa error.

---

### Task 2: Tambahkan & Perbarui Method di `app/Http/Controllers/Admin/ClassroomScheduleController.php`

**Dependencies:** Task 1 | **Scope:** S (1 file)

Buka `app/Http/Controllers/Admin/ClassroomScheduleController.php`. Tidak perlu menambah `use` import baru karena `Classroom`, `ClassroomAttendance`, `Request`, `Storage`, `Validator`, dan `Rule` sudah di-import.

#### 2.1. Tambahkan 3 method baru di dalam class `ClassroomScheduleController`

Tambahkan method `todaySchedules()`, `updatePendingAttendance()`, dan `destroyAttendance()` (bisa diletakkan di bagian atas sebelum `edit()` atau di bagian bawah sebelum tanda tutup `}`):

```php
    /**
     * Menampilkan seluruh jadwal absensi di semua classroom untuk hari ini (WIB).
     */
    public function todaySchedules(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,submitted'],
        ]);

        $today = now('Asia/Jakarta');
        $todayDate = $today->toDateString();

        // Statistik keseluruhan hari ini (semua classroom)
        $statsQuery = ClassroomAttendance::whereDate('meeting_date', $todayDate);
        $totalCount = (clone $statsQuery)->count();
        $submittedCount = (clone $statsQuery)->whereNotNull('submitted_at')->count();
        $pendingCount = (clone $statsQuery)->whereNull('submitted_at')->count();

        // Query daftar jadwal hari ini dengan relasi classroom, daftar mentor kelas, dan mentor bertugas
        $query = ClassroomAttendance::with(['classroom.mentors', 'mentor'])
            ->whereDate('meeting_date', $todayDate);

        if (! empty($validated['search'])) {
            $search = strtolower(trim($validated['search']));
            $query->where(function ($q) use ($search) {
                $q->whereHas('classroom', function ($cq) use ($search) {
                    $cq->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%']);
                })->orWhereHas('mentor', function ($mq) use ($search) {
                    $mq->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%']);
                });
            });
        }

        if (! empty($validated['status'])) {
            if ($validated['status'] === 'submitted') {
                $query->whereNotNull('submitted_at');
            } else {
                $query->whereNull('submitted_at');
            }
        }

        // Prioritaskan Belum Absen di atas, lalu urut berdasarkan classroom_id dan id
        $attendances = $query
            ->orderByRaw('CASE WHEN submitted_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('classroom_id')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.classrooms.today_schedules', compact(
            'today',
            'attendances',
            'totalCount',
            'submittedCount',
            'pendingCount'
        ));
    }

    /**
     * Mengedit jadwal absensi yang BELUM disubmit (ubah mentor bertugas & tanggal pertemuan).
     */
    public function updatePendingAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            return $this->errorResponse('Data jadwal absensi tidak ditemukan.', 404);
        }

        if ($attendance->isSubmitted()) {
            return $this->errorResponse('Jadwal absensi sudah disubmit. Gunakan halaman Edit Absensi untuk mengubah bukti & materi.', 422);
        }

        $validator = Validator::make($request->all(), [
            'mentor_id' => [
                'nullable',
                'integer',
                Rule::exists('classroom_mentor', 'user_id')->where(fn ($q) => $q->where('classroom_id', $classroom->id)),
            ],
            'meeting_date' => ['required', 'date_format:Y-m-d'],
        ], [
            'mentor_id.exists' => 'Mentor harus merupakan mentor yang terdaftar di classroom ini.',
            'meeting_date.required' => 'Tanggal pertemuan wajib diisi.',
            'meeting_date.date_format' => 'Format tanggal pertemuan harus YYYY-MM-DD.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $targetDate = $request->input('meeting_date');

        // Cek duplikasi tanggal untuk schedule_id yang sama (menggunakan whereDate agar konsisten di MySQL & SQLite)
        $duplicateExists = ClassroomAttendance::where('schedule_id', $attendance->schedule_id)
            ->whereDate('meeting_date', $targetDate)
            ->where('id', '!=', $attendance->id)
            ->exists();

        if ($duplicateExists) {
            return $this->errorResponse('Sudah terdapat jadwal absensi untuk classroom ini pada tanggal tersebut.', 422);
        }

        $attendance->update([
            'mentor_id' => $request->filled('mentor_id') ? (int) $request->input('mentor_id') : null,
            'meeting_date' => $targetDate,
        ]);

        return $this->successResponse(
            $attendance->fresh(['mentor', 'classroom']),
            'Jadwal absensi berhasil diperbarui.'
        );
    }

    /**
     * Menghapus jadwal absensi (baik belum absen maupun sudah absen) beserta file upload terkait jika ada.
     */
    public function destroyAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            if ($request->ajax() || $request->wantsJson()) {
                return $this->errorResponse('Classroom tidak ditemukan.', 404);
            }

            return redirect()->route('admin.classrooms.today-schedules.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            if ($request->ajax() || $request->wantsJson()) {
                return $this->errorResponse('Data jadwal absensi tidak ditemukan.', 404);
            }

            return redirect()->route('admin.classrooms.today-schedules.index')->with('error', 'Data jadwal absensi tidak ditemukan.');
        }

        // Bersihkan file di storage public agar tidak meninggalkan file yatim
        if ($attendance->screenshoot_zoom) {
            Storage::disk('public')->delete($attendance->screenshoot_zoom);
        }
        if ($attendance->file_materi) {
            Storage::disk('public')->delete($attendance->file_materi);
        }

        $attendance->delete();

        if ($request->ajax() || $request->wantsJson()) {
            return $this->successResponse(null, 'Jadwal absensi berhasil dihapus.');
        }

        return back()->with('success', 'Jadwal absensi berhasil dihapus.');
    }
```

#### 2.2. Dukung opsional `redirect_to=today_schedules` pada `editAttendance()` dan `updateAttendance()`

Perubahan ini bersifat **100% backward-compatible** (tidak mengubah perilaku lama jika `redirect_to` tidak dikirim).

1. Pada method `editAttendance()` (sekitar baris **192–217**):
   - Ubah signature menjadi `public function editAttendance(Request $request, int $classroomId, int $attendanceId)`
   - Tambahkan penentuan `$redirectTo` sebelum `return view(...)`:
```php
    public function editAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $redirectTo = $request->query('redirect_to') === 'today_schedules' ? 'today_schedules' : 'schedule';
        $fallbackRoute = $redirectTo === 'today_schedules'
            ? route('admin.classrooms.today-schedules.index')
            : route('admin.classrooms.schedule.edit', $classroom->id);

        $attendance = ClassroomAttendance::with('mentor')
            ->where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            return redirect($fallbackRoute)
                ->with('error', 'Data absensi pertemuan tidak ditemukan.');
        }

        if (! $attendance->isSubmitted()) {
            return redirect($fallbackRoute)
                ->with('error', 'Absensi ini belum disubmit oleh mentor sehingga belum dapat diedit.');
        }

        return view('admin.classrooms.attendance_edit', compact('classroom', 'attendance', 'redirectTo'));
    }
```

2. Pada method `updateAttendance()` (sekitar baris **297–302**), ubah bagian `return redirect(...)` di akhir method menjadi:
```php
        $attendance->update($updateData);

        $redirectUrl = $request->input('redirect_to') === 'today_schedules'
            ? route('admin.classrooms.today-schedules.index')
            : route('admin.classrooms.schedule.edit', $classroom->id);

        return redirect($redirectUrl)
            ->with('success', 'Data absensi pertemuan tanggal '.$attendance->meeting_date->format('d M Y').' berhasil diperbarui.');
```

**Acceptance Criteria Task 2:**
- [ ] `todaySchedules()` hanya mengambil record dengan `meeting_date` hari ini (`Asia/Jakarta`) dari seluruh classroom.
- [ ] `updatePendingAttendance()` memvalidasi mentor terdaftar di classroom tersebut, menolak jadwal yang sudah disubmit (`422`), dan menolak tanggal duplikat pada schedule yang sama (`422`).
- [ ] `destroyAttendance()` menghapus record di DB sekaligus file `screenshoot_zoom` dan `file_materi` di `Storage::disk('public')` jika ada.
- [ ] `updateAttendance()` tetap redirect ke `admin.classrooms.schedule.edit` jika `redirect_to` tidak dikirim, dan ke `admin.classrooms.today-schedules.index` jika `redirect_to=today_schedules`.

---

### Task 3: Tambahkan Tombol Aksi "Lihat Jadwal" di `resources/views/admin/classrooms/index.blade.php`

**Dependencies:** Task 1 | **Scope:** XS (1 file)

Buka `resources/views/admin/classrooms/index.blade.php`.
Cari tombol **Tambah Classroom** pada baris **32–35**:

```blade
            <a href="{{ route('admin.classrooms.create') }}" class="btn-primary" style="flex-shrink: 0; text-decoration: none;">
                <i class="fas fa-plus"></i> Tambah Classroom
            </a>
        </div>
```

Tambahkan tombol **Lihat Jadwal** tepat di sampingnya (di sebelah kiri tombol Tambah Classroom):

```blade
            <a href="{{ route('admin.classrooms.today-schedules.index') }}" class="btn-primary" style="flex-shrink: 0; text-decoration: none; background: #0d9488;">
                <i class="fas fa-calendar-day"></i> Lihat Jadwal
            </a>

            <a href="{{ route('admin.classrooms.create') }}" class="btn-primary" style="flex-shrink: 0; text-decoration: none;">
                <i class="fas fa-plus"></i> Tambah Classroom
            </a>
        </div>
```

**Acceptance Criteria Task 3:**
- [ ] Pada `/admin/classrooms`, tombol **Lihat Jadwal** tampil rapi tepat di samping tombol **Tambah Classroom**.
- [ ] Mengklik **Lihat Jadwal** membuka `/admin/classrooms/today-schedules`.

---

### Task 4: Buat Halaman Baru `resources/views/admin/classrooms/today_schedules.blade.php`

**Dependencies:** Task 1, Task 2 | **Scope:** M (1 file baru)

Buat file baru `resources/views/admin/classrooms/today_schedules.blade.php` dengan kode lengkap berikut:

> **Catatan Keamanan JS:** Data untuk modal edit dikirim melalui array PHP `@json($attendanceMap)` (bukan string concatenation di `onclick="..."`), sehingga aman dari bug tanda petik tunggal/ganda maupun XSS apabila nama classroom atau nama mentor mengandung karakter khusus.

```blade
@extends('layouts.admin')

@section('title', 'Jadwal Absensi Hari Ini')
@section('header_title', 'Jadwal Absensi Hari Ini')

@section('content')
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>

    <span class="badge" style="background: rgba(13, 148, 136, 0.12); color: #0f766e; padding: 8px 14px; font-size: 0.88rem; font-weight: 600;">
        <i class="fas fa-calendar-day" style="margin-right: 6px;"></i>
        {{ $today->translatedFormat('l, d M Y') }} (WIB)
    </span>
</div>

@if(session('success'))
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(16, 185, 129, 0.1); border-left: 4px solid #10b981; color: #065f46;">
        <i class="fas fa-check-circle" style="margin-right: 8px;"></i> {{ session('success') }}
    </div>
@endif

@if(session('error'))
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i> {{ session('error') }}
    </div>
@endif

<!-- Kartu Ringkasan Hari Ini -->
<div class="glass animate-fade-in" style="padding: 24px; margin-bottom: 24px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px;">
        <div style="padding: 16px 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
            <div style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 4px;">Total Jadwal Hari Ini</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: var(--text-primary);">{{ number_format($totalCount) }}</div>
        </div>
        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.25);">
            <div style="font-size: 0.8rem; color: #047857; margin-bottom: 4px;">Sudah Absen</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #059669;">{{ number_format($submittedCount) }}</div>
        </div>
        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.25);">
            <div style="font-size: 0.8rem; color: #b45309; margin-bottom: 4px;">Belum Absen</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #d97706;">{{ number_format($pendingCount) }}</div>
        </div>
    </div>
</div>

<!-- Daftar Jadwal Absensi Hari Ini di Semua Classroom -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; gap: 16px; flex-wrap: wrap;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Semua Jadwal Absensi Hari Ini</h3>
            <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">
                Menampilkan seluruh jadwal absensi lintas classroom untuk tanggal <strong>{{ $today->format('d M Y') }}</strong>. Superadmin dapat mengedit atau menghapus jadwal.
            </p>
        </div>

        <form method="GET" action="{{ route('admin.classrooms.today-schedules.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
            <div style="position: relative; width: 230px;">
                <i class="fas fa-search" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" name="search" class="form-input" placeholder="Cari classroom / mentor..." value="{{ request('search') }}" style="padding-left: 40px; margin-bottom: 0;">
            </div>
            <select name="status" class="form-input" style="width: 160px; margin-bottom: 0;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Belum Absen</option>
                <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Sudah Absen</option>
            </select>
            <button type="submit" class="btn-primary" style="padding: 10px 14px;">
                <i class="fas fa-filter"></i> Filter
            </button>
            @if(request()->hasAny(['search', 'status']) && (request('search') || request('status')))
                <a href="{{ route('admin.classrooms.today-schedules.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 55px;">NO</th>
                    <th>CLASSROOM</th>
                    <th>MENTOR BERTUGAS</th>
                    <th>STATUS</th>
                    <th>BUKTI & MATERI</th>
                    <th style="width: 130px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendances as $attendance)
                <tr id="attendance-row-{{ $attendance->id }}">
                    <td style="color: var(--text-secondary);">{{ $attendances->firstItem() + $loop->index }}</td>
                    <td>
                        @if($attendance->classroom)
                            <a href="{{ route('admin.classrooms.schedule.edit', $attendance->classroom->id) }}" style="font-weight: 600; color: var(--accent); text-decoration: none;">
                                {{ $attendance->classroom->name }}
                            </a>
                            @if(! $attendance->classroom->is_active)
                                <span class="badge" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; font-size: 0.72rem; margin-left: 6px;">Nonaktif</span>
                            @endif
                        @else
                            <span style="color: var(--text-secondary);">-</span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->mentor)
                            <div style="font-weight: 600;">{{ $attendance->mentor->name }}</div>
                            <div style="font-size: 0.78rem; color: var(--text-secondary);">{{ $attendance->mentor->email }}</div>
                        @else
                            <span style="color: #b45309; font-size: 0.84rem; font-style: italic;">Belum ditentukan</span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->isSubmitted())
                            <span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; font-weight: 600;">
                                <i class="fas fa-check-circle"></i> Sudah Absen
                            </span>
                            <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 4px;">
                                {{ $attendance->submitted_at->format('d M Y, H:i') }} WIB
                            </div>
                        @else
                            <span class="badge" style="background: rgba(245, 158, 11, 0.14); color: #b45309; font-weight: 600;">
                                <i class="fas fa-clock"></i> Belum Absen
                            </span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->isSubmitted())
                            <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                                @if($attendance->screenshoot_zoom)
                                    <a href="{{ asset('storage/' . $attendance->screenshoot_zoom) }}" target="_blank" class="badge" style="background: #eff6ff; color: #1d4ed8; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-image"></i> Zoom
                                    </a>
                                @endif
                                @if($attendance->file_materi)
                                    <a href="{{ asset('storage/' . $attendance->file_materi) }}" target="_blank" class="badge" style="background: #f0fdf4; color: #15803d; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-file-download"></i> File Materi
                                    </a>
                                @endif
                                @if($attendance->link_materi)
                                    <a href="{{ $attendance->link_materi }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #f5f3ff; color: #6d28d9; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-link"></i> Link Materi
                                    </a>
                                @endif
                                @if($attendance->link_record_zoom)
                                    <a href="{{ $attendance->link_record_zoom }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #fef2f2; color: #b91c1c; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-video"></i> Record
                                    </a>
                                @endif
                            </div>
                        @else
                            <span style="color: var(--text-secondary); font-size: 0.84rem;">-</span>
                        @endif
                    </td>
                    <td style="text-align: center; white-space: nowrap;">
                        @if($attendance->isSubmitted())
                            <a href="{{ route('admin.classrooms.attendances.edit', [$attendance->classroom_id, $attendance->id, 'redirect_to' => 'today_schedules']) }}"
                               class="btn-icon"
                               title="Edit Bukti & Materi Absensi"
                               style="color: #2563eb;">
                                <i class="fas fa-edit"></i>
                            </a>
                        @else
                            <button type="button"
                                    class="btn-icon"
                                    onclick="openEditAttendanceModal({{ $attendance->id }})"
                                    title="Edit Mentor / Tanggal Jadwal"
                                    style="color: #2563eb;">
                                <i class="fas fa-edit"></i>
                            </button>
                        @endif

                        <button type="button"
                                class="btn-icon delete"
                                onclick="deleteAttendance({{ $attendance->id }})"
                                title="Hapus Jadwal Absensi">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-secondary);">
                        Tidak ada jadwal absensi untuk hari ini ({{ $today->format('d M Y') }}).
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($attendances->total() > 0)
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 20px;">
            <span style="font-size: 0.84rem; color: var(--text-secondary);">
                Menampilkan {{ $attendances->firstItem() }}–{{ $attendances->lastItem() }} dari {{ number_format($attendances->total()) }} jadwal hari ini
            </span>
            <div class="classroom-pagination">
                {{ $attendances->links() }}
            </div>
        </div>
    @endif
</div>

<!-- Modal Edit Jadwal Absensi (untuk status Belum Absen) -->
<div class="modal-overlay" id="editAttendanceModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 520px; width: 92%; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <div>
                <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Edit Jadwal Absensi</h3>
                <p id="editModalClassroomName" style="color: var(--text-secondary); font-size: 0.86rem; margin: 4px 0 0 0;"></p>
            </div>
            <button type="button" class="btn-icon" onclick="closeEditAttendanceModal()" title="Tutup">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="editAttendanceForm" onsubmit="submitEditAttendance(event)">
            <input type="hidden" id="editAttendanceId">

            <div class="form-group">
                <label for="editMeetingDate">Tanggal Pertemuan</label>
                <input type="date" id="editMeetingDate" name="meeting_date" class="form-input" required>
                <small style="color: var(--text-secondary); display: block; margin-top: 4px;">
                    Jika tanggal diubah ke selain hari ini, jadwal akan berpindah dari daftar hari ini ke tanggal tujuan.
                </small>
            </div>

            <div class="form-group">
                <label for="editMentorId">Mentor Bertugas</label>
                <select id="editMentorId" name="mentor_id" class="form-input">
                    <option value="">-- Belum ditentukan --</option>
                </select>
                <small id="editMentorEmptyHint" style="color: #b45309; display: none; margin-top: 4px;">
                    <i class="fas fa-info-circle"></i> Belum ada mentor yang terdaftar pada classroom ini.
                </small>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 24px;">
                <button type="button" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border);" onclick="closeEditAttendanceModal()">
                    Batal
                </button>
                <button type="submit" id="saveEditAttendanceBtn" class="btn-primary">
                    <i class="fas fa-save"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

@php
    $attendanceMap = [];
    foreach ($attendances as $item) {
        $mentors = $item->classroom
            ? $item->classroom->mentors->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
                'is_priority' => (bool) ($m->pivot->is_priority ?? false),
            ])->values()->all()
            : [];

        $attendanceMap[$item->id] = [
            'id' => $item->id,
            'classroom_id' => $item->classroom_id,
            'classroom_name' => $item->classroom->name ?? '-',
            'mentor_id' => $item->mentor_id,
            'meeting_date' => $item->meeting_date->format('Y-m-d'),
            'is_submitted' => $item->isSubmitted(),
            'mentors' => $mentors,
            'update_url' => route('admin.classrooms.attendances.update-pending', [$item->classroom_id, $item->id]),
            'delete_url' => route('admin.classrooms.attendances.destroy', [$item->classroom_id, $item->id]),
        ];
    }
@endphp

<style>
    .classroom-pagination .pagination { display: flex !important; gap: 6px !important; list-style: none !important; padding: 0 !important; margin: 0 !important; align-items: center !important; justify-content: center !important; flex-wrap: wrap !important; }
    .classroom-pagination .page-item .page-link { min-width: 36px !important; height: 36px !important; padding: 0 10px !important; display: flex !important; align-items: center !important; justify-content: center !important; background: #f8fafc !important; border: 1px solid var(--glass-border) !important; border-radius: 10px !important; color: var(--text-secondary) !important; text-decoration: none !important; font-weight: 600 !important; font-size: 0.85rem !important; }
    .classroom-pagination .page-item.active .page-link { background: var(--accent) !important; border-color: var(--accent) !important; color: #ffffff !important; }
    .classroom-pagination .page-item.disabled .page-link { opacity: 0.4 !important; cursor: not-allowed !important; }
    .classroom-pagination nav > div:first-child { display: none !important; }
    .classroom-pagination nav > div:last-child { display: flex !important; justify-content: center !important; width: 100% !important; }
</style>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const attendanceMap = @json($attendanceMap);

    function extractErrorMessage(data, fallback) {
        if (data && data.data && typeof data.data === 'object') {
            const firstFieldErrors = Object.values(data.data)[0];
            if (Array.isArray(firstFieldErrors) && firstFieldErrors.length > 0) {
                return firstFieldErrors[0];
            }
        }
        return (data && data.message) ? data.message : fallback;
    }

    function openEditAttendanceModal(attendanceId) {
        const item = attendanceMap[attendanceId];
        if (!item || item.is_submitted) return;

        document.getElementById('editAttendanceId').value = item.id;
        document.getElementById('editModalClassroomName').innerText = item.classroom_name;
        document.getElementById('editMeetingDate').value = item.meeting_date;

        const mentorSelect = document.getElementById('editMentorId');
        mentorSelect.innerHTML = '<option value="">-- Belum ditentukan --</option>';

        item.mentors.forEach(mentor => {
            const opt = document.createElement('option');
            opt.value = mentor.id;
            opt.textContent = `${mentor.name} (${mentor.email})${mentor.is_priority ? ' ★ Utama' : ''}`;
            if (Number(item.mentor_id) === Number(mentor.id)) {
                opt.selected = true;
            }
            mentorSelect.appendChild(opt);
        });

        const emptyHint = document.getElementById('editMentorEmptyHint');
        emptyHint.style.display = item.mentors.length === 0 ? 'block' : 'none';

        document.getElementById('editAttendanceModal').classList.add('active');
    }

    function closeEditAttendanceModal() {
        document.getElementById('editAttendanceModal').classList.remove('active');
    }

    function submitEditAttendance(event) {
        event.preventDefault();

        const attendanceId = document.getElementById('editAttendanceId').value;
        const item = attendanceMap[attendanceId];
        if (!item) return;

        const saveBtn = document.getElementById('saveEditAttendanceBtn');
        saveBtn.disabled = true;

        const mentorVal = document.getElementById('editMentorId').value;
        const payload = {
            mentor_id: mentorVal === '' ? null : Number(mentorVal),
            meeting_date: document.getElementById('editMeetingDate').value
        };

        fetch(item.update_url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            saveBtn.disabled = false;
            if (data.status === 'success') {
                closeEditAttendanceModal();
                showToast(data.message || 'Jadwal absensi berhasil diperbarui.');
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(extractErrorMessage(data, 'Gagal memperbarui jadwal absensi.'), 'error');
            }
        })
        .catch(() => {
            saveBtn.disabled = false;
            showToast('Terjadi kesalahan saat memperbarui jadwal absensi.', 'error');
        });
    }

    function deleteAttendance(attendanceId) {
        const item = attendanceMap[attendanceId];
        if (!item) return;

        const confirmText = item.is_submitted
            ? `Hapus jadwal absensi untuk "${item.classroom_name}"? Data absensi beserta file screenshot/materi yang sudah diupload akan ikut terhapus permanen.`
            : `Hapus jadwal absensi hari ini untuk "${item.classroom_name}"?`;

        customConfirm(confirmText, function() {
            fetch(item.delete_url, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message || 'Jadwal absensi berhasil dihapus.');
                    setTimeout(() => location.reload(), 400);
                } else {
                    showToast(extractErrorMessage(data, 'Gagal menghapus jadwal absensi.'), 'error');
                }
            })
            .catch(() => showToast('Terjadi kesalahan saat menghapus jadwal absensi.', 'error'));
        });
    }

    // Tutup modal jika klik di luar kotak modal
    document.getElementById('editAttendanceModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeEditAttendanceModal();
        }
    });
</script>
@endpush
```

**Acceptance Criteria Task 4:**
- [ ] Halaman `/admin/classrooms/today-schedules` tampil rapi mengikuti tema `layouts.admin`.
- [ ] Kartu ringkasan menampilkan Total, Sudah Absen, dan Belum Absen untuk hari ini (WIB).
- [ ] Filter `search` dan `status` berjalan dan tetap terjaga saat pagination.
- [ ] Tombol **Edit** membuka modal (untuk `Belum Absen`) atau halaman edit absensi (untuk `Sudah Absen`).
- [ ] Tombol **Hapus** memunculkan `customConfirm` lalu menghapus jadwal via AJAX dan memperbarui halaman.

---

### Task 5: Dukung `redirect_to=today_schedules` di `resources/views/admin/classrooms/attendance_edit.blade.php`

**Dependencies:** Task 2 | **Scope:** XS (1 file)

Buka `resources/views/admin/classrooms/attendance_edit.blade.php`.

1. Di bagian atas `@section('content')` (sekitar baris **6–12**), ganti link tombol **Kembali** menjadi dinamis:
```blade
@section('content')
@php
    $isFromTodaySchedules = ($redirectTo ?? request('redirect_to')) === 'today_schedules';
    $backUrl = $isFromTodaySchedules
        ? route('admin.classrooms.today-schedules.index')
        : route('admin.classrooms.schedule.edit', $classroom->id);
    $backLabel = $isFromTodaySchedules
        ? 'Kembali ke Jadwal Absensi Hari Ini'
        : 'Kembali ke Jadwal & Absensi';
@endphp
<div style="max-width: 820px; margin: 0 auto;">
    <div style="margin-bottom: 20px;">
        <a href="{{ $backUrl }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> {{ $backLabel }}
        </a>
    </div>
```

2. Di dalam `<form action="{{ route('admin.classrooms.attendances.update', ...) }}" ...>` (sekitar baris **49–52**), tambahkan `<input type="hidden" name="redirect_to" ...>` tepat di bawah `@method('PUT')`:
```blade
        <form action="{{ route('admin.classrooms.attendances.update', [$classroom->id, $attendance->id]) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <input type="hidden" name="redirect_to" value="{{ $isFromTodaySchedules ? 'today_schedules' : 'schedule' }}">
```

3. Pada tombol **Batal** di bagian bawah form (sekitar baris **125**), ubah `href` agar memakai `{{ $backUrl }}`:
```blade
                <a href="{{ $backUrl }}" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-secondary); text-decoration: none;">
                    Batal
                </a>
```

**Acceptance Criteria Task 5:**
- [ ] Mengedit absensi `Sudah Absen` dari `/admin/classrooms/today-schedules` menampilkan tombol `Kembali ke Jadwal Absensi Hari Ini` dan setelah klik **Simpan Perubahan** kembali ke `/admin/classrooms/today-schedules`.
- [ ] Mengedit absensi dari halaman schedule classroom (`/admin/classrooms/{id}/schedule`) tetap bekerja seperti sebelumnya tanpa perubahan alur.

---

### Checkpoint 1: Pemeriksaan Awal (Sebelum Menulis Test)
- [ ] Cek syntax PHP tidak ada error: `php -l routes/web.php` dan `php -l app/Http/Controllers/Admin/ClassroomScheduleController.php`
- [ ] Cek route terdaftar benar: `php artisan route:list --path=admin/classrooms`
- [ ] Pastikan `admin.classrooms.today-schedules.index` muncul **di atas** `admin.classrooms.show` pada `route:list`

---

### Task 6: Buat Automated Feature Test (`tests/Feature/AdminClassroomTodaySchedulesTest.php`)

**Dependencies:** Task 1–5 | **Scope:** S (1 file baru)

Buat file baru `tests/Feature/AdminClassroomTodaySchedulesTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminClassroomTodaySchedulesTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentorA;
    protected User $mentorB;
    protected User $outsideMentor;
    protected User $basicUser;
    protected Classroom $classroomA;
    protected Classroom $classroomB;
    protected ClassroomSchedule $scheduleA;
    protected ClassroomSchedule $scheduleB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentorA = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Andi']);
        $this->mentorB = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Budi']);
        $this->outsideMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Luar']);
        $this->basicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Citra']);

        $this->classroomA = Classroom::create(['name' => 'Kelas Matematika Intensif', 'is_active' => true]);
        $this->classroomB = Classroom::create(['name' => 'Kelas Fisika Dasar', 'is_active' => true]);

        $this->classroomA->mentors()->attach([
            $this->mentorA->id => ['is_priority' => true],
            $this->mentorB->id => ['is_priority' => false],
        ]);
        $this->classroomB->mentors()->attach([
            $this->mentorB->id => ['is_priority' => true],
        ]);

        $this->scheduleA = ClassroomSchedule::create([
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'is_monday' => true,
        ]);
        $this->scheduleB = ClassroomSchedule::create([
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentorB->id,
            'is_monday' => true,
        ]);
    }

    public function test_classrooms_index_shows_lihat_jadwal_button(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('Lihat Jadwal')
            ->assertSee(route('admin.classrooms.today-schedules.index'), false);
    }

    public function test_only_superadmin_can_access_today_schedules_and_actions(): void
    {
        $today = now('Asia/Jakarta')->toDateString();

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $today,
        ]);

        foreach ([$this->mentorA, $this->basicUser] as $nonSuperAdmin) {
            $this->actingAs($nonSuperAdmin)
                ->get(route('admin.classrooms.today-schedules.index'))
                ->assertForbidden();

            $this->actingAs($nonSuperAdmin)
                ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                    'mentor_id' => $this->mentorB->id,
                    'meeting_date' => $today,
                ])
                ->assertForbidden();

            $this->actingAs($nonSuperAdmin)
                ->deleteJson(route('admin.classrooms.attendances.destroy', [$this->classroomA->id, $attendance->id]))
                ->assertForbidden();
        }
    }

    public function test_today_schedules_shows_only_today_attendances_across_all_classrooms_and_supports_filters(): void
    {
        $today = now('Asia/Jakarta');
        $todayDate = $today->toDateString();
        $yesterdayDate = $today->copy()->subDay()->toDateString();
        $tomorrowDate = $today->copy()->addDay()->toDateString();

        // Jadwal hari ini di Classroom A (Belum Absen)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
            'submitted_at' => null,
        ]);

        // Jadwal hari ini di Classroom B (Sudah Absen)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentorB->id,
            'meeting_date' => $todayDate,
            'link_materi' => 'https://drive.google.com/fisika-today',
            'submitted_at' => $today,
        ]);

        // Jadwal kemarin & besok di Classroom C -> TIDAK boleh tampil
        $classroomC = Classroom::create(['name' => 'Kelas Kimia Kemarin', 'is_active' => true]);
        $scheduleC = ClassroomSchedule::create([
            'classroom_id' => $classroomC->id,
            'mentor_id' => $this->mentorA->id,
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $scheduleC->id,
            'classroom_id' => $classroomC->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $yesterdayDate,
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $scheduleC->id,
            'classroom_id' => $classroomC->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $tomorrowDate,
        ]);

        // 1. Tanpa filter: tampil Classroom A & B, tidak tampil Classroom C
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index'))
            ->assertOk()
            ->assertSee('Kelas Matematika Intensif')
            ->assertSee('Kelas Fisika Dasar')
            ->assertDontSee('Kelas Kimia Kemarin');

        // 2. Filter status = pending -> hanya Classroom A
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Kelas Matematika Intensif')
            ->assertDontSee('Kelas Fisika Dasar');

        // 3. Filter status = submitted -> hanya Classroom B
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index', ['status' => 'submitted']))
            ->assertOk()
            ->assertSee('Kelas Fisika Dasar')
            ->assertDontSee('Kelas Matematika Intensif');

        // 4. Filter search nama classroom
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.today-schedules.index', ['search' => 'fisika']))
            ->assertOk()
            ->assertSee('Kelas Fisika Dasar')
            ->assertDontSee('Kelas Matematika Intensif');
    }

    public function test_superadmin_can_edit_pending_attendance_and_validates_mentor_and_duplicate_date(): void
    {
        $today = now('Asia/Jakarta');
        $todayDate = $today->toDateString();
        $tomorrowDate = $today->copy()->addDay()->toDateString();
        $nextWeekDate = $today->copy()->addDays(7)->toDateString();

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
        ]);

        // Jadwal lain di tanggal besok pada schedule yang sama (untuk uji duplikasi tanggal)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $tomorrowDate,
        ]);

        // 1. Tolak mentor yang tidak terdaftar di classroom A
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->outsideMentor->id,
                'meeting_date' => $todayDate,
            ])
            ->assertStatus(422);

        // 2. Tolak tanggal duplikat pada schedule yang sama
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->mentorB->id,
                'meeting_date' => $tomorrowDate,
            ])
            ->assertStatus(422);

        // 3. Berhasil update mentor & tanggal pertemuan yang valid
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->mentorB->id,
                'meeting_date' => $nextWeekDate,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $attendance->refresh();
        $this->assertEquals($this->mentorB->id, $attendance->mentor_id);
        $this->assertEquals($nextWeekDate, $attendance->meeting_date->toDateString());

        // 4. Jika sudah disubmit, endpoint edit pending harus ditolak (422)
        $attendance->update(['submitted_at' => now()]);
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-pending', [$this->classroomA->id, $attendance->id]), [
                'mentor_id' => $this->mentorA->id,
                'meeting_date' => $nextWeekDate,
            ])
            ->assertStatus(422);
    }

    public function test_superadmin_edit_submitted_attendance_from_today_schedules_redirects_back(): void
    {
        $todayDate = now('Asia/Jakarta')->toDateString();

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
            'link_materi' => 'https://drive.google.com/lama',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.edit', [$this->classroomA->id, $attendance->id, 'redirect_to' => 'today_schedules']))
            ->assertOk()
            ->assertSee('Kembali ke Jadwal Absensi Hari Ini');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.attendances.update', [$this->classroomA->id, $attendance->id]), [
                'redirect_to' => 'today_schedules',
                'link_materi' => 'https://drive.google.com/baru',
            ])
            ->assertRedirect(route('admin.classrooms.today-schedules.index'));

        $this->assertEquals('https://drive.google.com/baru', $attendance->fresh()->link_materi);
    }

    public function test_superadmin_can_delete_pending_and_submitted_attendance_with_storage_cleanup(): void
    {
        Storage::fake('public');

        $todayDate = now('Asia/Jakarta')->toDateString();

        // 1. Hapus jadwal yang Belum Absen
        $pending = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentorA->id,
            'meeting_date' => $todayDate,
            'submitted_at' => null,
        ]);

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$this->classroomA->id, $pending->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('classroom_attendances', ['id' => $pending->id]);

        // 2. Hapus jadwal yang Sudah Absen beserta file upload di storage public
        $zoomPath = UploadedFile::fake()->image('zoom.png')->store('attendances/zoom', 'public');
        $materiPath = UploadedFile::fake()->create('materi.pdf', 100, 'application/pdf')->store('attendances/materi', 'public');

        $submitted = ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentorB->id,
            'meeting_date' => $todayDate,
            'screenshoot_zoom' => $zoomPath,
            'file_materi' => $materiPath,
            'link_materi' => 'https://drive.google.com/materi',
            'submitted_at' => now(),
        ]);

        Storage::disk('public')->assertExists($zoomPath);
        Storage::disk('public')->assertExists($materiPath);

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$this->classroomB->id, $submitted->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('classroom_attendances', ['id' => $submitted->id]);
        Storage::disk('public')->assertMissing($zoomPath);
        Storage::disk('public')->assertMissing($materiPath);
    }
}
```

Jalankan pengujian:
```bash
php artisan test --filter=AdminClassroomTodaySchedulesTest
php artisan test --filter=ClassroomScheduleAttendanceTest
php artisan test
```

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
- [ ] `php artisan test --filter=AdminClassroomTodaySchedulesTest` $\rightarrow$ **SEMUA PASS**
- [ ] `php artisan test --filter=ClassroomScheduleAttendanceTest` $\rightarrow$ **SEMUA PASS** (tidak ada regresi pada fitur jadwal classroom existing)
- [ ] `php artisan test` $\rightarrow$ seluruh test suite project **PASS**

### 5.2. Verifikasi Manual di Browser
1. [ ] **Tombol Lihat Jadwal di `/admin/classrooms`:**
   - Login sebagai **Superadmin** $\rightarrow$ buka `http://localhost:8000/admin/classrooms`.
   - Pastikan tombol **Lihat Jadwal** muncul rapi tepat di samping tombol **Tambah Classroom**.
2. [ ] **Halaman Jadwal Absensi Hari Ini (`/admin/classrooms/today-schedules`):**
   - Klik **Lihat Jadwal**.
   - Pastikan tampil seluruh jadwal absensi **hari ini (WIB)** dari **semua classroom** (jadwal kemarin/besok tidak muncul).
   - Cek 3 kartu ringkasan (`Total Jadwal Hari Ini`, `Sudah Absen`, `Belum Absen`) sesuai dengan data.
   - Coba filter pencarian nama classroom/mentor dan filter status (`Belum Absen` / `Sudah Absen`), lalu klik **Reset**.
3. [ ] **Edit Jadwal (Status Belum Absen):**
   - Klik ikon **Edit** pada baris yang statusnya **Belum Absen**.
   - Pastikan modal terbuka menampilkan nama classroom, tanggal pertemuan, dan daftar mentor milik classroom tersebut.
   - Ubah mentor bertugas dan klik **Simpan Perubahan** $\rightarrow$ tampil toast sukses dan mentor di tabel berubah.
   - Coba ubah tanggal pertemuan ke tanggal lain $\rightarrow$ jadwal tersimpan dan berpindah dari daftar hari ini.
4. [ ] **Edit Jadwal (Status Sudah Absen):**
   - Klik ikon **Edit** pada baris yang statusnya **Sudah Absen**.
   - Pastikan diarahkan ke halaman Edit Upload Absensi dengan tombol `Kembali ke Jadwal Absensi Hari Ini`.
   - Ubah salah satu field (misal `Link Materi` atau `Link Record Zoom`), klik **Simpan Perubahan** $\rightarrow$ otomatis kembali ke `/admin/classrooms/today-schedules` dengan banner pesan sukses.
5. [ ] **Delete Jadwal (Belum Absen & Sudah Absen):**
   - Klik ikon **Hapus** pada salah satu baris $\rightarrow$ muncul dialog konfirmasi.
   - Klik **Ya, Hapus** $\rightarrow$ tampil toast sukses, baris hilang dari tabel, dan angka pada kartu ringkasan berkurang.
6. [ ] **Hak Akses:**
   - Login sebagai `admin_sesi` atau `basic` $\rightarrow$ akses `http://localhost:8000/admin/classrooms/today-schedules` $\rightarrow$ harus ditolak (`403 Forbidden`).

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

| Risiko | Dampak | Cara Menghindari |
| :--- | :--- | :--- |
| Meletakkan route `/admin/classrooms/today-schedules` di bawah `/admin/classrooms/{id}` | Tinggi (halaman 404/error karena masuk ke `ClassroomController@show`) | Pastikan baris route `today-schedules` ada **di atas** `/admin/classrooms/{id}` di `routes/web.php` |
| Memakai `where('meeting_date', $today)` atau `Rule::unique` untuk cek tanggal | Tinggi (test SQLite gagal / hasil tidak konsisten dengan MySQL) | Selalu gunakan `whereDate('meeting_date', $dateString)` |
| Tidak menghapus file `screenshoot_zoom` / `file_materi` saat delete | Sedang (file menumpuk di `storage/app/public/attendances`) | Panggil `Storage::disk('public')->delete(...)` sebelum `$attendance->delete()` |
| Memasukkan nama classroom langsung ke `onclick="openEdit('{{ $name }}')"` | Sedang (JS error jika nama kelas punya tanda kutip, rawan XSS) | Gunakan objek JS `@json($attendanceMap)` dan kirim hanya integer `$attendance->id` ke fungsi `onclick` |
| Menghapus behavior redirect default di `updateAttendance()` | Sedang (memecahkan test existing `ClassroomScheduleAttendanceTest`) | Jadikan `redirect_to` opsional; default tetap ke `admin.classrooms.schedule.edit` |
