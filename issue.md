# Rencana Implementasi: Fitur Bulk Update Privilege Peserta (`General` ↔ `Premium`) pada Halaman Detail Sesi Ujian (`/admin/sessions/{id}`)

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan fitur **Ubah Privilege Massal (Bulk Update Privilege)** antara **`general`** dan **`premium`** pada halaman Detail Sesi Ujian (`GET /admin/sessions/{id}`, contoh: `http://localhost:8000/admin/sessions/1`).

Pola desain, alur interaksi, keamanan, dan struktur kode fitur ini dibuat **konsisten** dengan fitur **Hapus Massal (`#bulkDeleteModal`)** yang sudah ada pada halaman yang sama. Saat tombol **Ubah Privilege Massal** diklik pada section **Daftar Peserta**, sistem menampilkan modal pemilihan peserta yang dilengkapi:
- Pilihan target privilege (**Premium** atau **General**),
- Pencarian peserta (Nama, Kode Akses, Email, WhatsApp),
- Filter privilege saat ini (**Semua** / **Hanya General** / **Hanya Premium**),
- Checkbox **Pilih Semua yang Tampil**, tombol **Reset Pilihan**, dan penghitung jumlah peserta terpilih yang tetap persisten saat pencarian/filter berubah,
- Dialog konfirmasi (`customConfirm`) dengan teks & warna tombol yang sesuai (bukan tombol merah *"Ya, Hapus"*),
- Pembaruan massal secara atomic di backend (`DB::transaction`) dan sinkronisasi tampilan tabel peserta secara langsung.

---

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru & tidak perlu install package baru.**
>    - Kolom `privilege` bertipe `enum('general', 'premium')` dengan default `'general'` sudah ada di tabel `exam_session_participants` (lihat `database/migrations/2026_05_24_191052_add_privilege_to_exam_session_participants_table.php`) dan sudah terdaftar di `$fillable` pada model `App\Models\ExamSessionParticipant`.
> 2. **HANYA Ubah Kolom `privilege` pada `exam_session_participants` — JANGAN Ubah Kolom `role` di Tabel `users`!**
>    - Privilege `general` / `premium` adalah status per keikutsertaan sesi ujian (`exam_session_participants.privilege`), **BUKAN** `users.role`.
> 3. **Proteksi Keamanan Lintas Sesi (Anti-IDOR):**
>    - Request WAJIB menyertakan `exam_session_id`, `privilege`, dan `participant_ids[]`.
>    - Validasi `participant_ids.*` WAJIB memastikan setiap ID benar-benar milik `exam_session_id` tersebut:
>      `Rule::exists('exam_session_participants', 'id')->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId))`.
>    - Query update WAJIB tetap memfilter `->where('exam_session_id', $validatedSessionId)->whereIn('id', $participantIds)` di dalam `DB::transaction`.
> 4. **Aturan Hak Akses (Konsisten dengan `updatePrivilege()` dan `bulkDestroy()` Eksisting):**
>    - Route berada di dalam grup `AdminMiddleware` (menolak guest `302` redirect ke login dan role `basic` `403`).
>    - Role `admin` (read-only) **DITOLAK (`403 Forbidden`)** di controller, serta tombol & modal **Ubah Privilege Massal** **TIDAK ditampilkan** pada Blade ketika `auth()->user()->role === 'admin'`.
>    - Role `superadmin` dan `admin_sesi` diizinkan.
> 5. **Gunakan `POST /admin/session-participants/bulk-privilege` dan Daftarkan SEBELUM Route `{id}`:**
>    - Menggunakan `POST` konsisten dengan `POST /admin/session-participants/bulk-delete` dan menghindari konflik route parameter dengan `/admin/session-participants/{id}/privilege`.
> 6. **Perhitungan `updated_count` Harus Konsisten di SQLite (Test) & MySQL (Production):**
>    - Pada MySQL, `->update([...])` bisa mengembalikan `0` jika peserta yang dipilih sudah memiliki privilege yang sama dan request terjadi di detik yang sama.
>    - Oleh karena itu, hitung jumlah baris valid yang cocok menggunakan `(clone $query)->count()` sebelum menjalankan `$query->update(...)` di dalam `DB::transaction`.
> 7. **WAJIB Bersihkan Cache & Sinkronkan State `allParticipants` di Frontend:**
>    - Di backend, panggil `Cache::forget("admin_session_detail_{$validatedSessionId}")` setelah update berhasil.
>    - Di frontend, setelah bulk update sukses, perbarui nilai `p.privilege` di array `allParticipants` lalu panggil `renderParticipants()` agar dropdown di tabel **Daftar Peserta**, modal **Ubah Privilege Massal**, dan modal **Hapus Massal** langsung sinkron tanpa kehilangan posisi halaman/pencarian.
>    - Sekalian tambahkan 2 baris sinkronisasi `allParticipants` pada fungsi `updateParticipantPrivilege()` (ubah satuan eksisting) agar perubahan satuan langsung terbaca saat membuka modal bulk tanpa perlu refresh halaman.
> 8. **Gunakan Parameter ke-3 & ke-4 pada `customConfirm(...)`:**
>    - Di `resources/views/layouts/admin.blade.php`, signature `customConfirm` adalah:
>      `customConfirm(message, callback, btnText = 'Ya, Hapus', btnColor = '#ef4444')`.
>    - **JANGAN** memanggil `customConfirm(msg, cb)` dengan default! WAJIB kirim `btnText` dan `btnColor` (mis. `'Ya, Ubah ke Premium'`, `'#d97706'` atau `'Ya, Ubah ke General'`, `'#2563eb'`).
> 9. **Guard Null Element JS untuk Role `admin` (Read-Only) & Jangan Deklarasi Ulang `escapeHtmlSafe`:**
>    - Karena modal `#bulkPrivilegeModal` hanya di-render untuk `auth()->user()->role !== 'admin'`, seluruh event listener JS terkait modal tersebut WAJIB mengecek `if (el)` terlebih dahulu.
>    - Fungsi `escapeHtmlSafe()` sudah tersedia di `resources/views/admin/sessions/show.blade.php` (bagian Bulk Delete). **Gunakan kembali** fungsi tersebut, jangan mendefinisikan ulang.

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (`superadmin` / `admin_sesi`)
1. Pengguna membuka halaman Detail Sesi Ujian: `GET /admin/sessions/{id}` (contoh: `http://localhost:8000/admin/sessions/1`).
2. Pada header card **Daftar Peserta** (sejajar dengan tombol **Hapus Massal**, **Buat Peserta Baru**, dan **Tambah Peserta**), terdapat tombol baru:
   - **Ubah Privilege Massal** (ikon `fa-crown`, style amber lembut `background: rgba(234, 179, 8, 0.12); border: 1px solid #eab308; color: #b45309;`).
