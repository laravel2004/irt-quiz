# Rencana Implementasi: Penambahan Tombol Search (`Cari`) pada Seluruh Form Pencarian di Semua Halaman

Dokumen ini disusun sebagai panduan spesifikasi teknis dan langkah implementasi terperinci bagi **Junior Programmer** atau **Model AI yang lebih hemat (Budget AI)** untuk menambahkan tombol **Search (`<button type="submit">`)** pada **seluruh form pencarian (`<form method="GET">`)** di seluruh halaman aplikasi (Panel Superadmin, Admin Sesi / Mentor, dan Dashboard Peserta).

Saat ini, mayoritas halaman pencarian di aplikasi hanya menyediakan kotak `<input type="text">` tanpa tombol submit sehingga pengguna (terutama di HP/mobile atau pengguna awam) harus menebak untuk menekan tombol **Enter** atau menunggu debounce. Dengan perubahan ini:
- Seluruh **12 form pencarian** di **11 file Blade** yang belum memiliki tombol submit akan dilengkapi tombol **`Cari`** (`<button type="submit">`) dengan ikon `<i class="fas fa-search"></i>` yang seragam, responsif, dan berada sebelum tombol **Reset**.
- Teks placeholder yang sebelumnya bertuliskan `(tekan enter)` diperbarui menjadi lebih bersih (tombol Enter di keyboard tetap berfungsi secara native HTML form).
- Tidak ada perubahan database, migration, controller, maupun route — murni perubahan tampilan Blade + 1 file Feature Test otomatis untuk memverifikasi keberadaan tombol submit pada seluruh halaman.

---

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak perlu migration database, tidak perlu edit Controller, dan tidak perlu menambah Route baru.**
>    - Semua `<form method="GET">` sudah mengarah ke route dan parameter query yang tepat (`search`, `mentor_search`, `student_search`).
> 2. **JANGAN Mengubah Input Pencarian Live JS / AJAX Non-Form (Bukan `<form method="GET">`):**
>    - Beberapa halaman memiliki kotak pencarian **realtime client-side / AJAX** tanpa `<form>` sendiri (atau berada **di dalam** `<form>` Create/Edit utama).
>    - **DILARANG KERAS** menambahkan `<button type="submit">` pada `resources/views/admin/classrooms/_form.blade.php` (`#mentorSearchInput`, `#studentSearchInput`, `#selectedStudentsFilterInput`), karena input tersebut berada di dalam `<form id="classroomForm">` (Create/Edit Classroom) sehingga tombol `type="submit"` akan memicu submit form classroom!
>    - Lihat **Bagian 1.2** untuk daftar lengkap input non-form yang sengaja tidak diubah.
> 3. **Pertahankan Seluruh `id`, `name`, `action`, `onchange`, dan Hidden Input Eksisting:**
>    - Jangan mengubah atribut `id="searchInput"`, `id="enrolledMentorSearchForm"`, `id="enrolledStudentSearchForm"`, `id="mentorStudentSearchForm"`, atau hidden input filter (`student_search`, `mentor_search`, `student_page`, `mentor_page`) karena dipakai oleh JavaScript dan automated test eksisting.
> 4. **Urutan Elemen di Dalam Form Search:**
>    - Letakkan tombol **`Cari`** (`<button type="submit">`) tepat **setelah** input pencarian / dropdown filter dan **sebelum** tombol `Reset` (konsisten dengan `today_schedules.blade.php` dan `participants/attendances.blade.php`).
> 5. **Perhatikan Lebar Form (`width` / `max-width`) pada `participants/index.blade.php` dan `sessions/index.blade.php`:**
>    - Kedua file tersebut sebelumnya memasang `width: 300px` / `max-width: 400px` yang terlalu sempit jika ditambah tombol **Cari** + **Reset**. Ikuti persis penyesuaian CSS inline pada Task 3 dan Task 8 agar layout tidak penyok atau tumpang tindih.

---

## 1. Hasil Audit Lengkap Seluruh Form Pencarian di Semua Halaman

### 1.1. Daftar Form Search (`<form method="GET">`) — Total 13 Form di 12 Halaman

