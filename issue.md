# Rencana Implementasi: Fitur Bulk Delete Peserta pada Halaman Detail Sesi Ujian (`/admin/sessions/{id}`)

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan fitur **Bulk Delete (Hapus Massal) Peserta** pada halaman Detail Sesi Ujian (`GET /admin/sessions/{id}`, contoh: `http://localhost:8000/admin/sessions/1`).

Saat tombol **Hapus Massal** diklik pada section **Daftar Peserta**, sistem menampilkan **Modal Pilih Peserta yang Akan Dihapus** dilengkapi fitur pencarian, *Pilih Semua yang Tampil*, *Reset Pilihan*, penghitung jumlah peserta terpilih, konfirmasi keamanan, dan penghapusan massal secara atomic di backend.

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru & tidak perlu install package baru.**
>    - Seluruh tabel anak (`user_answers`, `exam_results`, `participant_questions`, `participant_category_statuses`) sudah memiliki Foreign Key `ON DELETE CASCADE` ke `exam_session_participants`.
> 2. **HANYA Hapus dari Sesi (`exam_session_participants`) — JANGAN Hapus Akun `users`!**
>    - Fitur ini menghapus keikutsertaan peserta dari sesi ujian (`ExamSessionParticipant`), **BUKAN** menghapus akun user dari tabel `users`.
> 3. **Proteksi Keamanan Lintas Sesi (Anti-IDOR):**
>    - Request WAJIB menyertakan `exam_session_id` dan `participant_ids[]`.
>    - Validasi `participant_ids.*` WAJIB memastikan setiap ID benar-benar milik `exam_session_id` tersebut (`Rule::exists('exam_session_participants', 'id')->where('exam_session_id', $sessionId)`).
>    - Query delete WAJIB tetap memfilter `->where('exam_session_id', $sessionId)->whereIn('id', $participantIds)` di dalam `DB::transaction`.
> 4. **Aturan Hak Akses (Konsisten dengan `destroy()` Eksisting):**
>    - Route berada di dalam `AdminMiddleware` (menolak guest `302` dan role `basic` `403`).
>    - Role `admin` (read-only) **DITOLAK (`403 Forbidden`)** di controller, serta tombol & modal Bulk Delete **TIDAK ditampilkan** pada Blade ketika `auth()->user()->role === 'admin'`.
>    - Role `superadmin` dan `admin_sesi` diizinkan (sama seperti `store()`, `storeNewUser()`, dan `destroy()` di `ExamSessionParticipantController`).
> 5. **Gunakan `POST /admin/session-participants/bulk-delete` (Bukan `DELETE` dengan Body):**
>    - Beberapa reverse proxy / Nginx / CDN dapat menghapus request body pada method HTTP `DELETE`. Menggunakan `POST /admin/session-participants/bulk-delete` aman di semua lingkungan sekaligus menghindari bentrok route dengan `DELETE /admin/session-participants/{id}`.
> 6. **WAJIB Bersihkan Cache & Reload Halaman Setelah Hapus:**
>    - Di backend, panggil `Cache::forget("admin_session_detail_{$sessionId}")` setelah penghapusan berhasil (sama seperti `destroy()` eksisting).
>    - Di frontend, setelah berhasil hapus, reload halaman (`setTimeout(() => location.reload(), 600)`) agar **Daftar Peserta**, **Modal Tambah Peserta** (peserta yang dihapus bisa dipilih lagi), dan **Tabel Hasil Penilaian IRT** (yang ikut terhapus cascade) semuanya 100% sinkron.
> 7. **Guard Null Element JS untuk Role `admin` (Read-Only):**
>    - Karena modal `#bulkDeleteModal` hanya di-render untuk `auth()->user()->role !== 'admin'`, seluruh event listener JS terkait modal tersebut WAJIB mengecek `if (el)` terlebih dahulu agar tidak menimbulkan error JavaScript di console saat role `admin` membuka halaman detail sesi.

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (`superadmin` / `admin_sesi`)
1. Pengguna membuka halaman Detail Sesi Ujian: `GET /admin/sessions/{id}` (contoh: `http://localhost:8000/admin/sessions/1`).
2. Pada header card **Daftar Peserta** (di samping tombol **Buat Peserta Baru** dan **Tambah Peserta**), terdapat tombol baru:
   - **Hapus Massal** (ikon `fa-trash-alt`, style merah lembut `background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #dc2626;`).