3. Ketika tombol **Ubah Privilege Massal** diklik:
   - Modal **`#bulkPrivilegeModal`** ("Ubah Privilege Peserta Massal") terbuka dan merender daftar peserta dari `allParticipants` (selalu sinkron dengan peserta terbaru).
4. Di dalam modal **Ubah Privilege Peserta Massal**:
   - **Pemilih Target Privilege (`#bulkPrivilegeTarget`)**: dropdown untuk memilih target perubahan:
     - `premium` → **"Premium (Akses Pembahasan, Analisa AI & Retake)"**
     - `general` → **"General (Akses Standar)"**
   - **Kolom Pencarian (`#bulkPrivilegeSearchInput`)**: menyaring peserta berdasarkan **Nama**, **Kode Akses**, **Email**, atau **WhatsApp**.
   - **Filter Privilege Saat Ini (`#bulkPrivilegeFilter`)**: menyaring peserta yang tampil di tabel modal berdasarkan status saat ini:
     - `all` → **Semua Privilege**
     - `general` → **Hanya General**
     - `premium` → **Hanya Premium**
     *(Contoh kasus penggunaan: Admin filter "Hanya General" → klik "Pilih Semua yang Tampil" → target "Premium" → klik "Ubah ke Premium".)*
   - **Checkbox Pilih Semua yang Tampil (`#selectAllBulkPrivilege`)**: mencentang / menghapus centang seluruh baris yang sedang tampil sesuai kombinasi pencarian dan filter privilege.
   - **Pilihan Persisten dengan `Set` (`selectedBulkPrivilegeIds`)**: jika admin mencari `"Budi"` lalu mencentang Budi, lalu mengubah kata kunci ke `"Andi"` dan mencentang Andi, **keduanya tetap terpilih**.
   - **Tombol Reset Pilihan** dan indikator jumlah **`X peserta dipilih`** (`#bulkPrivilegeSelectedCount`).
   - **Tombol Submit (`#submitBulkPrivilegeBtn`)**:
     - `disabled` jika jumlah terpilih `0`.
     - Label dan warna berubah dinamis mengikuti target privilege:
       - Target `premium` → background `#d97706`, teks `Ubah ke Premium (N)` (atau `Ubah ke Premium` saat 0).
       - Target `general` → background `#2563eb`, teks `Ubah ke General (N)` (atau `Ubah ke General` saat 0).
5. Ketika tombol submit diklik:
   - Muncul dialog konfirmasi `customConfirm(...)`:
     - Pesan: *"Yakin ingin mengubah privilege {N} peserta terpilih menjadi {Premium/General} pada sesi ujian ini?"*
     - Tombol konfirmasi: `'Ya, Ubah ke Premium'` (`#d97706`) atau `'Ya, Ubah ke General'` (`#2563eb`).
   - Jika dikonfirmasi, frontend mengirim `POST /admin/session-participants/bulk-privilege` dengan JSON payload:
     ```json
     {
       "exam_session_id": 1,
       "privilege": "premium",
       "participant_ids": [10, 12, 15]
     }
     ```
   - Backend memvalidasi, mengupdate seluruh baris terpilih dalam `DB::transaction`, menghapus cache `admin_session_detail_{sessionId}`, dan mengembalikan JSON sukses:
     ```json
     {
       "status": "success",
       "message": "Privilege 3 peserta berhasil diubah menjadi Premium",
       "data": {
         "updated_count": 3,
         "privilege": "premium"
       }
     }
     ```
   - Frontend menutup modal, memperbarui properti `privilege` di `allParticipants`, memanggil `renderParticipants()` (sehingga dropdown privilege di tabel utama langsung berubah warna & nilai), dan menampilkan toast sukses.

### 1.2. Spesifikasi Endpoint & Validasi

| Item | Spesifikasi |
| :--- | :--- |
| **Method & URL** | `POST /admin/session-participants/bulk-privilege` |
| **Route Name** | `admin.session-participants.bulk-privilege` |
| **Middleware** | `App\Http\Middleware\AdminMiddleware` |
| **Controller Action** | `App\Http\Controllers\Admin\ExamSessionParticipantController::bulkUpdatePrivilege` |
| **Role Diizinkan** | `superadmin`, `admin_sesi` (Role `admin` ditolak `403`, `basic` ditolak `403`, guest redirect `302`) |
| **Request Payload** | `exam_session_id` (int, required), `privilege` (`general`\|`premium`, required), `participant_ids` (array of int, required, min 1) |

**Aturan Validasi:**
- `exam_session_id`: `['required', 'integer', 'exists:exam_sessions,id']`
- `privilege`: `['required', 'string', 'in:general,premium']`
- `participant_ids`: `['required', 'array', 'min:1']`
- `participant_ids.*`:
  ```php
  [
      'integer',
      Rule::exists('exam_session_participants', 'id')
          ->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId)),
  ]
  ```
- **Deduplikasi ID:** Sebelum validasi/update, normalkan `participant_ids` dengan `array_values(array_unique(...))` dan casting `intval` (sama persis seperti `bulkDestroy()`).

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `routes/web.php` | **Edit** | Daftarkan route `POST /admin/session-participants/bulk-privilege` (`admin.session-participants.bulk-privilege`) di dalam grup `AdminMiddleware`. |
| 2 | `app/Http/Controllers/Admin/ExamSessionParticipantController.php` | **Edit** | Tambahkan method `bulkUpdatePrivilege(Request $request)` dengan proteksi role `admin` (403), validasi privilege & lintas sesi (anti-IDOR), update atomic via `DB::transaction`, dan invalidate cache `admin_session_detail_{id}`. |
| 3 | `resources/views/admin/sessions/show.blade.php` | **Edit** | Tambahkan CSS modal `#bulkPrivilegeModal`, tombol **Ubah Privilege Massal**, modal `#bulkPrivilegeModal` (target privilege, search, filter privilege, select all, reset, counter, konfirmasi), sinkronisasi `allParticipants` di `updateParticipantPrivilege()`, dan script JS Bulk Privilege lengkap. |
| 4 | `tests/Feature/ExamSessionParticipantBulkPrivilegeTest.php` | **File Baru** | Automated Feature Test untuk tampilan tombol/modal berdasarkan role, update massal `general` ↔ `premium` oleh `superadmin` & `admin_sesi`, deduplikasi & idempotensi, proteksi hak akses (`guest`, `basic`, `admin`), validasi payload (`privilege` tidak valid, `participant_ids` kosong), dan proteksi lintas sesi (anti-IDOR). |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

```text
[Task 1] Route: routes/web.php (POST /admin/session-participants/bulk-privilege)
    │
    ▼
[Task 2] Controller: app/Http/Controllers/Admin/ExamSessionParticipantController.php (bulkUpdatePrivilege)
    │
    ▼
[Checkpoint 1: php -l & php artisan route:list --path=session-participants]
    │
    ▼
[Task 3] View: resources/views/admin/sessions/show.blade.php (CSS, Tombol, Modal, Sync & JS)
    │
    ▼
[Checkpoint 2: Cek syntax Blade & verifikasi tidak ada duplikasi fungsi JS]
    │
    ▼
[Task 4] Feature Test: tests/Feature/ExamSessionParticipantBulkPrivilegeTest.php
    │
    ▼
[Checkpoint 3 (Final): php artisan test & Verifikasi Manual di Browser]
```