| No | Role / Area | File Blade | Route / URL | Parameter Search | Status Saat Ini | Aksi |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | Superadmin | `resources/views/admin/classrooms/index.blade.php` | `/admin/classrooms` (`admin.classrooms.index`) | `search` | ❌ Belum ada tombol Search | **Task 1** — Tambah tombol `Cari` |
| 2a | Superadmin | `resources/views/admin/classrooms/show.blade.php` (Section Mentor) | `/admin/classrooms/{id}` (`admin.classrooms.show`) | `mentor_search` | ❌ Belum ada tombol Search | **Task 2a** — Tambah tombol `Cari` |
| 2b | Superadmin | `resources/views/admin/classrooms/show.blade.php` (Section Siswa) | `/admin/classrooms/{id}` (`admin.classrooms.show`) | `student_search` | ❌ Belum ada tombol Search | **Task 2b** — Tambah tombol `Cari` |
| 3 | Superadmin | `resources/views/admin/participants/index.blade.php` | `/admin/participants` (`admin.participants.index`) | `search` | ❌ Belum ada tombol Search | **Task 3** — Tambah tombol `Cari` + rapikan lebar form |
| 4 | Superadmin | `resources/views/admin/questions/index.blade.php` | `/admin/questions` (`admin.questions.index`) | `search` | ❌ Belum ada tombol Search | **Task 4** — Tambah tombol `Cari` |
| 5 | Superadmin | `resources/views/admin/quiz_logs/index.blade.php` | `/admin/quiz-logs` (`admin.quiz-logs.index`) | `search` | ❌ Belum ada tombol Search | **Task 5** — Tambah tombol `Cari` |
| 6 | Superadmin | `resources/views/admin/quizzes/index.blade.php` | `/admin/quizzes` (`admin.quizzes.index`) | `search` | ❌ Belum ada tombol Search | **Task 6** — Tambah tombol `Cari` |
| 7 | Superadmin | `resources/views/admin/quizzes/import.blade.php` | `/admin/quizzes/import/bank-soal` (`admin.quizzes.import-view`) | `search` | ❌ Belum ada tombol Search | **Task 7** — Tambah tombol `Cari` |
| 8 | Admin / Superadmin | `resources/views/admin/sessions/index.blade.php` | `/admin/sessions` (`admin.sessions.index`) | `search` | ❌ Belum ada tombol Search | **Task 8** — Tambah tombol `Cari` + rapikan `max-width` |
| 9 | Admin Sesi | `resources/views/admin_sesi/classrooms/index.blade.php` | `/admin-sesi/classrooms` (`admin-sesi.classrooms.index`) | `search` | ❌ Belum ada tombol Search | **Task 9** — Tambah tombol `Cari` |
| 10 | Admin Sesi | `resources/views/admin_sesi/classrooms/show.blade.php` | `/admin-sesi/classrooms/{id}` (`admin-sesi.classrooms.show`) | `student_search` | ❌ Belum ada tombol Search | **Task 10** — Tambah tombol `Cari` |
| 11 | Peserta | `resources/views/participant/classrooms/index.blade.php` | `/dashboard/classrooms` (`participant.classrooms.index`) | `search` | ❌ Belum ada tombol Search | **Task 11** — Tambah tombol `Cari` |
| 12 | Peserta | `resources/views/participant/exams/index.blade.php` | `/dashboard/exams` (`participant.exams.index`) | `search` | ❌ Belum ada tombol Search | **Task 12** — Tambah tombol `Cari` |
| 13 | Superadmin | `resources/views/admin/classrooms/today_schedules.blade.php` | `/admin/classrooms/today-schedules` | `search` | ✅ Sudah punya `<button type="submit">` (`Filter`) | Tidak perlu diubah |

### 1.2. Daftar Input Pencarian Non-Form (Realtime JS / AJAX — **TIDAK PERLU DIUBAH**)

Input berikut sudah diaudit dan **sengaja tidak ditambahkan tombol submit** karena bukan `<form method="GET">` (langsung memfilter DOM/AJAX saat mengetik):
1. `resources/views/admin/categories/show.blade.php` (`#searchInput` — filter tabel client-side via JS `addEventListener('input')`).
2. `resources/views/admin/classrooms/_form.blade.php` (`#mentorSearchInput`, `#studentSearchInput`, `#selectedStudentsFilterInput` — AJAX live search di dalam `<form>` Create/Edit Classroom).
3. `resources/views/admin/classrooms/show.blade.php` (`#detailMentorSearchInput`, `#detailStudentSearchInput` — AJAX live search di dalam panel inline Tambah Mentor / Tambah Siswa).
4. `resources/views/admin/participants/index.blade.php` (`#bulkSearchParticipant` — filter live JS di dalam modal Bulk Raport).
5. `resources/views/admin/sessions/show.blade.php` (`#participantSearch`, `#userSearchInput`, `#irtSearch` — filter live JS di tabel detail sesi & modal).

---

## 2. Daftar File yang Akan Dimodifikasi & Dibuat

| No | File | Jenis Perubahan | Ringkasan Perubahan |
| :--- | :--- | :--- | :--- |
| 1 | `resources/views/admin/classrooms/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`) di form pencarian classroom. |
| 2 | `resources/views/admin/classrooms/show.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`) pada `#enrolledMentorSearchForm` dan `#enrolledStudentSearchForm`. |
| 3 | `resources/views/admin/participants/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`), rapikan lebar form, hapus teks `(tekan enter)`. |
| 4 | `resources/views/admin/questions/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`), hapus teks `(tekan enter)`. |
| 5 | `resources/views/admin/quiz_logs/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`) di form filter & pencarian log quiz. |
| 6 | `resources/views/admin/quizzes/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`), hapus teks `(tekan enter)`. |
| 7 | `resources/views/admin/quizzes/import.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`), hapus teks `(tekan enter)`. |
| 8 | `resources/views/admin/sessions/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`), perlebar container agar tidak sempit, hapus teks `(tekan enter)`. |
| 9 | `resources/views/admin_sesi/classrooms/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`) di form pencarian classroom mentor. |
| 10 | `resources/views/admin_sesi/classrooms/show.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`) di `#mentorStudentSearchForm`. |
| 11 | `resources/views/participant/classrooms/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`) di form pencarian classroom peserta. |
| 12 | `resources/views/participant/exams/index.blade.php` | **Edit** | Tambah `<button type="submit">` (`Cari`) di form pencarian ujian peserta. |
| 13 | `tests/Feature/SearchFormButtonTest.php` | **File Baru** | Automated test yang memverifikasi seluruh 12 form pencarian pada 11 halaman tersebut memiliki `<button type="submit">` di dalam tag `<form method="GET">`. |

---

## 3. Peta Urutan Pengerjaan

