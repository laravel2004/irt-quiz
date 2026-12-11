# Rencana Implementasi: Aksi Presensi Mentor (`admin_sesi`) di Manajemen Peserta (`/admin/participants`)

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan aksi **Presensi** pada halaman `/admin/participants` khusus untuk user ber-role **`admin_sesi`**, sehingga Superadmin dapat melihat riwayat absensi mentor tersebut di **seluruh classroom** dengan filter `start_date` dan `end_date` serta urutan data **terbaru paling atas**.

> **Catatan Penting:**
> - **Tidak diperlukan migration database baru.** Data absensi mentor sudah tersimpan pada tabel `classroom_attendances` (kolom `mentor_id`, `classroom_id`, `meeting_date`, `screenshoot_zoom`, `file_materi`, `link_materi`, `link_record_zoom`, `submitted_at`).
> - Tombol **Presensi** di `/admin/participants` **HANYA** ditampilkan pada baris user dengan `$user->role === 'admin_sesi'`.
> - Filter tanggal **WAJIB** menggunakan `whereDate('meeting_date', '>=', ...)` dan `whereDate('meeting_date', '<=', ...)` agar bekerja konsisten di MySQL (production) maupun SQLite (automated test).

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (Superadmin)
1. Superadmin membuka halaman **Manajemen Peserta**: `GET /admin/participants` (`admin.participants.index`).
2. Pada kolom **AKSI**, khusus baris user dengan role **`admin_sesi`**, muncul tombol ikon **Presensi** (berwarna ungu `#7c3aed` dengan ikon `fa-clipboard-check`).
   - User dengan role `basic`, `admin`, atau `superadmin` **tidak** menampilkan tombol ini.
3. Ketika tombol **Presensi** diklik, Superadmin diarahkan ke halaman baru:
   - `GET /admin/participants/{id}/attendances` (`admin.participants.attendances`).
4. Pada halaman **Riwayat Presensi Mentor**:
   - Menampilkan info mentor (Nama, Email, No. HP, Badge `Admin Sesi`) serta ringkasan statistik pada rentang filter aktif: **Total Pertemuan**, **Sudah Absen**, dan **Belum Absen**.
   - Menyediakan form filter:
     - `start_date` (`<input type="date">`) — Tanggal Mulai (opsional).
     - `end_date` (`<input type="date">`) — Tanggal Akhir (opsional, validasi `after_or_equal:start_date`).
     - Filter tambahan opsional: `status` (`Semua`, `Sudah Absen`, `Belum Absen`) dan `classroom_id` (`Semua Classroom` atau classroom tertentu).
     - Tombol **Filter** & tombol **Reset**.
   - Menampilkan tabel daftar absensi mentor tersebut di **semua classroom**, diurutkan dari **data terbaru paling atas**:
     - `orderByDesc('meeting_date')->orderByDesc('submitted_at')->orderByDesc('id')`.
   - Dilengkapi pagination `15` baris/halaman (`withQueryString()` agar filter tanggal tetap terjaga saat berpindah halaman).
   - Setiap baris memuat: No, Tanggal Pertemuan, Nama Classroom, Status (`Sudah Absen` + waktu submit WIB / `Belum Absen`), Bukti & Materi (`Screenshot Zoom`, `File Materi`, `Link Materi`, `Record Zoom`), dan tombol Aksi cepat (`Edit Absensi` jika sudah absen, atau `Lihat Jadwal` ke halaman jadwal classroom).

### 1.2. Aturan Hak Akses & Validasi
- Route berada di dalam middleware `AdminMiddleware` + `SuperAdminMiddleware` (non-superadmin otomatis mendapat **403 Forbidden**).
- Jika `{id}` merujuk ke user yang **bukan** ber-role `admin_sesi` (misal `basic`, `admin`, atau `superadmin`), controller mengembalikan **404 Not Found**.
- Jika `end_date` lebih kecil daripada `start_date`, validasi Laravel mengembalikan error pada `end_date`.

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `routes/web.php` | Edit | Daftarkan route `GET /admin/participants/{id}/attendances` (`admin.participants.attendances`) di dalam `SuperAdminMiddleware` |
| 2 | `app/Http/Controllers/Admin/ParticipantController.php` | Edit | Tambahkan method `attendances(Request $request, int $id)` dengan filter `start_date`, `end_date`, `status`, `classroom_id`, ringkasan statistik, dan urutan terbaru paling atas |
| 3 | `resources/views/admin/participants/index.blade.php` | Edit | Tambahkan tombol ikon **Presensi** pada kolom AKSI khusus `$user->role === 'admin_sesi'` |
| 4 | `resources/views/admin/participants/attendances.blade.php` | File Baru | Halaman baru daftar riwayat presensi mentor di semua classroom beserta filter tanggal `start_date` & `end_date` |
| 5 | `tests/Feature/AdminMentorAttendanceHistoryTest.php` | File Baru | Automated Feature Test untuk hak akses, tampilan tombol khusus `admin_sesi`, daftar lintas classroom, urutan terbaru paling atas, dan filter `start_date`/`end_date` |