3. Ketika tombol **Hapus Massal** diklik:
   - Jika belum ada peserta terdaftar (`allParticipants.length === 0`), tampilkan toast peringatan *"Belum ada peserta yang terdaftar pada sesi ini."* (tidak perlu membuka modal kosong) **atau** buka modal dengan pesan kosong (kita izinkan buka modal dengan state kosong agar konsisten dengan modal lain, dan tombol submit tetap `disabled`).
   - Modal **`#bulkDeleteModal`** ("Hapus Peserta Massal dari Sesi") terbuka dan merender daftar peserta dari `allParticipants` (selalu sinkron dengan peserta terbaru, termasuk yang baru dibuat lewat modal *Buat Peserta Baru*).
4. Di dalam modal **Hapus Peserta Massal**:
   - Tersedia kolom pencarian (`#bulkDeleteSearchInput`) untuk menyaring peserta berdasarkan **Nama**, **Kode Akses**, **Email**, atau **WhatsApp**.
   - Tersedia checkbox **Pilih Semua yang Tampil** (`#selectAllBulkDelete`) yang mencentang / menghapus centang seluruh baris yang sedang tampil sesuai filter pencarian.
   - Pilihan disimpan menggunakan JavaScript `Set` (`selectedBulkDeleteIds`), sehingga saat pengguna mencari `"Budi"` lalu mencentang Budi, kemudian mengganti kata kunci ke `"Andi"` dan mencentang Andi, **keduanya tetap terpilih**.
   - Tersedia tombol **Reset Pilihan** dan indikator jumlah **`X peserta dipilih`** (`#bulkDeleteSelectedCount`).
   - Tombol **Hapus Terpilih** (`#submitBulkDeleteBtn`, warna merah `#dc2626`) berstatus `disabled` jika belum ada peserta yang dipilih (`0`).
5. Ketika tombol **Hapus Terpilih** diklik:
   - Muncul dialog konfirmasi `customConfirm(...)`:
     *"Yakin ingin menghapus {N} peserta terpilih dari sesi ujian ini? Data pengerjaan dan hasil ujian peserta tersebut pada sesi ini juga akan terhapus."*
   - Jika dikonfirmasi, frontend mengirim `POST /admin/session-participants/bulk-delete` dengan JSON payload:
     ```json
     {
       "exam_session_id": 1,
       "participant_ids": [10, 12, 15]
     }
     ```
   - Backend memvalidasi, menghapus seluruh baris terpilih di dalam `DB::transaction`, menghapus cache `admin_session_detail_{sessionId}`, dan mengembalikan JSON sukses:
     ```json
     {
       "status": "success",
       "message": "3 peserta berhasil dihapus dari sesi",
       "data": {
         "deleted_count": 3
       }
     }
     ```
   - Frontend menutup modal, menampilkan toast sukses, lalu me-reload halaman setelah 600ms.

### 1.2. Spesifikasi Endpoint & Validasi

| Item | Spesifikasi |
| :--- | :--- |
| **Method & URL** | `POST /admin/session-participants/bulk-delete` |
| **Route Name** | `admin.session-participants.bulk-destroy` |
| **Middleware** | `App\Http\Middleware\AdminMiddleware` |
| **Controller Action** | `App\Http\Controllers\Admin\ExamSessionParticipantController::bulkDestroy` |
| **Role Diizinkan** | `superadmin`, `admin_sesi` (Role `admin` ditolak `403`, `basic` ditolak `403`, guest redirect `302`) |
| **Request Payload** | `exam_session_id` (integer, required), `participant_ids` (array of integer, required, min 1) |

**Aturan Validasi:**
- `exam_session_id`: `['required', 'integer', 'exists:exam_sessions,id']`
- `participant_ids`: `['required', 'array', 'min:1']`
- `participant_ids.*`:
  ```php
  [
      'integer',
      Rule::exists('exam_session_participants', 'id')
          ->where(fn ($q) => $q->where('exam_session_id', $sessionId)),
  ]
  ```