```text
[Batch 1: Halaman Admin Classroom & Peserta]
  ├── Task 1: resources/views/admin/classrooms/index.blade.php
  ├── Task 2: resources/views/admin/classrooms/show.blade.php (2 form)
  └── Task 3: resources/views/admin/participants/index.blade.php
    │
    ▼
[Batch 2: Halaman Bank Soal, Quiz, & Sesi Ujian]
  ├── Task 4: resources/views/admin/questions/index.blade.php
  ├── Task 5: resources/views/admin/quiz_logs/index.blade.php
  ├── Task 6: resources/views/admin/quizzes/index.blade.php
  ├── Task 7: resources/views/admin/quizzes/import.blade.php
  └── Task 8: resources/views/admin/sessions/index.blade.php
    │
    ▼
[Batch 3: Halaman Admin Sesi & Peserta (Participant)]
  ├── Task 9:  resources/views/admin_sesi/classrooms/index.blade.php
  ├── Task 10: resources/views/admin_sesi/classrooms/show.blade.php
  ├── Task 11: resources/views/participant/classrooms/index.blade.php
  └── Task 12: resources/views/participant/exams/index.blade.php
    │
    ▼
[Checkpoint 1: php artisan view:clear && php artisan view:cache]
    │
    ▼
[Task 13: Feature Test — tests/Feature/SearchFormButtonTest.php]
    │
    ▼
[Checkpoint 2 (Final): php artisan test & Verifikasi Manual di Browser]
```

---

## 4. Langkah Implementasi Detail

### Task 1: `resources/views/admin/classrooms/index.blade.php`
- **Lokasi:** Baris 22–36 (`<form method="GET" action="{{ route('admin.classrooms.index') }}">`).

**Kode Saat Ini:**
```blade
            <form method="GET" action="{{ route('admin.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari nama kelas..." value="{{ request('search') }}" style="padding-left: 40px; margin-bottom: 0;">
                </div>
                <select name="status" class="form-input" style="width: 140px; margin-bottom: 0;" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
                @if(request('search') || request('status'))
                    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">
                        Reset
                    </a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
            <form method="GET" action="{{ route('admin.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari nama kelas..." value="{{ request('search') }}" style="padding-left: 40px; margin-bottom: 0;">
                </div>
                <select name="status" class="form-input" style="width: 140px; margin-bottom: 0;" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
                <button type="submit" class="btn-primary" style="padding: 10px 14px; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search') || request('status'))
                    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">
                        Reset
                    </a>
                @endif
            </form>
```

---

### Task 2: `resources/views/admin/classrooms/show.blade.php` (2 Form Search)

#### Sub-Edit 2a: Form Pencarian Mentor Terdaftar (`#enrolledMentorSearchForm`, baris 75–98)

**Kode Saat Ini:**
```blade
            <form id="enrolledMentorSearchForm" method="GET" action="{{ route('admin.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0;">
                @if(request('student_search'))
                    <input type="hidden" name="student_search" value="{{ request('student_search') }}">
                @endif
                @if(request('student_page'))
                    <input type="hidden" name="student_page" value="{{ request('student_page') }}">
                @endif
                <div style="position: relative; width: 220px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text"
                           id="enrolledMentorSearchInput"
                           name="mentor_search"
                           class="form-input"
                           value="{{ request('mentor_search') }}"
                           placeholder="Cari mentor di kelas..."
                           style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                @if(request('mentor_search'))
                    <a href="{{ route('admin.classrooms.show', array_filter(['id' => $classroom->id, 'student_search' => request('student_search'), 'student_page' => request('student_page')])) }}"
                       class="btn-primary"
                       style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 12px; font-size: 0.85rem;">
                        Reset
                    </a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
            <form id="enrolledMentorSearchForm" method="GET" action="{{ route('admin.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                @if(request('student_search'))
                    <input type="hidden" name="student_search" value="{{ request('student_search') }}">
                @endif
                @if(request('student_page'))
                    <input type="hidden" name="student_page" value="{{ request('student_page') }}">
                @endif
                <div style="position: relative; width: 220px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text"
                           id="enrolledMentorSearchInput"
                           name="mentor_search"
                           class="form-input"
                           value="{{ request('mentor_search') }}"
                           placeholder="Cari mentor di kelas..."
                           style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('mentor_search'))
                    <a href="{{ route('admin.classrooms.show', array_filter(['id' => $classroom->id, 'student_search' => request('student_search'), 'student_page' => request('student_page')])) }}"
                       class="btn-primary"
                       style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 12px; font-size: 0.85rem;">
                        Reset
                    </a>
                @endif
            </form>
```

#### Sub-Edit 2b: Form Pencarian Siswa Terdaftar (`#enrolledStudentSearchForm`, baris 212–235)

**Kode Saat Ini:**
```blade
            <form id="enrolledStudentSearchForm" method="GET" action="{{ route('admin.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0;">
                @if(request('mentor_search'))
                    <input type="hidden" name="mentor_search" value="{{ request('mentor_search') }}">
                @endif
                @if(request('mentor_page'))
                    <input type="hidden" name="mentor_page" value="{{ request('mentor_page') }}">
                @endif
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text"
                           id="enrolledStudentSearchInput"
                           name="student_search"
                           class="form-input"
                           value="{{ request('student_search') }}"
                           placeholder="Cari siswa (nama/email/HP)..."
                           style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                @if(request('student_search'))
                    <a href="{{ route('admin.classrooms.show', array_filter(['id' => $classroom->id, 'mentor_search' => request('mentor_search'), 'mentor_page' => request('mentor_page')])) }}"
                       class="btn-primary"
                       style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 12px; font-size: 0.85rem;">
                        Reset
                    </a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
            <form id="enrolledStudentSearchForm" method="GET" action="{{ route('admin.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                @if(request('mentor_search'))
                    <input type="hidden" name="mentor_search" value="{{ request('mentor_search') }}">
                @endif
                @if(request('mentor_page'))
                    <input type="hidden" name="mentor_page" value="{{ request('mentor_page') }}">
                @endif
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text"
                           id="enrolledStudentSearchInput"
                           name="student_search"
                           class="form-input"
                           value="{{ request('student_search') }}"
                           placeholder="Cari siswa (nama/email/HP)..."
                           style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('student_search'))
                    <a href="{{ route('admin.classrooms.show', array_filter(['id' => $classroom->id, 'mentor_search' => request('mentor_search'), 'mentor_page' => request('mentor_page')])) }}"
                       class="btn-primary"
                       style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 12px; font-size: 0.85rem;">
                        Reset
                    </a>
                @endif
            </form>
```