---

## 3. Rincian Langkah Implementasi (Step-by-Step)

### Langkah 1: Daftarkan Route di `routes/web.php`

Buka file `routes/web.php`. Cari blok `// Cetak Raport` (sekitar baris **104–112**, di dalam `SuperAdminMiddleware`):

```php
        // Cetak Raport
        Route::get('/admin/participants/{id}/report-sessions', [\App\Http\Controllers\Admin\ParticipantController::class, 'getReportSessions'])->name('admin.participants.report-sessions');
```

Tambahkan route baru untuk Presensi Mentor tepat di atas atau di bawah `report-sessions`:

```php
        // Presensi Mentor (khusus role admin_sesi)
        Route::get('/admin/participants/{id}/attendances', [\App\Http\Controllers\Admin\ParticipantController::class, 'attendances'])->name('admin.participants.attendances');
```

---

### Langkah 2: Tambahkan Method `attendances()` di `app/Http/Controllers/Admin/ParticipantController.php`

Buka `app/Http/Controllers/Admin/ParticipantController.php`:

1. Tambahkan import di bagian atas file:
```php
use App\Models\Classroom;
use App\Models\ClassroomAttendance;
```

2. Tambahkan method `attendances(Request $request, int $id)` di bagian bawah class `ParticipantController` (sebelum kurung kurawal penutup `}`):

```php
    /**
     * Menampilkan riwayat presensi mentor (role admin_sesi) di seluruh classroom
     * dengan filter start_date, end_date, status, dan classroom_id (urut terbaru paling atas).
     */
    public function attendances(Request $request, int $id)
    {
        $mentor = User::findOrFail($id);

        if ($mentor->role !== 'admin_sesi') {
            abort(404, 'Riwayat presensi hanya tersedia untuk user dengan role Admin Sesi.');
        }

        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:submitted,pending'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
        ], [
            'start_date.date' => 'Format tanggal mulai tidak valid.',
            'end_date.date' => 'Format tanggal akhir tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih kecil dari tanggal mulai.',
        ]);

        $query = ClassroomAttendance::with('classroom')
            ->where('mentor_id', $mentor->id);

        if (! empty($validated['start_date'])) {
            $query->whereDate('meeting_date', '>=', $validated['start_date']);
        }

        if (! empty($validated['end_date'])) {
            $query->whereDate('meeting_date', '<=', $validated['end_date']);
        }

        if (! empty($validated['classroom_id'])) {
            $query->where('classroom_id', (int) $validated['classroom_id']);
        }

        if (! empty($validated['status'])) {
            if ($validated['status'] === 'submitted') {
                $query->whereNotNull('submitted_at');
            } else {
                $query->whereNull('submitted_at');
            }
        }

        // Hitung ringkasan statistik sesuai filter yang aktif
        $totalCount = (clone $query)->count();
        $submittedCount = (clone $query)->whereNotNull('submitted_at')->count();
        $pendingCount = (clone $query)->whereNull('submitted_at')->count();

        // Urutkan dari data terbaru paling atas
        $attendances = $query
            ->orderByDesc('meeting_date')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Daftar classroom yang pernah memiliki presensi untuk mentor ini (untuk dropdown filter)
        $classroomIds = ClassroomAttendance::where('mentor_id', $mentor->id)
            ->distinct()
            ->pluck('classroom_id');

        $classrooms = Classroom::whereIn('id', $classroomIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.participants.attendances', compact(
            'mentor',
            'attendances',
            'classrooms',
            'totalCount',
            'submittedCount',
            'pendingCount'
        ));
    }
```

---

### Langkah 3: Tambahkan Tombol Aksi "Presensi" di `resources/views/admin/participants/index.blade.php`

Buka `resources/views/admin/participants/index.blade.php`.
Cari kolom AKSI pada baris **65–78**:

```blade
                    <td style="text-align: center;">
                        <button class="btn-icon" onclick="openReportHistoryModal({{ $user->id }})" title="History Raport" style="color: #3b82f6;">
                            <i class="fas fa-history"></i>
                        </button>
                        <button class="btn-icon" onclick="openReportModal({{ $user->id }})" title="Cetak Raport" style="color: #10b981;">
                            <i class="fas fa-file-alt"></i>
                        </button>
                        <button class="btn-icon" onclick="editParticipant({{ $user->id }})" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn-icon delete" onclick="deleteParticipant({{ $user->id }})" title="Hapus">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
```

Tambahkan tombol **Presensi** khusus `$user->role === 'admin_sesi'` tepat di awal `<td style="text-align: center;">`:

```blade
                    <td style="text-align: center;">
                        @if($user->role === 'admin_sesi')
                        <a href="{{ route('admin.participants.attendances', $user->id) }}" class="btn-icon" title="Presensi Mentor" style="color: #7c3aed;">
                            <i class="fas fa-clipboard-check"></i>
                        </a>
                        @endif
                        <button class="btn-icon" onclick="openReportHistoryModal({{ $user->id }})" title="History Raport" style="color: #3b82f6;">
                            <i class="fas fa-history"></i>
                        </button>
                        <button class="btn-icon" onclick="openReportModal({{ $user->id }})" title="Cetak Raport" style="color: #10b981;">
                            <i class="fas fa-file-alt"></i>
                        </button>
                        <button class="btn-icon" onclick="editParticipant({{ $user->id }})" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn-icon delete" onclick="deleteParticipant({{ $user->id }})" title="Hapus">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
```

*(Opsional: perlebar sedikit kolom header `AKSI` dari `width: 150px;` menjadi `width: 190px;` di baris 43 agar semua ikon muat rapi dalam satu baris.)*

---

### Langkah 4: Buat Halaman Riwayat Presensi Mentor (`resources/views/admin/participants/attendances.blade.php`)

Buat file baru `resources/views/admin/participants/attendances.blade.php`:

```blade
@extends('layouts.admin')

@section('title', 'Presensi Mentor - ' . $mentor->name)
@section('header_title', 'Riwayat Presensi Mentor')

@section('content')
<div style="margin-bottom: 20px;">
    <a href="{{ route('admin.participants.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Manajemen Peserta
    </a>
</div>

@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <ul style="margin: 0; padding-left: 18px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<!-- Info Profil Mentor & Ringkasan Statistik -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 6px;">
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $mentor->name }}</h2>
                <span class="badge" style="background: rgba(139, 92, 246, 0.12); color: #7c3aed; font-weight: 600;">
                    Admin Sesi
                </span>
            </div>
            <div style="color: var(--text-secondary); font-size: 0.9rem; display: flex; gap: 16px; flex-wrap: wrap;">
                <span><i class="fas fa-envelope" style="margin-right: 5px;"></i>{{ $mentor->email }}</span>
                @if($mentor->phone)
                    <span><i class="fas fa-phone" style="margin-right: 5px;"></i>{{ $mentor->phone }}</span>
                @endif
            </div>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px;">
        <div style="padding: 16px 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
            <div style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 4px;">Total Pertemuan</div>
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

<!-- Filter & Daftar Presensi di Semua Classroom -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="margin-bottom: 20px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Daftar Presensi di Semua Classroom</h3>
        <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">
            Diurutkan mulai dari tanggal pertemuan terbaru. Gunakan filter tanggal untuk menyaring periode tertentu.
        </p>
    </div>

    <form method="GET" action="{{ route('admin.participants.attendances', $mentor->id) }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; align-items: end; padding: 16px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 24px;">
        <div>
            <label for="start_date" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Tanggal Mulai (Start Date)</label>
            <input type="date" id="start_date" name="start_date" class="form-input" value="{{ request('start_date') }}" style="margin-bottom: 0; padding: 9px 12px;">
        </div>
        <div>
            <label for="end_date" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Tanggal Akhir (End Date)</label>
            <input type="date" id="end_date" name="end_date" class="form-input" value="{{ request('end_date') }}" style="margin-bottom: 0; padding: 9px 12px;">
        </div>
        <div>
            <label for="classroom_id" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Classroom</label>
            <select id="classroom_id" name="classroom_id" class="form-input" style="margin-bottom: 0; padding: 9px 12px;">
                <option value="">Semua Classroom</option>
                @foreach($classrooms as $cls)
                    <option value="{{ $cls->id }}" {{ (string) request('classroom_id') === (string) $cls->id ? 'selected' : '' }}>
                        {{ $cls->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Status</label>
            <select id="status" name="status" class="form-input" style="margin-bottom: 0; padding: 9px 12px;">
                <option value="">Semua Status</option>
                <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Sudah Absen</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Belum Absen</option>
            </select>
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn-primary" style="padding: 10px 18px; flex: 1;">
                <i class="fas fa-filter"></i> Filter
            </button>
            @if(request()->hasAny(['start_date', 'end_date', 'classroom_id', 'status']))
                <a href="{{ route('admin.participants.attendances', $mentor->id) }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">
                    Reset
                </a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 55px;">NO</th>
                    <th>TANGGAL PERTEMUAN</th>
                    <th>CLASSROOM</th>
                    <th>STATUS</th>
                    <th>BUKTI & MATERI</th>
                    <th style="width: 140px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendances as $attendance)
                <tr>
                    <td style="color: var(--text-secondary);">{{ $attendances->firstItem() + $loop->index }}</td>
                    <td style="font-weight: 600; white-space: nowrap;">
                        {{ $attendance->meeting_date->translatedFormat('l, d M Y') }}
                    </td>
                    <td>
                        @if($attendance->classroom)
                            <a href="{{ route('admin.classrooms.schedule.edit', $attendance->classroom->id) }}" style="font-weight: 600; color: var(--accent); text-decoration: none;">
                                {{ $attendance->classroom->name }}
                            </a>
                        @else
                            <span style="color: var(--text-secondary);">-</span>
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
                    <td style="text-align: center;">
                        @if($attendance->classroom)
                            @if($attendance->isSubmitted())
                                <a href="{{ route('admin.classrooms.attendances.edit', [$attendance->classroom_id, $attendance->id]) }}" class="btn-primary" style="padding: 6px 12px; font-size: 0.8rem; text-decoration: none;">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                            @else
                                <a href="{{ route('admin.classrooms.schedule.edit', $attendance->classroom_id) }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 6px 12px; font-size: 0.8rem; text-decoration: none;">
                                    <i class="fas fa-calendar-alt"></i> Jadwal
                                </a>
                            @endif
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                        Tidak ada data presensi yang ditemukan untuk mentor ini.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($attendances->total() > 0)
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 20px;">
            <span style="font-size: 0.84rem; color: var(--text-secondary);">
                Menampilkan {{ $attendances->firstItem() }}–{{ $attendances->lastItem() }} dari {{ number_format($attendances->total()) }} presensi
            </span>
            <div class="classroom-pagination">
                {{ $attendances->links() }}
            </div>
        </div>
    @endif
</div>

<style>
    .classroom-pagination .pagination { display: flex !important; gap: 6px !important; list-style: none !important; padding: 0 !important; margin: 0 !important; align-items: center !important; justify-content: center !important; flex-wrap: wrap !important; }
    .classroom-pagination .page-item .page-link { min-width: 36px !important; height: 36px !important; padding: 0 10px !important; display: flex !important; align-items: center !important; justify-content: center !important; background: #f8fafc !important; border: 1px solid var(--glass-border) !important; border-radius: 10px !important; color: var(--text-secondary) !important; text-decoration: none !important; font-weight: 600 !important; font-size: 0.85rem !important; }
    .classroom-pagination .page-item.active .page-link { background: var(--accent) !important; border-color: var(--accent) !important; color: #ffffff !important; }
    .classroom-pagination .page-item.disabled .page-link { opacity: 0.4 !important; cursor: not-allowed !important; }
    .classroom-pagination nav > div:first-child { display: none !important; }
    .classroom-pagination nav > div:last-child { display: flex !important; justify-content: center !important; width: 100% !important; }
</style>
@endsection
```

---

### Langkah 5: Buat Automated Feature Test (`tests/Feature/AdminMentorAttendanceHistoryTest.php`)