- **Deduplikasi ID:** Sebelum validasi/delete, lakukan `array_values(array_unique(array_map('intval', ...)))` agar ID duplikat tidak menyebabkan hitungan salah.

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `routes/web.php` | **Edit** | Daftarkan route `POST /admin/session-participants/bulk-delete` (`admin.session-participants.bulk-destroy`) di dalam grup `AdminMiddleware`. |
| 2 | `app/Http/Controllers/Admin/ExamSessionParticipantController.php` | **Edit** | Tambahkan method `bulkDestroy(Request $request)` dengan proteksi role `admin` (403), validasi lintas sesi, hapus atomic via `DB::transaction`, dan invalidate cache `admin_session_detail_{id}`. |
| 3 | `resources/views/admin/sessions/show.blade.php` | **Edit** | Tambahkan tombol **Hapus Massal**, modal `#bulkDeleteModal` (dengan search, pilih semua, counter, konfirmasi), styling input modal, dan script JS lengkap. |
| 4 | `tests/Feature/ExamSessionParticipantBulkDeleteTest.php` | **File Baru** | Automated Feature Test untuk hak akses (guest, basic, admin, admin_sesi, superadmin), validasi payload, proteksi lintas sesi (IDOR), hapus massal beserta cascade ke hasil ujian tanpa menghapus akun `users`, dan tampilan tombol/modal di UI. |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

```text
[Task 1] Route: routes/web.php (POST /admin/session-participants/bulk-delete)
    │
    ▼
[Task 2] Controller: app/Http/Controllers/Admin/ExamSessionParticipantController.php (bulkDestroy)
    │
    ▼
[Checkpoint 1: php -l & php artisan route:list]
    │
    ▼
[Task 3] View: resources/views/admin/sessions/show.blade.php (Tombol, Modal & JS Bulk Delete)
    │
    ▼
[Task 4] Feature Test: tests/Feature/ExamSessionParticipantBulkDeleteTest.php
    │
    ▼
[Checkpoint Final: php artisan test & QA Manual di Browser]
```

---

## 4. Rincian Langkah Implementasi (Step-by-Step)

### Task 1: Daftarkan Route Bulk Delete di `routes/web.php`

Buka `routes/web.php` (sekitar baris **77–81**, di dalam grup `Route::middleware(AdminMiddleware::class)`):

Temukan blok:
```php
    Route::post('/admin/session-participants', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'store'])->name('admin.session-participants.store');
    Route::post('/admin/session-participants/new', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'storeNewUser'])->name('admin.session-participants.store-new');
    Route::patch('/admin/session-participants/{id}/privilege', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'updatePrivilege'])->name('admin.session-participants.update-privilege');
    Route::delete('/admin/session-participants/{id}', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'destroy'])->name('admin.session-participants.destroy');
```

Tambahkan route `bulk-delete` tepat di bawah `store-new`:
```php
    Route::post('/admin/session-participants', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'store'])->name('admin.session-participants.store');
    Route::post('/admin/session-participants/new', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'storeNewUser'])->name('admin.session-participants.store-new');
    Route::post('/admin/session-participants/bulk-delete', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'bulkDestroy'])->name('admin.session-participants.bulk-destroy');
    Route::patch('/admin/session-participants/{id}/privilege', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'updatePrivilege'])->name('admin.session-participants.update-privilege');
    Route::delete('/admin/session-participants/{id}', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'destroy'])->name('admin.session-participants.destroy');
```

---

### Task 2: Tambahkan Method `bulkDestroy()` di `app/Http/Controllers/Admin/ExamSessionParticipantController.php`

Buka `app/Http/Controllers/Admin/ExamSessionParticipantController.php`:

#### 2.1. Tambahkan Import `Cache`, `DB`, dan `Rule` di Bagian Atas File (sekitar baris **5–11**)
```php
use App\Http\Controllers\Controller;
use App\Models\ExamSessionParticipant;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
```