---

### Task 3: `resources/views/admin/participants/index.blade.php`
- **Lokasi:** Baris 13–25 (`<form method="GET" action="{{ route('admin.participants.index') }}">`).
- **Catatan Layout:** Ubah `width: 300px` pada `<form>` menjadi lebar fleksibel (`width: 240px` di wrapper input) agar tombol `Cari` & `Reset` tidak menyempitkan kotak input.

**Kode Saat Ini:**
```blade
        <div class="flex-stack-mobile" style="display: flex; gap: 16px; align-items: center;">
            <form method="GET" action="{{ route('admin.participants.index') }}" style="position: relative; width: 300px; margin: 0; display: flex; gap: 8px;">
                <div style="position: relative; width: 100%;">
                    <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari peserta (tekan enter)..." value="{{ request('search') }}" style="padding-left: 44px; margin-bottom: 0; width: 100%;">
                </div>
                @if(request('search'))
                    <a href="{{ route('admin.participants.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 0 16px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; border-radius: 8px;">
                        Reset
                    </a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
        <div class="flex-stack-mobile" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
            <form method="GET" action="{{ route('admin.participants.index') }}" style="margin: 0; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari peserta..." value="{{ request('search') }}" style="padding-left: 44px; margin-bottom: 0; width: 100%;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 10px 14px; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search'))
                    <a href="{{ route('admin.participants.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 10px 14px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; border-radius: 8px;">
                        Reset
                    </a>
                @endif
            </form>
```

---

### Task 4: `resources/views/admin/questions/index.blade.php`
- **Lokasi:** Baris 14–34 (`<form method="GET" action="{{ route('admin.questions.index') }}">`).

**Kode Saat Ini:**
```blade
            <form method="GET" action="{{ route('admin.questions.index') }}" style="display: flex; gap: 12px; align-items: center; margin: 0; flex-wrap: wrap;">
                <select name="category_id" class="form-input" onchange="this.form.submit()" style="width: 220px; margin-bottom: 0; color: #000;">
                    <option value="">Semua Mata Pelajaran</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" {{ (string) ($filters['category_id'] ?? '') === (string) $category->id ? 'selected' : '' }}>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>

                <div style="position: relative; width: 300px;">
                    <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari soal (tekan enter)..." value="{{ $filters['search'] ?? '' }}" style="padding-left: 44px; margin-bottom: 0;">
                </div>

                @if(($filters['category_id'] ?? null) || ($filters['search'] ?? null))
                    <a href="{{ route('admin.questions.index') }}" class="form-input" style="width: auto; margin-bottom: 0; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; padding: 0 16px; white-space: nowrap;">
                        Reset
                    </a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
            <form method="GET" action="{{ route('admin.questions.index') }}" style="display: flex; gap: 10px; align-items: center; margin: 0; flex-wrap: wrap;">
                <select name="category_id" class="form-input" onchange="this.form.submit()" style="width: 220px; margin-bottom: 0; color: #000;">
                    <option value="">Semua Mata Pelajaran</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" {{ (string) ($filters['category_id'] ?? '') === (string) $category->id ? 'selected' : '' }}>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>

                <div style="position: relative; width: 260px;">
                    <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari soal..." value="{{ $filters['search'] ?? '' }}" style="padding-left: 44px; margin-bottom: 0;">
                </div>

                <button type="submit" class="btn-primary" style="padding: 10px 14px; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>

                @if(($filters['category_id'] ?? null) || ($filters['search'] ?? null))
                    <a href="{{ route('admin.questions.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px; white-space: nowrap;">
                        Reset
                    </a>
                @endif
            </form>
```

---

### Task 5: `resources/views/admin/quiz_logs/index.blade.php`
- **Lokasi:** Baris 15–36 (`<form method="GET" action="{{ route('admin.quiz-logs.index') }}">`).

**Kode Saat Ini:**
```blade
    <form method="GET" action="{{ route('admin.quiz-logs.index') }}" style="display:flex; gap:12px; margin-bottom:24px; flex-wrap:wrap; width:100%;">
        <div style="display:flex; gap:12px; flex:1; min-width:300px; flex-wrap:wrap;">
            <input type="text" name="search" placeholder="Cari nama/email..." value="{{ $search }}" class="form-input" style="flex:1; min-width:150px; margin-bottom:0;">
            <select name="jenjang" class="form-input" style="flex:1; min-width:120px; margin-bottom:0;">
                <option value="">Semua Jenjang</option>
                <option value="SD" {{ $jenjang === 'SD' ? 'selected' : '' }}>SD</option>
                <option value="SMP" {{ $jenjang === 'SMP' ? 'selected' : '' }}>SMP</option>
                <option value="SMA" {{ $jenjang === 'SMA' ? 'selected' : '' }}>SMA</option>
            </select>
            <select name="status" class="form-input" style="flex:1; min-width:120px; margin-bottom:0;" onchange="this.form.submit()">
                <option value="">Semua Hasil</option>
                <option value="benar" {{ $status === 'benar' ? 'selected' : '' }}>Benar</option>
                <option value="salah" {{ $status === 'salah' ? 'selected' : '' }}>Salah</option>
                <option value="belum" {{ $status === 'belum' ? 'selected' : '' }}>Belum dijawab</option>
            </select>
            <input type="date" name="date" class="form-input" value="{{ $date }}" onchange="this.form.submit()" style="flex:1; min-width:150px; margin-bottom:0;">
        </div>
        @if($search || $status || $date || $jenjang)
            <a href="{{ route('admin.quiz-logs.index') }}" class="btn-primary" style="background:#ef4444; white-space:nowrap; flex-shrink:0; text-decoration:none;">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
```