---

## 4. Langkah Implementasi Detail

### Task 1: Tambahkan Route Bulk Update Privilege
- **File:** `routes/web.php`
- **Lokasi:** Di dalam grup `Route::middleware(AdminMiddleware::class)->group(function () { ... });`, tepat di bawah route `bulk-delete` dan **SEBELUM** route `{id}/privilege` (sekitar baris 79–80).

**Kode Saat Ini:**
```php
    Route::post('/admin/session-participants', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'store'])->name('admin.session-participants.store');
    Route::post('/admin/session-participants/new', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'storeNewUser'])->name('admin.session-participants.store-new');
    Route::post('/admin/session-participants/bulk-delete', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'bulkDestroy'])->name('admin.session-participants.bulk-destroy');
    Route::patch('/admin/session-participants/{id}/privilege', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'updatePrivilege'])->name('admin.session-participants.update-privilege');
    Route::delete('/admin/session-participants/{id}', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'destroy'])->name('admin.session-participants.destroy');
```

**Ubah Menjadi (tambahkan 1 baris `bulk-privilege`):**
```php
    Route::post('/admin/session-participants', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'store'])->name('admin.session-participants.store');
    Route::post('/admin/session-participants/new', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'storeNewUser'])->name('admin.session-participants.store-new');
    Route::post('/admin/session-participants/bulk-delete', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'bulkDestroy'])->name('admin.session-participants.bulk-destroy');
    Route::post('/admin/session-participants/bulk-privilege', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'bulkUpdatePrivilege'])->name('admin.session-participants.bulk-privilege');
    Route::patch('/admin/session-participants/{id}/privilege', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'updatePrivilege'])->name('admin.session-participants.update-privilege');
    Route::delete('/admin/session-participants/{id}', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'destroy'])->name('admin.session-participants.destroy');
```

---

### Task 2: Tambahkan Method `bulkUpdatePrivilege` pada Controller
- **File:** `app/Http/Controllers/Admin/ExamSessionParticipantController.php`
- **Catatan Import:** Semua class yang dibutuhkan (`Cache`, `DB`, `Validator`, `Rule`, `ExamSessionParticipant`, `Request`) **sudah di-import** di bagian atas file (baris 5–13). **Jangan** menambah import duplikat.
- **Lokasi:** Tambahkan method `bulkUpdatePrivilege(Request $request)` tepat di bawah method `updatePrivilege(Request $request, $id)` (sebelum `private function generateUniqueCode()`, sekitar baris 199).

**Tambahkan Method Berikut:**
```php
    public function bulkUpdatePrivilege(Request $request)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin tidak memiliki izin mengubah privilege peserta.', 403);
        }

        $sessionId = $request->input('exam_session_id');
        $rawParticipantIds = $request->input('participant_ids');
        $normalizedIds = is_array($rawParticipantIds)
            ? array_values(array_unique(array_filter(
                $rawParticipantIds,
                fn ($id) => is_numeric($id) && (int) $id > 0
            )))
            : $rawParticipantIds;

        $payload = [
            'exam_session_id' => $sessionId,
            'privilege' => $request->input('privilege'),
            'participant_ids' => is_array($normalizedIds)
                ? array_map('intval', $normalizedIds)
                : $normalizedIds,
        ];

        $validator = Validator::make($payload, [
            'exam_session_id' => ['required', 'integer', 'exists:exam_sessions,id'],
            'privilege' => ['required', 'string', 'in:general,premium'],
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => [
                'integer',
                Rule::exists('exam_session_participants', 'id')
                    ->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId)),
            ],
        ], [
            'exam_session_id.required' => 'Sesi ujian wajib ditentukan.',
            'exam_session_id.exists' => 'Sesi ujian tidak ditemukan.',
            'privilege.required' => 'Target privilege wajib dipilih.',
            'privilege.in' => 'Privilege harus bernilai general atau premium.',
            'participant_ids.required' => 'Pilih minimal 1 peserta yang akan diubah privilege-nya.',
            'participant_ids.min' => 'Pilih minimal 1 peserta yang akan diubah privilege-nya.',
            'participant_ids.*.exists' => 'Terdapat peserta yang tidak terdaftar pada sesi ujian ini.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $validatedSessionId = (int) $payload['exam_session_id'];
        $privilege = (string) $payload['privilege'];
        $participantIds = $payload['participant_ids'];

        $updatedCount = DB::transaction(function () use ($validatedSessionId, $participantIds, $privilege): int {
            $query = ExamSessionParticipant::where('exam_session_id', $validatedSessionId)
                ->whereIn('id', $participantIds);

            $matchedCount = (clone $query)->count();

            if ($matchedCount > 0) {
                $query->update([
                    'privilege' => $privilege,
                    'updated_at' => now(),
                ]);
            }

            return $matchedCount;
        });

        if ($updatedCount > 0) {
            Cache::forget("admin_session_detail_{$validatedSessionId}");
        }

        $privilegeLabel = ucfirst($privilege);

        return $this->successResponse([
            'updated_count' => $updatedCount,
            'privilege' => $privilege,
        ], "Privilege {$updatedCount} peserta berhasil diubah menjadi {$privilegeLabel}");
    }
```

#### Checkpoint 1 (Verifikasi Backend Route & Syntax)
Jalankan perintah berikut di terminal:
```bash
php -l routes/web.php && php -l app/Http/Controllers/Admin/ExamSessionParticipantController.php && php artisan route:list --path=session-participants
```
**Kriteria Lulus:**
- Tidak ada syntax error pada kedua file PHP.
- Output `route:list` menampilkan `POST admin/session-participants/bulk-privilege` dengan nama `admin.session-participants.bulk-privilege` mengarah ke `ExamSessionParticipantController@bulkUpdatePrivilege`.

---

### Task 3: Tambahkan UI Tombol, Modal, Sinkronisasi State, dan JavaScript di Halaman Detail Sesi
- **File:** `resources/views/admin/sessions/show.blade.php`
- Terdapat **5 sub-edit kecil yang terpisah jelas** di dalam file ini. Kerjakan berurutan dari 3.1 sampai 3.5.

#### Sub-Edit 3.1: Tambahkan Selector `#bulkPrivilegeModal` di Block `<style>`
- **Lokasi:** Baris 17–29 di `resources/views/admin/sessions/show.blade.php`.

**Kode Saat Ini:**
```css
    #participantModal .form-input,
    #newUserModal .form-input,
    #bulkDeleteModal .form-input,
    #participantModal select.form-input,
    #newUserModal select.form-input,
    #bulkDeleteModal select.form-input,
    #participantModal input,
    #newUserModal input,
    #bulkDeleteModal input {
        background: #ffffff !important;
        color: #0f172a !important;
        border: 1px solid var(--glass-border) !important;
    }
```