#### 2.2. Tambahkan Method `bulkDestroy()` tepat setelah `destroy($id)` (sekitar baris **114**)
```php
    public function bulkDestroy(Request $request)
    {
        if (auth()->user()->role === 'admin') {
            return $this->errorResponse('Akses Ditolak. Role Admin tidak memiliki izin menghapus peserta.', 403);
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
            'participant_ids' => is_array($normalizedIds)
                ? array_map('intval', $normalizedIds)
                : $normalizedIds,
        ];

        $validator = Validator::make($payload, [
            'exam_session_id' => ['required', 'integer', 'exists:exam_sessions,id'],
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => [
                'integer',
                Rule::exists('exam_session_participants', 'id')
                    ->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId)),
            ],
        ], [
            'exam_session_id.required' => 'Sesi ujian wajib ditentukan.',
            'exam_session_id.exists' => 'Sesi ujian tidak ditemukan.',
            'participant_ids.required' => 'Pilih minimal 1 peserta yang akan dihapus.',
            'participant_ids.min' => 'Pilih minimal 1 peserta yang akan dihapus.',
            'participant_ids.*.exists' => 'Terdapat peserta yang tidak terdaftar pada sesi ujian ini.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $validatedSessionId = (int) $payload['exam_session_id'];
        $participantIds = $payload['participant_ids'];

        $deletedCount = DB::transaction(function () use ($validatedSessionId, $participantIds): int {
            return ExamSessionParticipant::where('exam_session_id', $validatedSessionId)
                ->whereIn('id', $participantIds)
                ->delete();
        });

        if ($deletedCount > 0) {
            Cache::forget("admin_session_detail_{$validatedSessionId}");
        }

        return $this->successResponse([
            'deleted_count' => $deletedCount,
        ], "{$deletedCount} peserta berhasil dihapus dari sesi");
    }
```

> **Catatan:** Jangan hapus akun di tabel `users`! Query `ExamSessionParticipant::where(...)->delete()` hanya menghapus pendaftaran peserta pada sesi tersebut beserta data terkait sesi via FK cascade (`user_answers`, `exam_results`, `participant_questions`, `participant_category_statuses`).

---

### Checkpoint 1: Cek Syntax PHP & Route

```bash
php -l app/Http/Controllers/Admin/ExamSessionParticipantController.php && \
php artisan route:list --name=admin.session-participants.bulk-destroy
```

Pastikan tidak ada syntax error dan route `POST admin/session-participants/bulk-delete` tampil pada `route:list`.

---

### Task 3: Tambahkan Tombol, Modal, CSS, & JS Bulk Delete di `resources/views/admin/sessions/show.blade.php`

Buka `resources/views/admin/sessions/show.blade.php` dan lakukan 4 perubahan berikut:

#### 3.1. Tambahkan Selector `#bulkDeleteModal` pada `<style>` (baris **17–26**)
Ubah:
```css
    #participantModal .form-input,
    #newUserModal .form-input,
    #participantModal select.form-input,
    #newUserModal select.form-input,
    #participantModal input,
    #newUserModal input {
        background: #ffffff !important;
        color: #0f172a !important;
        border: 1px solid var(--glass-border) !important;
    }
```
Menjadi:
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

#### 3.2. Tambahkan Tombol **Hapus Massal** di Header Daftar Peserta (baris **178–185**)
Di dalam blok `@if(auth()->user()->role !== 'admin')`, tambahkan tombol **Hapus Massal**:
```blade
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
```

#### 3.3. Tambahkan Markup Modal `#bulkDeleteModal` (tepat sebelum `@endif` pada baris **387**, setelah `#newUserModal`)
```blade
<!-- Bulk Delete Participants Modal -->
<div class="modal-overlay" id="bulkDeleteModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 760px; width: 92%;">
        <div class="modal-header">
            <div>
                <h3 style="margin: 0; color: #dc2626;"><i class="fas fa-trash-alt" style="margin-right: 8px;"></i>Hapus Peserta Massal</h3>
                <p style="font-size: 0.82rem; color: var(--text-secondary); margin: 4px 0 0 0;">
                    Pilih peserta yang ingin dihapus dari sesi <strong>{{ $session->name }}</strong>. Akun user tidak akan terhapus.
                </p>
            </div>
            <button type="button" class="close-modal" onclick="closeBulkDeleteModal()">&times;</button>
        </div>

        <div style="margin-bottom: 16px;">
            <div style="position: relative; margin-bottom: 14px;">
                <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text"
                       id="bulkDeleteSearchInput"
                       class="form-input"
                       placeholder="Cari nama, kode akses, email, atau WhatsApp peserta..."
                       style="padding-left: 44px; margin-bottom: 0;">
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 0 8px; flex-wrap: wrap; gap: 10px;">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 0.9rem; cursor: pointer; margin-bottom: 0;">
                    <input type="checkbox" id="selectAllBulkDelete" onchange="toggleSelectAllBulkDelete(this)">
                    <span>Pilih Semua yang Tampil</span>
                </label>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <button type="button" onclick="clearBulkDeleteSelection()" style="background: none; border: none; color: var(--text-secondary); font-size: 0.82rem; cursor: pointer; text-decoration: underline;">
                        Reset Pilihan
                    </button>
                    <div id="bulkDeleteSelectedCount" style="font-size: 0.85rem; color: #dc2626; font-weight: 600;">0 peserta dipilih</div>
                </div>
            </div>
        </div>

        <form id="bulkDeleteForm" onsubmit="submitBulkDeleteParticipants(event)">
            <div style="max-height: 380px; overflow-y: auto; border: 1px solid var(--glass-border); border-radius: 12px; margin-bottom: 20px;">
                <div class="table-responsive">
                    <table class="data-table" style="margin-bottom: 0;">
                        <thead>
                            <tr>
                                <th style="width: 50px; text-align: center;">PILIH</th>
                                <th style="width: 120px;">KODE AKSES</th>
                                <th>NAMA PESERTA</th>
                                <th style="width: 140px;">WHATSAPP</th>
                                <th style="width: 100px;">PRIVILEGE</th>
                            </tr>
                        </thead>
                        <tbody id="bulkDeleteListBody">
                            <!-- Rendered dynamically by JS from allParticipants -->
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-primary);" onclick="closeBulkDeleteModal()">Batal</button>
                <button type="submit" class="btn-primary" id="submitBulkDeleteBtn" style="background: #dc2626;" disabled>
                    <i class="fas fa-trash-alt"></i> Hapus Terpilih
                </button>
            </div>
        </form>
    </div>
</div>
```