**Ganti Menjadi:**
```blade
    <form method="GET" action="{{ route('admin.quiz-logs.index') }}" style="display:flex; gap:12px; align-items:center; margin-bottom:24px; flex-wrap:wrap; width:100%;">
        <div style="display:flex; gap:12px; flex:1; min-width:300px; flex-wrap:wrap;">
            <input type="text" name="search" placeholder="Cari nama/email..." value="{{ $search }}" class="form-input" style="flex:1; min-width:150px; margin-bottom:0;">
            <select name="jenjang" class="form-input" style="flex:1; min-width:120px; margin-bottom:0;" onchange="this.form.submit()">
                <option value="">Semua Jenjang</option>
                <option value="SD" {{ $jenjang === 'SD' ? 'selected' : '' }}>SD</option>
                <option value="SMP" {{ $jenjang === 'SMP' ? 'selected' : '' }}>SMP</option>
                <option value="SMA" {{ $jenjang === 'SMA' ? 'selected' : '' }}>SMA</option>
            </select>
            <select name="status" class="form-input" style="flex:1; min-width:120px; margin-bottom:0;" onchange="this.form.submit()">
                <option value="">Semua Hasil</option>
                <option value="benar" {{ $status === 'benar' ? 'selected' : '' }}>Benar</option>
                <option value="salah" {{ $status === 'salah' ? 'selected' : '' }}>Salah</option>
                <option value="belum" {{ $status === 'belum' ? 'selected' : '' }}>Belum dijawab</option>
            </select>
            <input type="date" name="date" class="form-input" value="{{ $date }}" onchange="this.form.submit()" style="flex:1; min-width:150px; margin-bottom:0;">
        </div>
        <button type="submit" class="btn-primary" style="padding: 10px 16px; white-space: nowrap; flex-shrink: 0;">
            <i class="fas fa-search"></i> Cari
        </button>
        @if($search || $status || $date || $jenjang)
            <a href="{{ route('admin.quiz-logs.index') }}" class="btn-primary" style="background:#ef4444; white-space:nowrap; flex-shrink:0; text-decoration:none; padding: 10px 16px;">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
```

---

### Task 6: `resources/views/admin/quizzes/index.blade.php`
- **Lokasi:** Baris 25–46 (`<form method="GET" action="{{ route('admin.quizzes.index') }}">`).

**Kode Saat Ini:**
```blade
    <!-- Filter Form -->
    <form method="GET" action="{{ route('admin.quizzes.index') }}" style="display: flex; gap: 12px; align-items: center; margin-bottom: 24px; width: 100%; flex-wrap: wrap;">
        <div style="display: flex; gap: 12px; flex: 1; min-width: 300px;">
            <select name="jenjang" class="form-input" onchange="this.form.submit()" style="flex: 1; margin-bottom: 0; color: #000; min-width: 150px;">
                <option value="">Semua Jenjang</option>
                @foreach($jenjangList as $j)
                    <option value="{{ $j }}" {{ (string) ($jenjang ?? '') === (string) $j ? 'selected' : '' }}>
                        {{ $j }}
                    </option>
                @endforeach
            </select>

            <div style="position: relative; flex: 2; min-width: 200px;">
                <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari soal (tekan enter)..." value="{{ $search ?? '' }}" style="width: 100%; padding-left: 44px; margin-bottom: 0;">
            </div>
        </div>

        @if(($jenjang ?? null) || ($search ?? null))
            <a href="{{ route('admin.quizzes.index') }}" class="btn-primary" style="background: #ef4444; white-space: nowrap; flex-shrink: 0; text-decoration: none;">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
```

**Ganti Menjadi:**
```blade
    <!-- Filter Form -->
    <form method="GET" action="{{ route('admin.quizzes.index') }}" style="display: flex; gap: 12px; align-items: center; margin-bottom: 24px; width: 100%; flex-wrap: wrap;">
        <div style="display: flex; gap: 12px; flex: 1; min-width: 300px; flex-wrap: wrap;">
            <select name="jenjang" class="form-input" onchange="this.form.submit()" style="flex: 1; margin-bottom: 0; color: #000; min-width: 150px;">
                <option value="">Semua Jenjang</option>
                @foreach($jenjangList as $j)
                    <option value="{{ $j }}" {{ (string) ($jenjang ?? '') === (string) $j ? 'selected' : '' }}>
                        {{ $j }}
                    </option>
                @endforeach
            </select>

            <div style="position: relative; flex: 2; min-width: 200px;">
                <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari soal..." value="{{ $search ?? '' }}" style="width: 100%; padding-left: 44px; margin-bottom: 0;">
            </div>
        </div>

        <button type="submit" class="btn-primary" style="padding: 10px 16px; white-space: nowrap; flex-shrink: 0;">
            <i class="fas fa-search"></i> Cari
        </button>

        @if(($jenjang ?? null) || ($search ?? null))
            <a href="{{ route('admin.quizzes.index') }}" class="btn-primary" style="background: #ef4444; white-space: nowrap; flex-shrink: 0; text-decoration: none; padding: 10px 16px;">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
```

---

### Task 7: `resources/views/admin/quizzes/import.blade.php`
- **Lokasi:** Baris 30–51 (`<form method="GET" action="{{ route('admin.quizzes.import-view') }}">`).