**Ubah Menjadi:**
```css
    #participantModal .form-input,
    #newUserModal .form-input,
    #bulkDeleteModal .form-input,
    #bulkPrivilegeModal .form-input,
    #participantModal select.form-input,
    #newUserModal select.form-input,
    #bulkDeleteModal select.form-input,
    #bulkPrivilegeModal select.form-input,
    #participantModal input,
    #newUserModal input,
    #bulkDeleteModal input,
    #bulkPrivilegeModal input {
        background: #ffffff !important;
        color: #0f172a !important;
        border: 1px solid var(--glass-border) !important;
    }
```

#### Sub-Edit 3.2: Tambahkan Tombol **Ubah Privilege Massal** pada Header Daftar Peserta
- **Lokasi:** Baris 174–192 di `resources/views/admin/sessions/show.blade.php`.
- Tambahkan `flex-wrap: wrap;` pada wrapper tombol agar tetap rapi di layar laptop kecil, lalu tambahkan tombol **Ubah Privilege Massal** di dalam blok `@if(auth()->user()->role !== 'admin')`.

**Kode Saat Ini:**
```html
        <div class="flex-stack-mobile" style="display: flex; gap: 12px; align-items: center;">
            <div style="position: relative; width: 250px;">
                <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.8rem;"></i>
                <input type="text" id="participantSearch" class="form-input" placeholder="Cari nama peserta..." style="padding-left: 36px; margin-bottom: 0; font-size: 0.85rem; height: 38px;">
            </div>

            @if(auth()->user()->role !== 'admin')
            <button type="button" class="btn-primary" onclick="openBulkDeleteModal()" style="height: 38px; font-size: 0.85rem; background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #dc2626;">
                <i class="fas fa-trash-alt"></i> Hapus Massal
            </button>
            <button class="btn-primary" onclick="openNewUserModal()" style="height: 38px; font-size: 0.85rem; background: transparent; border: 1px solid var(--accent); color: var(--accent);">
                <i class="fas fa-plus"></i> Buat Peserta Baru
            </button>
            <button class="btn-primary" onclick="openParticipantModal()" style="height: 38px; font-size: 0.85rem;">
                <i class="fas fa-user-plus"></i> Tambah Peserta
            </button>
            @endif
        </div>
```

**Ubah Menjadi:**
```html
        <div class="flex-stack-mobile" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
            <div style="position: relative; width: 250px;">
                <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.8rem;"></i>
                <input type="text" id="participantSearch" class="form-input" placeholder="Cari nama peserta..." style="padding-left: 36px; margin-bottom: 0; font-size: 0.85rem; height: 38px;">
            </div>

            @if(auth()->user()->role !== 'admin')
            <button type="button" class="btn-primary" onclick="openBulkPrivilegeModal()" style="height: 38px; font-size: 0.85rem; background: rgba(234, 179, 8, 0.12); border: 1px solid #eab308; color: #b45309;">
                <i class="fas fa-crown"></i> Ubah Privilege Massal
            </button>
            <button type="button" class="btn-primary" onclick="openBulkDeleteModal()" style="height: 38px; font-size: 0.85rem; background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #dc2626;">
                <i class="fas fa-trash-alt"></i> Hapus Massal
            </button>
            <button class="btn-primary" onclick="openNewUserModal()" style="height: 38px; font-size: 0.85rem; background: transparent; border: 1px solid var(--accent); color: var(--accent);">
                <i class="fas fa-plus"></i> Buat Peserta Baru
            </button>
            <button class="btn-primary" onclick="openParticipantModal()" style="height: 38px; font-size: 0.85rem;">
                <i class="fas fa-user-plus"></i> Tambah Peserta
            </button>
            @endif
        </div>
```

#### Sub-Edit 3.3: Tambahkan Markup Modal `#bulkPrivilegeModal`
- **Lokasi:** Di dalam blok `@if(auth()->user()->role !== 'admin')`, tepat **setelah** penutup `<!-- Bulk Delete Participants Modal -->` (`</div>` sebelum `@endif`, sekitar baris 441–443).
- **PENTING:** Pastikan modal berada **di dalam** `@if(auth()->user()->role !== 'admin')` agar tidak ikut di-render bagi role `admin` (read-only).

**Tambahkan HTML Berikut Tepat Sebelum `@endif` (baris 443):**
```html
<!-- Bulk Update Privilege Participants Modal -->
<div class="modal-overlay" id="bulkPrivilegeModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 780px; width: 92%;">
        <div class="modal-header">
            <div>
                <h3 style="margin: 0; color: #b45309;"><i class="fas fa-crown" style="margin-right: 8px;"></i>Ubah Privilege Peserta Massal</h3>
                <p style="font-size: 0.82rem; color: var(--text-secondary); margin: 4px 0 0 0;">
                    Pilih peserta pada sesi <strong>{{ $session->name }}</strong> lalu tentukan privilege tujuan (<strong>General</strong> atau <strong>Premium</strong>).
                </p>
            </div>
            <button type="button" class="close-modal" onclick="closeBulkPrivilegeModal()">&times;</button>
        </div>

        <div style="margin-bottom: 16px;">
            <!-- Pilihan Target Privilege -->
            <div class="session-detail-soft-panel" style="border-radius: 10px; padding: 14px 16px; margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                <label for="bulkPrivilegeTarget" style="font-size: 0.88rem; font-weight: 600; color: var(--text-primary); margin: 0;">
                    <i class="fas fa-sliders-h" style="margin-right: 6px; color: #b45309;"></i>Ubah Privilege Terpilih Menjadi:
                </label>
                <select id="bulkPrivilegeTarget"
                        name="privilege"
                        class="form-input"
                        onchange="updateBulkPrivilegeSelectedCount()"
                        style="width: auto; min-width: 280px; margin-bottom: 0; height: 38px; font-size: 0.86rem; font-weight: 600;">
                    <option value="premium">Premium (Pembahasan, Analisa AI &amp; Retake)</option>
                    <option value="general">General (Akses Standar)</option>
                </select>
            </div>

            <!-- Pencarian & Filter Privilege Saat Ini -->
            <div style="display: flex; gap: 10px; margin-bottom: 14px; flex-wrap: wrap;">
                <div style="position: relative; flex: 1; min-width: 220px;">
                    <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text"
                           id="bulkPrivilegeSearchInput"
                           class="form-input"
                           placeholder="Cari nama, kode akses, email, atau WhatsApp peserta..."
                           style="padding-left: 44px; margin-bottom: 0;">
                </div>
                <select id="bulkPrivilegeFilter"
                        class="form-input"
                        style="width: 190px; margin-bottom: 0; font-size: 0.85rem;">
                    <option value="all">Semua Privilege</option>
                    <option value="general">Hanya General</option>
                    <option value="premium">Hanya Premium</option>
                </select>
            </div>

            <!-- Select All, Reset & Counter -->
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 0 8px; flex-wrap: wrap; gap: 10px;">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 0.9rem; cursor: pointer; margin-bottom: 0;">
                    <input type="checkbox" id="selectAllBulkPrivilege" onchange="toggleSelectAllBulkPrivilege(this)">
                    <span>Pilih Semua yang Tampil</span>
                </label>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <button type="button" onclick="clearBulkPrivilegeSelection()" style="background: none; border: none; color: var(--text-secondary); font-size: 0.82rem; cursor: pointer; text-decoration: underline;">
                        Reset Pilihan
                    </button>
                    <div id="bulkPrivilegeSelectedCount" style="font-size: 0.85rem; color: #b45309; font-weight: 600;">0 peserta dipilih</div>
                </div>
            </div>
        </div>

        <form id="bulkPrivilegeForm" onsubmit="submitBulkPrivilegeParticipants(event)">
            <div style="max-height: 360px; overflow-y: auto; border: 1px solid var(--glass-border); border-radius: 12px; margin-bottom: 20px;">
                <div class="table-responsive">
                    <table class="data-table" style="margin-bottom: 0;">
                        <thead>
                            <tr>
                                <th style="width: 50px; text-align: center;">PILIH</th>
                                <th style="width: 120px;">KODE AKSES</th>
                                <th>NAMA PESERTA</th>
                                <th style="width: 140px;">WHATSAPP</th>
                                <th style="width: 120px;">PRIVILEGE SAAT INI</th>
                            </tr>
                        </thead>
                        <tbody id="bulkPrivilegeListBody">
                            <!-- Rendered dynamically by JS from allParticipants -->
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-primary);" onclick="closeBulkPrivilegeModal()">Batal</button>
                <button type="submit" class="btn-primary" id="submitBulkPrivilegeBtn" style="background: #d97706;" disabled>
                    <i class="fas fa-crown"></i> Ubah ke Premium
                </button>
            </div>
        </form>
    </div>
</div>
```