#### 3.4. Tambahkan Logika JavaScript Bulk Delete di `@push('scripts')` (sebelum penutup `</script>`, sekitar baris **1053**)
Tambahkan blok JavaScript berikut (dilengkapi helper `escapeHtml`, `Set` untuk menyimpan pilihan lintas pencarian, dan null-check agar aman untuk role `admin`):

```javascript
    // ======================== BULK DELETE PARTICIPANTS MODAL ========================
    const bulkDeleteModal = document.getElementById('bulkDeleteModal');
    const bulkDeleteSearchInput = document.getElementById('bulkDeleteSearchInput');
    const selectedBulkDeleteIds = new Set();

    function escapeHtmlSafe(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getFilteredBulkDeleteParticipants() {
        const term = (bulkDeleteSearchInput?.value || '').trim().toLowerCase();
        if (!term) return allParticipants;

        return allParticipants.filter(p => {
            const haystack = [
                p.name || '',
                p.access_code || '',
                p.whatsapp || '',
                p.user?.email || ''
            ].join(' ').toLowerCase();
            return haystack.includes(term);
        });
    }

    function renderBulkDeleteList() {
        const tbody = document.getElementById('bulkDeleteListBody');
        const selectAllCheckbox = document.getElementById('selectAllBulkDelete');
        if (!tbody) return;

        const visibleItems = getFilteredBulkDeleteParticipants();

        if (!visibleItems.length) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                        ${allParticipants.length === 0 ? 'Belum ada peserta terdaftar pada sesi ini.' : 'Tidak ada peserta yang cocok dengan pencarian.'}
                    </td>
                </tr>
            `;
            if (selectAllCheckbox) selectAllCheckbox.checked = false;
            updateBulkDeleteSelectedCount();
            return;
        }

        tbody.innerHTML = visibleItems.map(p => {
            const id = Number(p.id);
            const checked = selectedBulkDeleteIds.has(id);
            const roleName = p.user?.role || 'basic';
            const privilege = (p.privilege || 'general');
            const privBg = privilege === 'premium' ? 'rgba(234, 179, 8, 0.12)' : 'rgba(59, 130, 246, 0.1)';
            const privColor = privilege === 'premium' ? '#ca8a04' : '#2563eb';
            const emailHtml = p.user?.email
                ? `<div style="font-size: 0.74rem; color: var(--text-secondary);">${escapeHtmlSafe(p.user.email)}</div>`
                : '';

            return `
                <tr style="background: ${checked ? 'rgba(239, 68, 68, 0.05)' : '#ffffff'}; cursor: pointer;" onclick="if (event.target.type !== 'checkbox') toggleBulkDeleteParticipant(${id}, !selectedBulkDeleteIds.has(${id}))">
                    <td style="text-align: center;">
                        <input type="checkbox"
                               value="${id}"
                               ${checked ? 'checked' : ''}
                               onchange="toggleBulkDeleteParticipant(${id}, this.checked)"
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
            selectAllCheckbox.checked = visibleItems.length > 0 && visibleItems.every(p => selectedBulkDeleteIds.has(Number(p.id)));
        }

        updateBulkDeleteSelectedCount();
    }

    function toggleBulkDeleteParticipant(id, isChecked) {
        const numId = Number(id);
        if (isChecked) {
            selectedBulkDeleteIds.add(numId);
        } else {
            selectedBulkDeleteIds.delete(numId);
        }
        renderBulkDeleteList();
    }

    function toggleSelectAllBulkDelete(masterCheckbox) {
        const visibleItems = getFilteredBulkDeleteParticipants();
        visibleItems.forEach(p => {
            const id = Number(p.id);
            if (masterCheckbox.checked) {
                selectedBulkDeleteIds.add(id);
            } else {
                selectedBulkDeleteIds.delete(id);
            }
        });
        renderBulkDeleteList();
    }

    function clearBulkDeleteSelection() {
        selectedBulkDeleteIds.clear();
        renderBulkDeleteList();
    }

    function updateBulkDeleteSelectedCount() {
        const count = selectedBulkDeleteIds.size;
        const countEl = document.getElementById('bulkDeleteSelectedCount');
        const submitBtn = document.getElementById('submitBulkDeleteBtn');

        if (countEl) {
            countEl.innerText = `${count} peserta dipilih`;
        }
        if (submitBtn) {
            submitBtn.disabled = count === 0;
            submitBtn.innerHTML = count > 0
                ? `<i class="fas fa-trash-alt"></i> Hapus Terpilih (${count})`
                : `<i class="fas fa-trash-alt"></i> Hapus Terpilih`;
        }
    }

    function openBulkDeleteModal() {
        if (!bulkDeleteModal) return;
        selectedBulkDeleteIds.clear();
        if (bulkDeleteSearchInput) bulkDeleteSearchInput.value = '';
        renderBulkDeleteList();
        bulkDeleteModal.classList.add('active');
    }

    function closeBulkDeleteModal() {
        if (!bulkDeleteModal) return;
        bulkDeleteModal.classList.remove('active');
    }

    if (bulkDeleteSearchInput) {
        bulkDeleteSearchInput.addEventListener('input', renderBulkDeleteList);
    }

    if (bulkDeleteModal) {
        bulkDeleteModal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeBulkDeleteModal();
            }
        });
    }

    function submitBulkDeleteParticipants(e) {
        e.preventDefault();
        const ids = Array.from(selectedBulkDeleteIds);
        if (ids.length === 0) {
            showToast('Pilih minimal 1 peserta untuk dihapus.', 'error');
            return;
        }

        const confirmMsg = `Yakin ingin menghapus ${ids.length} peserta terpilih dari sesi ujian ini? Data pengerjaan dan hasil ujian peserta tersebut pada sesi ini juga akan terhapus.`;

        customConfirm(confirmMsg, function() {
            const btn = document.getElementById('submitBulkDeleteBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menghapus...';
            }

            fetch("{{ route('admin.session-participants.bulk-destroy') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    exam_session_id: {{ (int) $session->id }},
                    participant_ids: ids
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    closeBulkDeleteModal();
                    showToast(data.message || `${ids.length} peserta berhasil dihapus dari sesi`);
                    setTimeout(() => location.reload(), 600);
                } else {
                    updateBulkDeleteSelectedCount();
                    showToast(data.message || 'Gagal menghapus peserta terpilih', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                updateBulkDeleteSelectedCount();
                showToast('Terjadi kesalahan sistem saat menghapus peserta', 'error');
            });
        });
    }
```

---

### Task 4: Buat Automated Feature Test `tests/Feature/ExamSessionParticipantBulkDeleteTest.php`

Buat file baru `tests/Feature/ExamSessionParticipantBulkDeleteTest.php` dengan isi lengkap berikut:

```php
<?php

namespace Tests\Feature;

use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\ExamSessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ExamSessionParticipantBulkDeleteTest extends TestCase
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

    public function test_session_detail_page_shows_bulk_delete_button_and_modal_only_for_writable_roles(): void
    {
        // Superadmin melihat tombol Hapus Massal & modal
        $this->actingAs($this->superAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertSee('Hapus Massal')
            ->assertSee('id="bulkDeleteModal"', false)
            ->assertSee(route('admin.session-participants.bulk-destroy'), false);

        // Role admin (read-only) TIDAK melihat tombol Hapus Massal & modal
        $this->actingAs($this->readOnlyAdmin)
            ->get(route('admin.sessions.show', $this->sessionA->id))
            ->assertOk()
            ->assertDontSee('openBulkDeleteModal()')
            ->assertDontSee('id="bulkDeleteModal"', false);
    }

    public function test_superadmin_and_admin_sesi_can_bulk_delete_selected_participants_without_deleting_users(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'access_code' => 'CODE01',
        ]);
        $p2 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'access_code' => 'CODE02',
        ]);
        $p3 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student3->id,
            'name' => $this->student3->name,
            'whatsapp' => '0833333333',
            'access_code' => 'CODE03',
        ]);

        // Hasil ujian milik p1 (harus ikut terhapus cascade)
        ExamResult::create([
            'exam_session_id' => $this->sessionA->id,
            'participant_id' => $p1->id,
            'total_correct' => 10,
            'total_incorrect' => 5,
            'total_blank' => 0,
            'score' => 66.7,
            'irt_score' => 550,
        ]);

        Cache::put("admin_session_detail_{$this->sessionA->id}", 'cached_value', 60);

        // Superadmin hapus p1 & p2 sekaligus (p3 tetap dipertahankan)
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$p1->id, $p2->id, $p1->id], // uji deduplikasi juga
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.deleted_count', 2);

        $this->assertDatabaseMissing('exam_session_participants', ['id' => $p1->id]);
        $this->assertDatabaseMissing('exam_session_participants', ['id' => $p2->id]);
        $this->assertDatabaseHas('exam_session_participants', ['id' => $p3->id]);
        $this->assertDatabaseMissing('exam_results', ['participant_id' => $p1->id]);

        // Akun users TIDAK boleh ikut terhapus
        $this->assertDatabaseHas('users', ['id' => $this->student1->id]);
        $this->assertDatabaseHas('users', ['id' => $this->student2->id]);

        // Cache detail sesi harus sudah dibersihkan
        $this->assertFalse(Cache::has("admin_session_detail_{$this->sessionA->id}"));

        // Admin Sesi juga dapat menghapus p3
        $this->actingAs($this->adminSesi)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$p3->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 1);

        $this->assertDatabaseMissing('exam_session_participants', ['id' => $p3->id]);
    }

    public function test_authorization_blocks_guest_basic_and_read_only_admin(): void
    {
        $p1 = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'access_code' => 'AUTH01',
        ]);

        $payload = [
            'exam_session_id' => $this->sessionA->id,
            'participant_ids' => [$p1->id],
        ];

        // Guest -> redirect login
        $this->post(route('admin.session-participants.bulk-destroy'), $payload)
            ->assertRedirect(route('login'));

        // Basic -> 403
        $this->actingAs($this->student1)
            ->postJson(route('admin.session-participants.bulk-destroy'), $payload)
            ->assertForbidden();

        // Read-only admin -> 403
        $this->actingAs($this->readOnlyAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), $payload)
            ->assertForbidden();

        $this->assertDatabaseHas('exam_session_participants', ['id' => $p1->id]);
    }

    public function test_validation_rejects_empty_ids_and_cross_session_participants(): void
    {
        $pInSessionA = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionA->id,
            'user_id' => $this->student1->id,
            'name' => $this->student1->name,
            'whatsapp' => '0811111111',
            'access_code' => 'SECA01',
        ]);

        $pInSessionB = ExamSessionParticipant::create([
            'exam_session_id' => $this->sessionB->id,
            'user_id' => $this->student2->id,
            'name' => $this->student2->name,
            'whatsapp' => '0822222222',
            'access_code' => 'SECB01',
        ]);

        // 1. Array kosong -> 422
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [],
            ])
            ->assertStatus(422);

        // 2. ID peserta milik session B dikirim ke session A (Cross-session / IDOR) -> 422 & tidak ada yang terhapus
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.session-participants.bulk-destroy'), [
                'exam_session_id' => $this->sessionA->id,
                'participant_ids' => [$pInSessionA->id, $pInSessionB->id],
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('exam_session_participants', ['id' => $pInSessionA->id]);
        $this->assertDatabaseHas('exam_session_participants', ['id' => $pInSessionB->id]);
    }
}
```

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan feature test baru bersama test sesi ujian eksisting:

```bash
php artisan test \
  tests/Feature/ExamSessionParticipantBulkDeleteTest.php \
  tests/Feature/ExamSessionIrtConfigurationTest.php \
  tests/Feature/ExamSessionScoreDisplayTest.php \
  tests/Feature/ExamSessionQuestionLockTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser
Jalankan server lokal (`php artisan serve`), login sebagai **Superadmin**, lalu uji checklist berikut:

- [ ] **Tombol & Modal Bulk Delete:**
  1. Buka `http://localhost:8000/admin/sessions/1`.
  2. Pada section **Daftar Peserta**, pastikan tombol merah **Hapus Massal** tampil di samping **Buat Peserta Baru** dan **Tambah Peserta**.
  3. Klik **Hapus Massal** $\rightarrow$ modal terbuka menampilkan seluruh peserta terdaftar di sesi tersebut, tombol **Hapus Terpilih** awalnya `disabled`.
- [ ] **Pencarian & Pilihan Persisten:**
  1. Cari peserta pertama via kolom pencarian di modal $\rightarrow$ centang peserta tersebut (`1 peserta dipilih`).
  2. Ubah kata kunci pencarian ke peserta kedua $\rightarrow$ centang peserta kedua (`2 peserta dipilih`, peserta pertama tetap terpilih).
  3. Uji checkbox **Pilih Semua yang Tampil** dan tombol **Reset Pilihan**.
- [ ] **Konfirmasi & Penghapusan:**
  1. Pilih 2 peserta lalu klik **Hapus Terpilih (2)** $\rightarrow$ muncul dialog konfirmasi `customConfirm`.
  2. Klik konfirmasi $\rightarrow$ muncul toast *"2 peserta berhasil dihapus dari sesi"*, halaman reload, kedua peserta hilang dari **Daftar Peserta**, namun akun mereka tetap ada di menu **Peserta** (`/admin/participants`) dan bisa ditambahkan kembali lewat **Tambah Peserta**.
- [ ] **Role Read-Only (`admin`):**
  1. Login sebagai user dengan role `admin` $\rightarrow$ buka `/admin/sessions/1` $\rightarrow$ tombol **Hapus Massal** tidak tampil dan tidak ada error di browser Console.

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Menghapus Akun di Tabel `users` Alih-alih `exam_session_participants`:**
   - *Jebakan:* Menghapus `User::whereIn(...)` akan menghapus akun siswa secara permanen dari seluruh sistem dan sesi ujian lain!
   - *Solusi:* Hapus **hanya** dari `ExamSessionParticipant::where('exam_session_id', ...)->whereIn('id', ...)->delete()`.
2. **Celah Keamanan Cross-Session (IDOR):**
   - *Jebakan:* Hanya memvalidasi `exists:exam_session_participants,id` tanpa memfilter `exam_session_id`. Akibatnya peserta dari sesi ujian lain bisa ikut terhapus jika payload dimodifikasi.
   - *Solusi:* Wajib pakai `Rule::exists('exam_session_participants', 'id')->where(fn ($q) => $q->where('exam_session_id', (int) $sessionId))` dan `where('exam_session_id', $validatedSessionId)` pada query delete.
3. **Hilangnya Pilihan Checkbox Saat Menggunakan Search di Modal:**
   - *Jebakan:* Merender ulang `<tbody>` saat mengetik di search box tanpa menyimpan ID terpilih ke `Set`, membuat centang sebelumnya hilang setiap kali kata kunci berubah.
   - *Solusi:* Simpan ID terpilih di `const selectedBulkDeleteIds = new Set()`.
4. **JavaScript Error Saat Role `admin` Membuka Halaman:**
   - *Jebakan:* Memanggil `document.getElementById('bulkDeleteSearchInput').addEventListener(...)` tanpa mengecek apakah elemen tersebut ada (karena modal dibungkus `@if(auth()->user()->role !== 'admin')`).
   - *Solusi:* Selalu bungkus dengan `if (bulkDeleteSearchInput) { ... }` dan `if (bulkDeleteModal) { ... }`.
5. **Lupa Invalidate Cache `admin_session_detail_{id}`:**
   - *Jebakan:* Data lama masih terbaca dari cache.
   - *Solusi:* Panggil `Cache::forget("admin_session_detail_{$validatedSessionId}")` setelah `$deletedCount > 0`.