**Kode Saat Ini:**
```blade
    <form method="GET" action="{{ route('admin.quizzes.import-view') }}" style="display: flex; gap: 12px; align-items: center; margin-bottom: 24px; width: 100%; flex-wrap: wrap;">
        <div style="display: flex; gap: 12px; flex: 1; min-width: 300px; flex-wrap: wrap;">
            <select name="category_id" class="form-input" onchange="this.form.submit()" style="flex: 1; margin-bottom: 0; color: #000; min-width: 180px;">
                <option value="">Semua Mata Pelajaran</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" {{ (string)($categoryId ?? '') === (string)$cat->id ? 'selected' : '' }}>
                        {{ $cat->name }}
                    </option>
                @endforeach
            </select>

            <div style="position: relative; flex: 2; min-width: 200px;">
                <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari soal (tekan enter)..." value="{{ $search ?? '' }}" style="width: 100%; padding-left: 44px; margin-bottom: 0;">
            </div>
        </div>

        @if(($search ?? null) || ($categoryId ?? null))
            <a href="{{ route('admin.quizzes.import-view') }}" class="btn-primary" style="background: #ef4444; white-space: nowrap; flex-shrink: 0; text-decoration: none;">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
```

**Ganti Menjadi:**
```blade
    <form method="GET" action="{{ route('admin.quizzes.import-view') }}" style="display: flex; gap: 12px; align-items: center; margin-bottom: 24px; width: 100%; flex-wrap: wrap;">
        <div style="display: flex; gap: 12px; flex: 1; min-width: 300px; flex-wrap: wrap;">
            <select name="category_id" class="form-input" onchange="this.form.submit()" style="flex: 1; margin-bottom: 0; color: #000; min-width: 180px;">
                <option value="">Semua Mata Pelajaran</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" {{ (string)($categoryId ?? '') === (string)$cat->id ? 'selected' : '' }}>
                        {{ $cat->name }}
                    </option>
                @endforeach
            </select>

            <div style="position: relative; flex: 2; min-width: 200px;">
                <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari soal..." value="{{ $search ?? '' }}" style="width: 100%; padding-left: 44px; margin-bottom: 0;">
            </div>
        </div>

        <button type="submit" class="btn-primary" style="padding: 10px 16px; white-space: nowrap; flex-shrink: 0;">
            <i class="fas fa-search"></i> Cari
        </button>

        @if(($search ?? null) || ($categoryId ?? null))
            <a href="{{ route('admin.quizzes.import-view') }}" class="btn-primary" style="background: #ef4444; white-space: nowrap; flex-shrink: 0; text-decoration: none; padding: 10px 16px;">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
```

---

### Task 8: `resources/views/admin/sessions/index.blade.php`
- **Lokasi:** Baris 105–121 (`<form method="GET" action="{{ route('admin.sessions.index') }}">`).
- **Catatan Layout:** Perlebar `.search-container` (jangan dikunci `max-width: 400px`) agar input + tombol `Cari` + `Reset` + `Tambah Sesi` muat dengan rapi di desktop dan tetap responsif di mobile.

**Kode Saat Ini:**
```blade
        <div class="flex-stack-mobile search-container" style="display: flex; gap: 16px; width: 100%; max-width: 400px; align-items: center;">
            <form method="GET" action="{{ route('admin.sessions.index') }}" style="position: relative; width: 100%; margin: 0; display: flex; gap: 8px;">
                <div style="position: relative; width: 100%;">
                    <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari sesi (tekan enter)..." value="{{ request('search') }}" style="padding-left: 44px; margin-bottom: 0; width: 100%;">
                </div>
                @if(request('search'))
                    <a href="{{ route('admin.sessions.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 0 16px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; border-radius: 8px;">
                        Reset
                    </a>
                @endif
            </form>
            @if(auth()->user()->role === 'superadmin')
            <button class="btn-primary" onclick="openSessionModal('create')" style="flex-shrink: 0;">
                <i class="fas fa-plus"></i> Tambah Sesi
            </button>
            @endif
        </div>
```

**Ganti Menjadi:**
```blade
        <div class="flex-stack-mobile search-container" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
            <form method="GET" action="{{ route('admin.sessions.index') }}" style="margin: 0; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" id="searchInput" class="form-input" placeholder="Cari sesi..." value="{{ request('search') }}" style="padding-left: 44px; margin-bottom: 0; width: 100%;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 10px 14px; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search'))
                    <a href="{{ route('admin.sessions.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 10px 14px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; border-radius: 8px;">
                        Reset
                    </a>
                @endif
            </form>
            @if(auth()->user()->role === 'superadmin')
            <button class="btn-primary" onclick="openSessionModal('create')" style="flex-shrink: 0;">
                <i class="fas fa-plus"></i> Tambah Sesi
            </button>
            @endif
        </div>
```

---

### Task 9: `resources/views/admin_sesi/classrooms/index.blade.php`
- **Lokasi:** Baris 24–31 (`<form method="GET" action="{{ route('admin-sesi.classrooms.index') }}">`).

**Kode Saat Ini:**
```blade
            <form method="GET" action="{{ route('admin-sesi.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari classroom..." value="{{ request('search') }}" style="padding-left: 36px; margin-bottom: 0;">
                </div>
                @if(request('search'))
                    <a href="{{ route('admin-sesi.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">Reset</a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
            <form method="GET" action="{{ route('admin-sesi.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari classroom..." value="{{ request('search') }}" style="padding-left: 36px; margin-bottom: 0;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 10px 14px; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search'))
                    <a href="{{ route('admin-sesi.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">Reset</a>
                @endif
            </form>
```

---

### Task 10: `resources/views/admin_sesi/classrooms/show.blade.php`
- **Lokasi:** Baris 230–241 (`<form id="mentorStudentSearchForm" method="GET" ...>`).