#### Sub-Edit 3.4: Sinkronkan Array `allParticipants` pada `updateParticipantPrivilege()` Eksisting
- **Lokasi:** Baris 1094–1126 di `resources/views/admin/sessions/show.blade.php`.
- **Tujuan:** Saat admin mengubah privilege 1 peserta lewat dropdown di tabel, nilai `p.privilege` pada array JS `allParticipants` ikut ter-update. Dengan begitu, jika admin langsung membuka modal **Ubah Privilege Massal** atau pindah halaman pagination, status privilege terbaru tetap akurat (tidak stale).

**Kode Saat Ini (baris 1106–1116):**
```javascript
            if (data.status === 'success') {
                showToast(data.message);
                // Update select color
                const selectElement = document.querySelector(`select[onchange="updateParticipantPrivilege(${participantId}, this.value)"]`);
                if (privilege === 'premium') {
                    selectElement.style.backgroundColor = 'rgba(234, 179, 8, 0.1)';
                    selectElement.style.color = '#eab308';
                } else {
                    selectElement.style.backgroundColor = 'rgba(59, 130, 246, 0.1)';
                    selectElement.style.color = '#3b82f6';
                }
            } else {
```

**Ubah Menjadi:**
```javascript
            if (data.status === 'success') {
                showToast(data.message);

                // Sinkronkan state allParticipants agar modal bulk & pagination selalu akurat
                const participantItem = allParticipants.find(p => Number(p.id) === Number(participantId));
                if (participantItem) {
                    participantItem.privilege = privilege;
                }

                // Update select color
                const selectElement = document.querySelector(`select[onchange="updateParticipantPrivilege(${participantId}, this.value)"]`);
                if (selectElement) {
                    if (privilege === 'premium') {
                        selectElement.style.backgroundColor = 'rgba(234, 179, 8, 0.1)';
                        selectElement.style.color = '#eab308';
                    } else {
                        selectElement.style.backgroundColor = 'rgba(59, 130, 246, 0.1)';
                        selectElement.style.color = '#3b82f6';
                    }
                }
            } else {
```

#### Sub-Edit 3.5: Tambahkan Script JS untuk Modal Bulk Privilege
- **Lokasi:** Di bagian akhir blok `<script>` di `resources/views/admin/sessions/show.blade.php`, tepat **setelah** fungsi `submitBulkDeleteParticipants(e)` dan **sebelum** tag penutup `</script>` (sekitar baris 1340).
- **Catatan:** Fungsi `escapeHtmlSafe` sudah ada di bagian Bulk Delete di atasnya, jadi langsung dipanggil tanpa dideklarasikan ulang.