Buat file baru `tests/Feature/AdminMentorAttendanceHistoryTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMentorAttendanceHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor;
    protected User $otherMentor;
    protected User $basicUser;
    protected Classroom $classroomA;
    protected Classroom $classroomB;
    protected ClassroomSchedule $scheduleA;
    protected ClassroomSchedule $scheduleB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Budi']);
        $this->otherMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Lain']);
        $this->basicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Ani']);

        $this->classroomA = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
        $this->classroomB = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);

        $this->classroomA->mentors()->attach($this->mentor->id, ['is_priority' => true]);
        $this->classroomB->mentors()->attach($this->mentor->id, ['is_priority' => false]);

        $this->scheduleA = ClassroomSchedule::create([
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'is_monday' => true,
        ]);
        $this->scheduleB = ClassroomSchedule::create([
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentor->id,
            'is_wednesday' => true,
        ]);
    }

    public function test_participants_page_shows_presensi_action_only_for_admin_sesi(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('admin.participants.index'));

        $response->assertOk()
            ->assertSee(route('admin.participants.attendances', $this->mentor->id), false)
            ->assertDontSee(route('admin.participants.attendances', $this->basicUser->id), false)
            ->assertDontSee(route('admin.participants.attendances', $this->superAdmin->id), false);
    }

    public function test_only_superadmin_can_access_and_non_admin_sesi_target_returns_404(): void
    {
        $this->actingAs($this->mentor)
            ->get(route('admin.participants.attendances', $this->mentor->id))
            ->assertForbidden();

        $this->actingAs($this->basicUser)
            ->get(route('admin.participants.attendances', $this->mentor->id))
            ->assertForbidden();

        // Target user bukan admin_sesi -> 404
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', $this->basicUser->id))
            ->assertNotFound();
    }

    public function test_mentor_attendance_history_shows_all_classrooms_newest_first_and_filters_by_date_range(): void
    {
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-01',
            'link_materi' => 'https://drive.google.com/dec-01',
            'submitted_at' => '2026-12-01 10:00:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'link_materi' => 'https://drive.google.com/dec-10',
            'submitted_at' => '2026-12-10 10:00:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-20',
            'submitted_at' => null,
        ]);
        // Presensi milik mentor lain -> tidak boleh muncul
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->otherMentor->id,
            'meeting_date' => '2026-12-15',
            'submitted_at' => '2026-12-15 10:00:00',
        ]);

        // 1. Tanpa filter: tampil semua classroom milik mentor, urut terbaru paling atas (20 -> 10 -> 01)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', $this->mentor->id))
            ->assertOk()
            ->assertSee('Kelas Matematika')
            ->assertSee('Kelas Fisika')
            ->assertSeeInOrder(['20 Dec 2026', '10 Dec 2026', '01 Dec 2026'])
            ->assertDontSee('15 Dec 2026');

        // 2. Filter start_date & end_date (05 Des s/d 15 Des -> hanya 10 Des yang muncul)
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', [
                'id' => $this->mentor->id,
                'start_date' => '2026-12-05',
                'end_date' => '2026-12-15',
            ]))
            ->assertOk()
            ->assertSee('10 Dec 2026')
            ->assertDontSee('01 Dec 2026')
            ->assertDontSee('20 Dec 2026');

        // 3. Validasi gagal jika end_date < start_date
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', [
                'id' => $this->mentor->id,
                'start_date' => '2026-12-15',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('end_date');
    }
}
```

Jalankan pengujian:
```bash
php artisan test --filter=AdminMentorAttendanceHistoryTest
php artisan test
```

---

## 4. Checklist Verifikasi Manual (QA Acceptance Criteria)

1. [ ] **Tombol Presensi di `/admin/participants`:**
   - Login sebagai **Superadmin** $\rightarrow$ buka `/admin/participants`.
   - Pastikan ikon **Presensi** (clipboard ungu) **hanya** muncul pada baris user dengan role **`Admin Sesi`**, dan tidak muncul pada `Basic`, `Admin`, maupun `Superadmin`.
2. [ ] **Halaman Presensi Mentor (`/admin/participants/{id}/attendances`):**
   - Klik ikon Presensi pada salah satu `Admin Sesi`.
   - Pastikan tampil daftar absensi mentor tersebut dari **semua classroom**, dengan tanggal pertemuan **terbaru di urutan paling atas**.
3. [ ] **Filter `start_date` & `end_date`:**
   - Isi `start_date` dan `end_date`, klik **Filter** $\rightarrow$ pastikan daftar absensi dan kartu ringkasan (`Total Pertemuan`, `Sudah Absen`, `Belum Absen`) otomatis menyesuaikan rentang tanggal tersebut.
   - Uji `end_date < start_date` $\rightarrow$ muncul pesan error validasi.
   - Klik **Reset** $\rightarrow$ seluruh riwayat presensi kembali tampil.
4. [ ] **Automated Test:**
   - `php artisan test --filter=AdminMentorAttendanceHistoryTest` $\rightarrow$ semua **PASS**.
   - `php artisan test` $\rightarrow$ seluruh test suite project **PASS**.