**Kode Saat Ini:**
```blade
            <form id="mentorStudentSearchForm" method="GET" action="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; margin: 0;">
                <input type="text"
                       id="mentorStudentSearchInput"
                       name="student_search"
                       class="form-input"
                       placeholder="Cari siswa (nama/email/HP)..."
                       value="{{ request('student_search') }}"
                       style="padding: 9px 14px; width: 240px; margin-bottom: 0;">
                @if(request('student_search'))
                    <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 14px;">Reset</a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
            <form id="mentorStudentSearchForm" method="GET" action="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <input type="text"
                       id="mentorStudentSearchInput"
                       name="student_search"
                       class="form-input"
                       placeholder="Cari siswa (nama/email/HP)..."
                       value="{{ request('student_search') }}"
                       style="padding: 9px 14px; width: 240px; margin-bottom: 0;">
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('student_search'))
                    <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 14px;">Reset</a>
                @endif
            </form>
```

---

### Task 11: `resources/views/participant/classrooms/index.blade.php`
- **Lokasi:** Baris 23–32 (`<form method="GET" action="{{ route('participant.classrooms.index') }}">`).

**Kode Saat Ini:**
```blade
            <form method="GET" action="{{ route('participant.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari nama classroom..." value="{{ request('search') }}" style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                @if(request('search'))
                    <a href="{{ route('participant.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 9px 14px; font-size: 0.85rem; text-decoration: none;">
                        Reset
                    </a>
                @endif
            </form>
```

**Ganti Menjadi:**
```blade
            <form method="GET" action="{{ route('participant.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari nama classroom..." value="{{ request('search') }}" style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search'))
                    <a href="{{ route('participant.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 9px 14px; font-size: 0.85rem; text-decoration: none;">
                        Reset
                    </a>
                @endif
            </form>
```

---

### Task 12: `resources/views/participant/exams/index.blade.php`
- **Lokasi:** Baris 24–34 (`<form method="GET" action="{{ route('participant.exams.index') }}">`).

**Kode Saat Ini:**
```blade
                <form method="GET" action="{{ route('participant.exams.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0;">
                    <div style="position: relative; width: 220px;">
                        <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                        <input type="text" name="search" class="form-input" placeholder="Cari nama ujian..." value="{{ request('search') }}" style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                    </div>
                    @if(request('search'))
                        <a href="{{ route('participant.exams.index') }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 9px 14px; font-size: 0.85rem; text-decoration: none;">
                            Reset
                        </a>
                    @endif
                </form>
```

**Ganti Menjadi:**
```blade
                <form method="GET" action="{{ route('participant.exams.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                    <div style="position: relative; width: 220px;">
                        <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                        <input type="text" name="search" class="form-input" placeholder="Cari nama ujian..." value="{{ request('search') }}" style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                    </div>
                    <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                        <i class="fas fa-search"></i> Cari
                    </button>
                    @if(request('search'))
                        <a href="{{ route('participant.exams.index') }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 9px 14px; font-size: 0.85rem; text-decoration: none;">
                            Reset
                        </a>
                    @endif
                </form>
```

---

### Checkpoint 1: Validasi Kompilasi Blade

Setelah menyelesaikan Task 1 s/d Task 12, jalankan perintah berikut untuk memastikan tidak ada sintaks Blade yang rusak:

```bash
php artisan view:clear && php artisan view:cache
```

*(Jika memakai Docker dev container `irt_quiz_app_dev`, jalankan `docker exec irt_quiz_app_dev php artisan view:clear && docker exec irt_quiz_app_dev php artisan view:cache`.)*

---

### Task 13: Buat Automated Feature Test `SearchFormButtonTest`
- **File Baru:** `tests/Feature/SearchFormButtonTest.php`
- **Tujuan:** Memastikan seluruh 12 form pencarian pada 11 halaman benar-benar merender `<button type="submit">` di dalam blok `<form method="GET">` yang memuat input pencariannya.

Buat file baru dengan isi persis berikut:

```php
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchFormButtonTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor;
    protected User $student;
    protected Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Satu']);
        $this->student = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);

        $this->classroom = Classroom::create([
            'name' => 'Kelas Test Search',
            'description' => 'Untuk pengujian tombol search',
            'is_active' => true,
        ]);

        $this->classroom->mentors()->attach($this->mentor->id, ['is_priority' => true]);
        $this->classroom->students()->attach($this->student->id);
    }

    /**
     * Memastikan setiap <form method="GET"> yang mengandung input pencarian bernama $inputName
     * memiliki elemen <button type="submit"> di dalamnya.
     */
    private function assertSearchFormHasSubmitButton(string $html, string $inputName, string $pageLabel): void
    {
        preg_match_all('/<form\b[^>]*method="GET"[^>]*>.*?<\/form>/is', $html, $matches);

        $foundFormWithInput = false;
        foreach ($matches[0] as $formHtml) {
            if (preg_match('/name="' . preg_quote($inputName, '/') . '"/i', $formHtml)) {
                $foundFormWithInput = true;
                $this->assertMatchesRegularExpression(
                    '/<button\b[^>]*type="submit"[^>]*>.*Cari.*<\/button>/is',
                    $formHtml,
                    "Form pencarian ({$inputName}) pada halaman {$pageLabel} tidak memiliki tombol submit 'Cari'."
                );
            }
        }

        $this->assertTrue(
            $foundFormWithInput,
            "Tidak ditemukan <form method=\"GET\"> dengan input name=\"{$inputName}\" pada halaman {$pageLabel}."
        );
    }

    public function test_all_admin_search_forms_have_submit_button(): void
    {
        $pages = [
            ['route' => route('admin.classrooms.index'), 'input' => 'search', 'label' => '/admin/classrooms'],
            ['route' => route('admin.classrooms.show', $this->classroom->id), 'input' => 'mentor_search', 'label' => '/admin/classrooms/{id} (mentor)'],
            ['route' => route('admin.classrooms.show', $this->classroom->id), 'input' => 'student_search', 'label' => '/admin/classrooms/{id} (siswa)'],
            ['route' => route('admin.participants.index'), 'input' => 'search', 'label' => '/admin/participants'],
            ['route' => route('admin.questions.index'), 'input' => 'search', 'label' => '/admin/questions'],
            ['route' => route('admin.quiz-logs.index'), 'input' => 'search', 'label' => '/admin/quiz-logs'],
            ['route' => route('admin.quizzes.index'), 'input' => 'search', 'label' => '/admin/quizzes'],
            ['route' => route('admin.quizzes.import-view'), 'input' => 'search', 'label' => '/admin/quizzes/import/bank-soal'],
            ['route' => route('admin.sessions.index'), 'input' => 'search', 'label' => '/admin/sessions'],
        ];

        foreach ($pages as $page) {
            $response = $this->actingAs($this->superAdmin)->get($page['route']);
            $response->assertOk();
            $this->assertSearchFormHasSubmitButton($response->getContent(), $page['input'], $page['label']);
        }
    }

    public function test_all_admin_sesi_search_forms_have_submit_button(): void
    {
        $pages = [
            ['route' => route('admin-sesi.classrooms.index'), 'input' => 'search', 'label' => '/admin-sesi/classrooms'],
            ['route' => route('admin-sesi.classrooms.show', $this->classroom->id), 'input' => 'student_search', 'label' => '/admin-sesi/classrooms/{id}'],
        ];

        foreach ($pages as $page) {
            $response = $this->actingAs($this->mentor)->get($page['route']);
            $response->assertOk();
            $this->assertSearchFormHasSubmitButton($response->getContent(), $page['input'], $page['label']);
        }
    }

    public function test_all_participant_search_forms_have_submit_button(): void
    {
        $pages = [
            ['route' => route('participant.classrooms.index'), 'input' => 'search', 'label' => '/dashboard/classrooms'],
            ['route' => route('participant.exams.index'), 'input' => 'search', 'label' => '/dashboard/exams'],
        ];

        foreach ($pages as $page) {
            $response = $this->actingAs($this->student)->get($page['route']);
            $response->assertOk();
            $this->assertSearchFormHasSubmitButton($response->getContent(), $page['input'], $page['label']);
        }
    }
}
```

**Acceptance Criteria Task 13:**
- [ ] Ketiga method test pada `SearchFormButtonTest` berjalan dan lulus (memverifikasi seluruh 12 form pencarian lintas 3 role).

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan test baru bersama seluruh test suite eksisting:

**Jika menjalankan langsung di PHP lokal:**
```bash
php artisan test tests/Feature/SearchFormButtonTest.php && php artisan test
```

**Jika menjalankan melalui container Docker dev (`irt_quiz_app_dev`):**
```bash
docker exec -e APP_ENV=testing -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync irt_quiz_app_dev php artisan test tests/Feature/SearchFormButtonTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser
Cek secara acak di desktop dan viewport mobile (`<= 640px`):
- [ ] **Superadmin:** Buka `/admin/classrooms`, `/admin/classrooms/{id}`, `/admin/participants`, `/admin/questions`, `/admin/quiz-logs`, `/admin/quizzes`, `/admin/quizzes/import/bank-soal`, dan `/admin/sessions`. Ketik kata kunci lalu klik tombol **Cari** → data terfilter sesuai query, tombol **Reset** muncul, dan layout sejajar rapi.
- [ ] **Admin Sesi:** Buka `/admin-sesi/classrooms` dan `/admin-sesi/classrooms/{id}`. Ketik kata kunci lalu klik **Cari** → data terfilter.
- [ ] **Peserta (Basic):** Buka `/dashboard/classrooms` dan `/dashboard/exams`. Ketik kata kunci lalu klik **Cari** → data terfilter.
- [ ] **Pastikan Form Create/Edit Classroom tidak terganggu:** Buka `/admin/classrooms/create`, ketik di kolom pencarian mentor/siswa → tetap live search AJAX tanpa men-submit form classroom.

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Menambahkan `<button type="submit">` pada Input Search di Dalam `<form>` Create/Edit Classroom (`_form.blade.php`):**
   - *Jebakan:* Karena melihat `#mentorSearchInput` dan `#studentSearchInput`, programmer menambahkan `<button type="submit">Cari</button>` di sebelahnya.
   - *Dampak:* Mengklik tombol tersebut langsung men-submit form Create/Edit Classroom secara tidak sengaja!
   - *Solusi:* Hanya ubah 12 form `<form method="GET">` yang tercantum pada Task 1–12.
2. **Menghapus Hidden Input Filter pada `/admin/classrooms/{id}` (`show.blade.php`):**
   - *Jebakan:* Saat mengedit `#enrolledMentorSearchForm` atau `#enrolledStudentSearchForm`, menghapus `@if(request('student_search')) <input type="hidden" ...> @endif`.
   - *Dampak:* Mencari mentor akan menghapus filter pencarian siswa yang sedang aktif (dan sebaliknya).
   - *Solusi:* Pertahankan seluruh hidden input persis seperti di Task 2.
3. **Tombol `Cari` Membuat Input Terjepit pada `/admin/participants` & `/admin/sessions`:**
   - *Jebakan:* Hanya menyisipkan `<button type="submit">` tanpa menyesuaikan `width: 300px` / `max-width: 400px` pada container form lama.
   - *Solusi:* Terapkan penyesuaian style wrapper sesuai Task 3 dan Task 8.
4. **Menambahkan Tombol di Luar Tag `</form>`:**
   - *Jebakan:* Meletakkan `<button type="submit">` setelah tag penutup `</form>`.
   - *Dampak:* Tombol tidak melakukan apa-apa saat diklik.
   - *Solusi:* Pastikan tombol `<button type="submit">` selalu berada **di dalam** `<form method="GET">...</form>` sebelum tombol `Reset`.