**Tambahkan Kode JavaScript Berikut Tepat Sebelum `</script>`:**
```javascript
    // ======================== BULK UPDATE PRIVILEGE MODAL ========================
    const bulkPrivilegeModal = document.getElementById('bulkPrivilegeModal');
    const bulkPrivilegeSearchInput = document.getElementById('bulkPrivilegeSearchInput');
    const bulkPrivilegeFilter = document.getElementById('bulkPrivilegeFilter');
    const bulkPrivilegeTarget = document.getElementById('bulkPrivilegeTarget');
    const selectedBulkPrivilegeIds = new Set();

    function getSelectedBulkPrivilegeTarget() {
        return bulkPrivilegeTarget?.value === 'general' ? 'general' : 'premium';
    }

    function getFilteredBulkPrivilegeParticipants() {
        const term = (bulkPrivilegeSearchInput?.value || '').trim().toLowerCase();
        const privFilter = bulkPrivilegeFilter?.value || 'all';

        return allParticipants.filter(p => {
            const currentPrivilege = (p.privilege || 'general').toLowerCase();
            if (privFilter !== 'all' && currentPrivilege !== privFilter) {
                return false;
            }

            if (!term) return true;

            const haystack = [
                p.name || '',
                p.access_code || '',
                p.whatsapp || '',
                p.user?.email || ''
            ].join(' ').toLowerCase();

            return haystack.includes(term);
        });
    }

    function renderBulkPrivilegeList() {
        const tbody = document.getElementById('bulkPrivilegeListBody');
        const selectAllCheckbox = document.getElementById('selectAllBulkPrivilege');
        if (!tbody) return;

        const visibleItems = getFilteredBulkPrivilegeParticipants();

        if (!visibleItems.length) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                        ${allParticipants.length === 0 ? 'Belum ada peserta terdaftar pada sesi ini.' : 'Tidak ada peserta yang cocok dengan pencarian/filter.'}
                    </td>
                </tr>
            `;
            if (selectAllCheckbox) selectAllCheckbox.checked = false;
            updateBulkPrivilegeSelectedCount();
            return;
        }

        tbody.innerHTML = visibleItems.map(p => {
            const id = Number(p.id);
            const checked = selectedBulkPrivilegeIds.has(id);
            const roleName = p.user?.role || 'basic';
            const privilege = (p.privilege || 'general');
            const privBg = privilege === 'premium' ? 'rgba(234, 179, 8, 0.12)' : 'rgba(59, 130, 246, 0.1)';
            const privColor = privilege === 'premium' ? '#ca8a04' : '#2563eb';
            const emailHtml = p.user?.email
                ? `<div style="font-size: 0.74rem; color: var(--text-secondary);">${escapeHtmlSafe(p.user.email)}</div>`
                : '';

            return `
                <tr style="background: ${checked ? 'rgba(234, 179, 8, 0.08)' : '#ffffff'}; cursor: pointer;" onclick="if (event.target.type !== 'checkbox') toggleBulkPrivilegeParticipant(${id}, !selectedBulkPrivilegeIds.has(${id}))">
                    <td style="text-align: center;">
                        <input type="checkbox"
                               value="${id}"
                               ${checked ? 'checked' : ''}
                               onchange="toggleBulkPrivilegeParticipant(${id}, this.checked)"
                               style="width: 16px; height: 16px; cursor: pointer;">
                    </td>
                    <td>
                        <code style="background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 3px 7px; border-radius: 4px; font-weight: 700; font-size: 0.8rem;">
                            ${escapeHtmlSafe(p.access_code)}
                        </code>
                    </td>
                    <td>
                        <div style="font-weight: 600; color: var(--text-primary);">${escapeHtmlSafe(p.name)}</div>
                        ${emailHtml}
                        <span class="badge" style="font-size: 0.65rem; background: #f1f5f9; color: #475569; margin-top: 3px;">
                            ${escapeHtmlSafe(roleName.charAt(0).toUpperCase() + roleName.slice(1).replace('_', ' '))}
                        </span>
                    </td>
                    <td style="font-size: 0.84rem;">${escapeHtmlSafe(p.whatsapp || '-')}</td>
                    <td>
                        <span class="badge" style="font-size: 0.72rem; background: ${privBg}; color: ${privColor}; font-weight: 600;">
                            ${escapeHtmlSafe(privilege.charAt(0).toUpperCase() + privilege.slice(1))}
                        </span>
                    </td>
                </tr>
            `;
        }).join('');

        if (selectAllCheckbox) {
            selectAllCheckbox.checked = visibleItems.length > 0 && visibleItems.every(p => selectedBulkPrivilegeIds.has(Number(p.id)));
        }

        updateBulkPrivilegeSelectedCount();
    }

    function toggleBulkPrivilegeParticipant(id, isChecked) {
        const numId = Number(id);
        if (isChecked) {
            selectedBulkPrivilegeIds.add(numId);
        } else {
            selectedBulkPrivilegeIds.delete(numId);
        }
        renderBulkPrivilegeList();
    }

    function toggleSelectAllBulkPrivilege(masterCheckbox) {
        const visibleItems = getFilteredBulkPrivilegeParticipants();
        visibleItems.forEach(p => {
            const id = Number(p.id);
            if (masterCheckbox.checked) {
                selectedBulkPrivilegeIds.add(id);
            } else {
                selectedBulkPrivilegeIds.delete(id);
            }
        });
        renderBulkPrivilegeList();
    }

    function clearBulkPrivilegeSelection() {
        selectedBulkPrivilegeIds.clear();
        renderBulkPrivilegeList();
    }

    function updateBulkPrivilegeSelectedCount() {
        const count = selectedBulkPrivilegeIds.size;
        const target = getSelectedBulkPrivilegeTarget();
        const targetLabel = target === 'premium' ? 'Premium' : 'General';
        const btnColor = target === 'premium' ? '#d97706' : '#2563eb';
        const btnIcon = target === 'premium' ? 'fa-crown' : 'fa-user';

        const countEl = document.getElementById('bulkPrivilegeSelectedCount');
        const submitBtn = document.getElementById('submitBulkPrivilegeBtn');

        if (countEl) {
            countEl.innerText = `${count} peserta dipilih`;
            countEl.style.color = target === 'premium' ? '#b45309' : '#2563eb';
        }
        if (submitBtn) {
            submitBtn.disabled = count === 0;
            submitBtn.style.background = btnColor;
            submitBtn.innerHTML = count > 0
                ? `<i class="fas ${btnIcon}"></i> Ubah ke ${targetLabel} (${count})`
                : `<i class="fas ${btnIcon}"></i> Ubah ke ${targetLabel}`;
        }
    }

    function openBulkPrivilegeModal() {
        if (!bulkPrivilegeModal) return;
        selectedBulkPrivilegeIds.clear();
        if (bulkPrivilegeSearchInput) bulkPrivilegeSearchInput.value = '';
        if (bulkPrivilegeFilter) bulkPrivilegeFilter.value = 'all';
        if (bulkPrivilegeTarget) bulkPrivilegeTarget.value = 'premium';
        renderBulkPrivilegeList();
        bulkPrivilegeModal.classList.add('active');
    }

    function closeBulkPrivilegeModal() {
        if (!bulkPrivilegeModal) return;
        bulkPrivilegeModal.classList.remove('active');
    }

    if (bulkPrivilegeSearchInput) {
        bulkPrivilegeSearchInput.addEventListener('input', renderBulkPrivilegeList);
    }

    if (bulkPrivilegeFilter) {
        bulkPrivilegeFilter.addEventListener('change', renderBulkPrivilegeList);
    }

    if (bulkPrivilegeModal) {
        bulkPrivilegeModal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeBulkPrivilegeModal();
            }
        });
    }

    function submitBulkPrivilegeParticipants(e) {
        e.preventDefault();
        const ids = Array.from(selectedBulkPrivilegeIds);
        if (ids.length === 0) {
            showToast('Pilih minimal 1 peserta untuk diubah privilege-nya.', 'error');
            return;
        }

        const targetPrivilege = getSelectedBulkPrivilegeTarget();
        const targetLabel = targetPrivilege === 'premium' ? 'Premium' : 'General';
        const confirmBtnText = `Ya, Ubah ke ${targetLabel}`;
        const confirmBtnColor = targetPrivilege === 'premium' ? '#d97706' : '#2563eb';
        const confirmMsg = `Yakin ingin mengubah privilege ${ids.length} peserta terpilih menjadi ${targetLabel} pada sesi ujian ini?`;

        customConfirm(confirmMsg, function() {
            const btn = document.getElementById('submitBulkPrivilegeBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
            }

            fetch("{{ route('admin.session-participants.bulk-privilege') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    exam_session_id: {{ (int) $session->id }},
                    privilege: targetPrivilege,
                    participant_ids: ids
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    const updatedIdSet = new Set(ids.map(Number));
                    allParticipants.forEach(p => {
                        if (updatedIdSet.has(Number(p.id))) {
                            p.privilege = targetPrivilege;
                        }
                    });
                    renderParticipants();
                    closeBulkPrivilegeModal();
                    showToast(data.message || `Privilege ${ids.length} peserta berhasil diubah menjadi ${targetLabel}`);
                } else {
                    updateBulkPrivilegeSelectedCount();
                    showToast(data.message || 'Gagal mengubah privilege peserta terpilih', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                updateBulkPrivilegeSelectedCount();
                showToast('Terjadi kesalahan sistem saat mengubah privilege peserta', 'error');
            });
        }, confirmBtnText, confirmBtnColor);
    }
```

#### Checkpoint 2 (Verifikasi View & Tidak Ada Error Compile Blade)
Jalankan perintah berikut:
```bash
php artisan view:clear && php artisan view:cache && php artisan view:clear
```
**Kriteria Lulus:**
- Tidak ada Blade compile error.

---

### Task 4: Buat Automated Feature Test
- **File Baru:** `tests/Feature/ExamSessionParticipantBulkPrivilegeTest.php`
- Buat file baru dengan isi lengkap di bawah ini:

```php
<?php

namespace Tests\Feature;

use App\Models\ExamSession;
use App\Models\ExamSessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ExamSessionParticipantBulkPrivilegeTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $adminSesi;
    protected User $readOnlyAdmin;
    protected User $student1;
    protected User $student2;
    protected User $student3;
    protected ExamSession $sessionA;
    protected ExamSession $sessionB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->adminSesi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Admin Sesi']);
        $this->readOnlyAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Read Only']);
        $this->student1 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
        $this->student2 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Dua']);
        $this->student3 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Tiga']);

        $this->sessionA = ExamSession::create([
            'name' => 'Sesi Tryout A',
            'code' => 'SESIA001',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);

        $this->sessionB = ExamSession::create([
            'name' => 'Sesi Tryout B',
            'code' => 'SESIB001',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);
    }

    public function test_session_detail_page_shows_bulk_privilege_button_and_modal_only_for_writable_roles(): void
    {
        // Superadmin melihat tombol Ubah Privilege Massal & modal
        $this->actingAs($this->superAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertSee('Ubah Privilege Massal')
            ->assertSee('id="bulkPrivilegeModal"', false)
            ->assertSee(route('admin.session-participants.bulk-privilege'), false);

        // Admin Sesi juga melihat tombol Ubah Privilege Massal & modal
        $this->actingAs($this->adminSesi)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertSee('Ubah Privilege Massal')
            ->assertSee('id="bulkPrivilegeModal"', false);

        // Role admin (read-only) TIDAK melihat tombol Ubah Privilege Massal & modal
        $this->actingAs($this->readOnlyAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertDontSee('onclick="openBulkPrivilegeModal()"', false)
            ->assertDontSee('Ubah Privilege Massal')
            ->assertDontSee('id="bulkPrivilegeModal"', false);
    }

    public function test_superadmin_and_admin_sesi_can_bulk_update_privilege_between_general_and_premium(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'general',
            'access_code' => 'PRIV01',
        ]);
        $p2 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'privilege' => 'general',
            'access_code' => 'PRIV02',
        ]);
        $p3 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student3->id,
            'name' => $this->student3->name,
            'whatsapp' => '0833333333',
            'privilege' => 'general',
            'access_code' => 'PRIV03',
        ]);

        Cache::put("admin_session_detail_{$this->sessionA->id}", 'cached_value', 60);

        // 1. Superadmin ubah p1 & p2 ke premium (uji deduplikasi juga, p3 tetap general)
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [$p1->id, $p2->id, $p1->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.privilege', 'premium');

        $this->assertEquals('premium', $p1->fresh()->privilege);
        $this->assertEquals('premium', $p2->fresh()->privilege);
        $this->assertEquals('general', $p3->fresh()->privilege);

        // Pastikan role user di tabel users TIDAK ikut berubah
        $this->assertEquals('basic', $this->student1->fresh()->role);
        $this->assertEquals('basic', $this->student2->fresh()->role);

        // Cache detail sesi harus sudah dibersihkan
        $this->assertFalse(Cache::has("admin_session_detail_{$this->sessionA->id}"));

        // 2. Admin Sesi ubah kembali p1 & p2 dari premium ke general
        Cache::put("admin_session_detail_{$this->sessionA->id}", 'cached_value_2', 60);

        $this->actingAs($this->adminSesi)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'general',
                'participant_ids' => [$p1->id, $p2->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.privilege', 'general');

        $this->assertEquals('general', $p1->fresh()->privilege);
        $this->assertEquals('general', $p2->fresh()->privilege);
        $this->assertEquals('general', $p3->fresh()->privilege);
        $this->assertFalse(Cache::has("admin_session_detail_{$this->sessionA->id}"));
    }

    public function test_bulk_update_privilege_is_idempotent_when_some_participants_already_have_target_privilege(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'premium',
            'access_code' => 'IDEM01',
        ]);
        $p2 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'privilege' => 'general',
            'access_code' => 'IDEM02',
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [$p1->id, $p2->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.privilege', 'premium');

        $this->assertEquals('premium', $p1->fresh()->privilege);
        $this->assertEquals('premium', $p2->fresh()->privilege);
    }

    public function test_authorization_blocks_guest_basic_and_read_only_admin(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'general',
            'access_code' => 'AUTH01',
        ]);

        $payload = [
            'exam_session_id' => $this->sessionA->id,
            'privilege' => 'premium',
            'participant_ids' => [$p1->id],
        ];

        // Guest -> redirect login
        $this->post(route('admin.session-participants.bulk-privilege'), $payload)
            ->assertRedirect(route('login'));

        // Basic -> 403
        $this->actingAs($this->student1)
            ->postJson(route('admin.session-participants.bulk-privilege'), $payload)
            ->assertForbidden();

        // Read-only admin -> 403
        $this->actingAs($this->readOnlyAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), $payload)
            ->assertForbidden();

        $this->assertEquals('general', $p1->fresh()->privilege);
    }

    public function test_validation_rejects_invalid_privilege_empty_ids_and_cross_session_participants(): void
    {
        $pInSessionA = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'privilege' => 'general',
            'access_code' => 'SECA01',
        ]);

        $pInSessionB = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionB->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'privilege' => 'general',
            'access_code' => 'SECB01',
        ]);

        // 1. Array participant_ids kosong -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [],
            ])
            ->assertStatus(422);

        // 2. Nilai privilege tidak valid (bukan general/premium) -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'vip',
                'participant_ids' => [$pInSessionA->id],
            ])
            ->assertStatus(422);

        // 3. Privilege tidak dikirim -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$pInSessionA->id],
            ])
            ->assertStatus(422);

        // 4. ID peserta milik session B dikirim ke session A (Cross-session / IDOR) -> 422 & tidak ada yang berubah
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-privilege'), [
                'exam_session_id' => $this->sessionA->id,
                'privilege' => 'premium',
                'participant_ids' => [$pInSessionA->id, $pInSessionB->id],
            ])
            ->assertStatus(422);

        $this->assertEquals('general', $pInSessionA->fresh()->privilege);
        $this->assertEquals('general', $pInSessionB->fresh()->privilege);
    }
}
```

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan feature test baru bersama test terkait lainnya:

```bash
php artisan test \
  tests/Feature/ExamSessionParticipantBulkPrivilegeTest.php \
  tests/Feature/ExamSessionParticipantBulkDeleteTest.php \
  tests/Feature/AdminRolePermissionTest.php \
  tests/Feature/ParticipantScoreVisibilityTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser
Jalankan server lokal (`php artisan serve`), login sebagai **Superadmin**, lalu uji checklist berikut:

- [ ] **Tombol & Modal Ubah Privilege Massal:**
  1. Buka `http://localhost:8000/admin/sessions/1`.
  2. Pada header section **Daftar Peserta**, pastikan tombol amber **Ubah Privilege Massal** tampil di samping **Hapus Massal**, **Buat Peserta Baru**, dan **Tambah Peserta** tanpa memecah layout.
  3. Klik **Ubah Privilege Massal** $\rightarrow$ modal `#bulkPrivilegeModal` terbuka menampilkan seluruh peserta sesi tersebut beserta badge privilege saat ini (`General` / `Premium`), dan tombol submit awalnya `disabled`.
- [ ] **Target Privilege, Filter & Pencarian Persisten:**
  1. Ubah filter dropdown ke **Hanya General** $\rightarrow$ hanya peserta ber-privilege `General` yang tampil.
  2. Klik **Pilih Semua yang Tampil** $\rightarrow$ counter menampilkan jumlah peserta General yang dipilih.
  3. Ubah dropdown target menjadi **General** lalu kembali ke **Premium** $\rightarrow$ warna dan teks tombol submit ikut berubah dinamis (`Ubah ke General (N)` biru ↔ `Ubah ke Premium (N)` amber).
  4. Uji pencarian nama pertama + centang, lalu ganti pencarian nama kedua + centang $\rightarrow$ pastikan pilihan pertama tetap tersimpan.
  5. Uji tombol **Reset Pilihan** $\rightarrow$ seluruh centang hilang dan tombol submit kembali `disabled`.
- [ ] **Konfirmasi & Update Massal (`General` → `Premium` dan `Premium` → `General`):**
  1. Pilih 2 peserta `General`, set target **Premium**, lalu klik **Ubah ke Premium (2)**.
  2. Pastikan dialog konfirmasi menampilkan tombol amber **Ya, Ubah ke Premium** (bukan tombol merah *Ya, Hapus*).
  3. Klik konfirmasi $\rightarrow$ muncul toast *"Privilege 2 peserta berhasil diubah menjadi Premium"*, modal tertutup, dan dropdown privilege kedua peserta pada tabel **Daftar Peserta** langsung berubah menjadi **Premium** (warna emas).
  4. Refresh halaman (`Cmd+R` / `F5`) $\rightarrow$ perubahan tetap tersimpan di database.
  5. Ulangi dari **Premium** kembali ke **General** $\rightarrow$ dialog menampilkan tombol biru **Ya, Ubah ke General**, setelah konfirmasi kedua peserta kembali menjadi **General** (warna biru).
- [ ] **Sinkronisasi Single Update → Modal Bulk:**
  1. Ubah privilege 1 peserta melalui dropdown satuan di tabel **Daftar Peserta** tanpa refresh halaman.
  2. Buka modal **Ubah Privilege Massal** $\rightarrow$ pastikan badge privilege peserta tersebut di dalam modal sudah menunjukkan status terbaru.
- [ ] **Role Read-Only (`admin`):**
  1. Login sebagai user dengan role `admin` $\rightarrow$ buka `/admin/sessions/1` $\rightarrow$ tombol **Ubah Privilege Massal** tidak tampil, modal tidak di-render, dan tidak ada error JavaScript di browser Console.

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Keliru Mengubah `users.role` Alih-alih `exam_session_participants.privilege`:**
   - *Jebakan:* Mengupdate tabel `users` akan mengubah hak akses global user di seluruh sistem!
   - *Solusi:* Update **hanya** kolom `privilege` pada tabel `exam_session_participants`.
2. **Celah Keamanan Cross-Session (IDOR):**
   - *Jebakan:* Hanya memvalidasi `exists:exam_session_participants,id` tanpa memfilter `exam_session_id`, sehingga peserta sesi lain bisa diubah privilege-nya.
   - *Solusi:* Wajib gunakan `Rule::exists('exam_session_participants', 'id')->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId))` dan `where('exam_session_id', $validatedSessionId)` pada query update.
3. **Tombol Konfirmasi Salah Teks & Warna ("Ya, Hapus" Merah):**
   - *Jebakan:* Memanggil `customConfirm(confirmMsg, callback)` hanya dengan 2 argumen sehingga muncul tombol merah `"Ya, Hapus"` saat mengubah privilege.
   - *Solusi:* Selalu oper argumen ke-3 dan ke-4: `customConfirm(confirmMsg, callback, confirmBtnText, confirmBtnColor)`.
4. **Data Privilege Stale di Modal Saat Diubah via Dropdown Satuan:**
   - *Jebakan:* Mengubah privilege lewat dropdown di tabel tidak memperbarui array `allParticipants`, sehingga ketika membuka modal bulk sesudahnya badge masih menampilkan privilege lama.
   - *Solusi:* Terapkan Sub-Edit 3.4 untuk menyinkronkan `allParticipants` di dalam `updateParticipantPrivilege()`.
5. **JavaScript Error Saat Role `admin` Membuka Halaman:**
   - *Jebakan:* Memasang `.addEventListener(...)` pada `bulkPrivilegeSearchInput`, `bulkPrivilegeFilter`, atau `bulkPrivilegeModal` tanpa mengecek apakah elemen tersebut ada (karena modal dibungkus `@if(auth()->user()->role !== 'admin')`).
   - *Solusi:* Selalu bungkus dengan `if (el) { ... }`.
6. **Duplikasi Fungsi `escapeHtmlSafe` atau Import Controller:**
   - *Jebakan:* Menambahkan ulang `use Illuminate\Support\Facades\DB;` atau `function escapeHtmlSafe(...)` yang sudah ada.
   - *Solusi:* Gunakan ulang import controller dan helper JS `escapeHtmlSafe` yang sudah tersedia di file masing-masing.
7. **Hitungan `updated_count` Berbeda di MySQL vs SQLite:**
   - *Jebakan:* Mengembalikan langsung hasil integer dari `->update(...)` di MySQL dapat mengembalikan `0` bila nilai privilege sudah sama pada detik yang sama.
   - *Solusi:* Hitung jumlah baris yang cocok dengan `(clone $query)->count()` di dalam `DB::transaction` sebelum `$query->update(...)`.
