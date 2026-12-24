# Rencana Implementasi: Fitur Jumlah Pertemuan Classroom (Auto-Decrement Saat Generate & Auto-Increment Saat Hapus Transaksi Presensi)

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan fitur **Jumlah Pertemuan (`total_meetings`)** pada modul Classroom dengan aturan:
1. Pada form **Create Classroom** (`GET /admin/classrooms/create`) dan **Edit Classroom** (`GET /admin/classrooms/{id}/edit`), tambahkan input **Jumlah Pertemuan**, serta tampilkan jumlah pertemuan tersebut pada **Daftar Classroom** (`/admin/classrooms`), **Detail Classroom** (`/admin/classrooms/{id}`), dan **Halaman Setting Jadwal** (`/admin/classrooms/{id}/schedule`).
2. Setiap kali **transaksi presensi (`classroom_attendances`) berhasil di-generate** (baik lewat command harian `classroom:generate-daily-attendances` maupun tombol manual **Generate Absensi Hari Ini**), nilai `total_meetings` pada classroom tersebut **otomatis berkurang 1 (`-1`)**.
3. Setiap kali **transaksi presensi dihapus** (`DELETE /admin/classrooms/{classroomId}/attendances/{attendanceId}` — baik berstatus *Belum Absen* maupun *Sudah Absen*), nilai `total_meetings` pada classroom tersebut **otomatis bertambah 1 (`+1`)**.

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Kolom `total_meetings` WAJIB `UNSIGNED INTEGER NULL` (`nullable`, default `NULL`):**
>    - **Alasan Kritis:** Classroom lama di production dan seluruh 37 automated test eksisting membuat classroom tanpa mengisi `total_meetings`. Jika kolom dibuat `NOT NULL DEFAULT 0` dan generate diblokir saat `0`, seluruh classroom lama & test eksisting akan gagal men-generate presensi!
>    - **Aturan Nilai:**
>      - `NULL` = **Tidak dibatasi / belum diatur**: presensi tetap bisa di-generate tanpa mengurangi apa pun, dan saat transaksi dihapus tetap `NULL` (tidak berubah menjadi `1`).
>      - `>= 1` (misal `12`, `1`) = **Kuota aktif**: saat presensi berhasil di-generate otomatis berkurang 1 (`-1`), dan saat transaksi presensi dihapus otomatis bertambah 1 (`+1`).
>      - `0` = **Kuota habis**: presensi **TIDAK BOLEH** di-generate lagi (tidak boleh menjadi minus `-1`!). Jika salah satu transaksi presensi dihapus saat `0`, otomatis bertambah kembali menjadi `1`.
> 2. **Kepatuhan Standar Skema MySQL (1NF):**
>    - Tambahkan 1 kolom skalar `unsignedInteger('total_meetings')->nullable()` pada tabel `classrooms`. Tidak ada kolom `JSON` atau array.
> 3. **WAJIB Atomic & Aman dari Race Condition (`DB::transaction`):**
>    - **Saat Generate (`ClassroomAttendanceGeneratorService::generateForSchedule`):** Proses cek kuota, cek duplikasi tanggal, `ClassroomAttendance::create()`, dan `decrement('total_meetings', 1)` **WAJIB** berada di dalam satu `DB::transaction` dengan `lockForUpdate()` pada row `classrooms`.
>      - Jika transaksi absensi untuk tanggal tersebut **sudah ada** (duplikat / idempotent) atau gagal `UniqueConstraintViolationException`, `total_meetings` **TIDAK BOLEH** berkurang!
>    - **Saat Hapus Transaksi (`ClassroomScheduleController::destroyAttendance`):** Proses hapus row `classroom_attendances` dan `increment('total_meetings', 1)` **WAJIB** berada di dalam satu `DB::transaction`, dan hanya melakukan `increment` jika `$deletedRows > 0` (mencegah *double increment* jika request hapus dikirim 2 kali secara bersamaan).
> 4. **Hati-hati Nilai `0` di JavaScript & PHP:**
>    - Di JavaScript (`_form.blade.php`), **JANGAN** menulis `Number(val) || null` karena `Number("0") || null` akan mengubah angka `0` menjadi `null`! Gunakan `raw === '' ? null : Number(raw)`.
>    - Di PHP (`ClassroomController`), **JANGAN** menulis `empty($val)` karena `empty("0")` bernilai `true`! Cek secara eksplisit `$raw === null || $raw === ''`.
> 5. **Kompatibilitas Backward di `ClassroomController::update()`:**
>    - Hanya perbarui `total_meetings` jika `$request->exists('total_meetings')`, agar test/caller API lama yang tidak mengirim key `total_meetings` tidak menghapus kuota pertemuan yang sudah ada.
> 6. **JANGAN Lupa `colspan="7"` di `index.blade.php`:**
>    - Menambahkan 1 kolom baru (`PERTEMUAN`) pada tabel daftar classroom mengubah total kolom dari `6` menjadi `7`. Pastikan baris `@empty` di `index.blade.php` ikut diubah menjadi `<td colspan="7" ...>`.
> 7. **TIDAK PERLU Route Baru & TIDAK PERLU Package Baru.**

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (Superadmin)
1. **Create Classroom (`GET /admin/classrooms/create` & `POST /admin/classrooms`):**
   - Superadmin mengisi Nama Class, Deskripsi, **Jumlah Pertemuan** (opsional, angka bulat `>= 0`, misal `12`), Jadwal Jam Kelas, Status Aktif, Mentor, dan Siswa.
   - Setelah disimpan, `classrooms.total_meetings` tersimpan sesuai input (`12`, `0`, atau `null` jika dikosongkan).
2. **List Classroom (`GET /admin/classrooms`):**
   - Tabel daftar classroom memiliki kolom **PERTEMUAN** (di antara kolom `SISWA` dan `STATUS`):
     - Jika `total_meetings > 0` $\rightarrow$ badge teal/indigo: **`12 Pertemuan`**.
     - Jika `total_meetings === 0` $\rightarrow$ badge merah: **`0 Pertemuan`** (menandakan kuota habis).
     - Jika `total_meetings === null` $\rightarrow$ tanda `-`.
3. **Edit Classroom (`GET /admin/classrooms/{id}/edit` & `PUT /admin/classrooms/{id}`):**
   - Input **Jumlah Pertemuan** otomatis terisi nilai terkini dari database (termasuk setelah berkurang/bertambah otomatis).
   - Superadmin dapat menambah/mengubah kuota pertemuan (misal dari `0` menjadi `8`) atau mengosongkannya menjadi `null` (tidak dibatasi).
4. **Generate Presensi (Otomatis Cron & Manual Tombol):**
   - **Cron Harian (`php artisan classroom:generate-daily-attendances`):**
     - Jika `total_meetings` bernilai `12` dan hari tersebut jadwal aktif $\rightarrow$ 1 transaksi `classroom_attendances` dibuat dan `total_meetings` otomatis menjadi `11`.
     - Jika dijalankan ulang di tanggal yang sama (sudah pernah digenerate / idempotent) $\rightarrow$ tidak membuat duplikat dan `total_meetings` **tetap `11`** (tidak berkurang lagi).
     - Jika `total_meetings` bernilai `0` $\rightarrow$ transaksi **tidak** digenerate (masuk hitungan `skipped`) dan `total_meetings` **tetap `0`** (tidak minus).
     - Jika `total_meetings` bernilai `null` $\rightarrow$ transaksi digenerate normal dan `total_meetings` tetap `null`.
   - **Manual Tombol (`POST /admin/classrooms/{id}/schedule/generate-today`):**
     - Jika `total_meetings === 0` $\rightarrow$ gagal dengan flash message error: *"Jumlah pertemuan classroom ini sudah habis (0). Tambahkan jumlah pertemuan di Edit Classroom terlebih dahulu."*
     - Jika `total_meetings > 0` dan berhasil digenerate $\rightarrow$ `total_meetings` berkurang 1 dan tampil flash message sukses.
5. **Hapus Transaksi Presensi (`DELETE /admin/classrooms/{classroomId}/attendances/{attendanceId}`):**
   - Ketika Superadmin menghapus 1 transaksi presensi (misal dari halaman `http://localhost:8000/admin/classrooms/today-schedules`, baik status *Belum Absen* maupun *Sudah Absen*):
     - Row `classroom_attendances` terhapus beserta file storage terkait.
     - Jika `classrooms.total_meetings` **bukan `NULL`** $\rightarrow$ otomatis bertambah `+1` (`11` $\rightarrow$ `12`, atau `0` $\rightarrow$ `1`).
     - Jika `classrooms.total_meetings` bernilai **`NULL`** $\rightarrow$ tetap `NULL`.

### 1.2. Spesifikasi Field & Aturan Validasi

| Field | Tabel & Tipe DB | Input HTML | Aturan Validasi Laravel | Pesan Error (Bahasa Indonesia) |
| :--- | :--- | :--- | :--- | :--- |
| `total_meetings` | `classrooms.total_meetings` (`UNSIGNED INTEGER NULL`) | `<input type="number" min="0" step="1">` | `['nullable', 'integer', 'min:0', 'max:10000']` | `integer`: *"Jumlah pertemuan harus berupa angka bulat."* <br> `min`: *"Jumlah pertemuan tidak boleh kurang dari 0."* <br> `max`: *"Jumlah pertemuan maksimal 10.000."* |

**Matriks Skenario Perubahan Nilai `total_meetings`:**

| Nilai Awal `total_meetings` | Aksi | Hasil Akhir `total_meetings` | Keterangan |
| :--- | :--- | :--- | :--- |
| `12` | Generate presensi (baru) | `11` | Berkurang 1 secara atomic |
| `11` | Generate presensi ulang di tanggal yang sama | `11` | Idempotent, tidak berkurang lagi |
| `1` | Generate presensi (baru) | `0` | Mencapai batas habis (`0`) |
| `0` | Generate presensi | `0` (ditolak / skipped) | Tidak membuat presensi & tidak boleh minus |
| `0` | Hapus 1 transaksi presensi | `1` | Bertambah 1, bisa generate lagi |
| `11` | Hapus 1 transaksi presensi (pending / submitted) | `12` | Bertambah 1 secara atomic |
| `NULL` | Generate presensi (baru) | `NULL` | Tidak dibatasi, tetap `NULL` |
| `NULL` | Hapus 1 transaksi presensi | `NULL` | Tetap `NULL` (tidak berubah menjadi `1`) |

### 1.3. Aturan Hak Akses
- Tidak ada perubahan middleware. Seluruh endpoint tetap khusus **Superadmin** (`AdminMiddleware` + `SuperAdminMiddleware`):
  - Guest $\rightarrow$ redirect login (`302`).
  - Role `basic`, `admin_sesi`, `admin` $\rightarrow$ **`403 Forbidden`**.

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `database/migrations/YYYY_MM_DD_HHMMSS_add_total_meetings_to_classrooms_table.php` | **File Baru** | Menambahkan kolom `unsignedInteger('total_meetings')->nullable()->after('description')` pada tabel `classrooms`. |
| 2 | `app/Models/Classroom.php` | **Edit** | Tambahkan `'total_meetings'` ke `$fillable` dan `'total_meetings' => 'integer'` ke `$casts`. |
| 3 | `app/Http/Controllers/Admin/ClassroomController.php` | **Edit** | Validasi & simpan `total_meetings` pada `store()` dan `update()`, serta sertakan `total_meetings` pada JSON response `show()`. |
| 4 | `app/Services/ClassroomAttendanceGeneratorService.php` | **Edit** | Bungkus proses generate dalam `DB::transaction` + `lockForUpdate()`, tolak generate jika `total_meetings === 0`, dan kurangi `total_meetings` sebanyak `1` jika presensi berhasil dibuat. |
| 5 | `app/Http/Controllers/Admin/ClassroomScheduleController.php` | **Edit** | (a) Tambah pengecekan kuota habis pada `generateToday()` dengan pesan error yang jelas; (b) Pada `destroyAttendance()`, bungkus delete dalam `DB::transaction` dan otomatis `+1` ke `total_meetings` jika `total_meetings !== null` dan row benar-benar terhapus. |
| 6 | `resources/views/admin/classrooms/_form.blade.php` | **Edit** | Tambahkan input **Jumlah Pertemuan** (`number`, min `0`) di Card 1 lengkap dengan pre-fill edit, error span `#error-total_meetings`, dan pengiriman di JS `payload`. |
| 7 | `resources/views/admin/classrooms/index.blade.php` | **Edit** | Tambahkan kolom **PERTEMUAN** di tabel daftar classroom beserta badge status (normal / habis / `-`) dan ubah `colspan="6"` menjadi `colspan="7"`. |
| 8 | `resources/views/admin/classrooms/show.blade.php` | **Edit** | Tambahkan badge **Jumlah Pertemuan** pada kartu ringkasan Detail Classroom. |
| 9 | `resources/views/admin/classrooms/schedule.blade.php` | **Edit** | Tampilkan badge **Sisa Pertemuan** pada header Card 1 (Master Jadwal) agar Superadmin langsung melihat sisa kuota sebelum/sesudah generate. |
| 10 | `tests/Feature/ClassroomTotalMeetingsTest.php` | **File Baru** | Automated Feature Test menyeluruh untuk CRUD `total_meetings`, tampilan di list/detail/schedule, auto-decrement saat generate (cron & manual), blokir saat `0`, idempotensi tidak double-decrement, auto-increment saat delete (pending & submitted), dan perilaku `NULL`. |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

Kerjakan sesuai urutan berikut agar tidak terjadi error kolom belum ada atau logic tidak sinkron:

```text
[Task 1] Migration: tambah kolom total_meetings ke tabel classrooms
    │
    ▼
[Task 2] Model: app/Models/Classroom.php ($fillable & $casts)
    │
    ├────────────────────────────────────────────────────┐
    ▼                                                    ▼
[Task 3] Controller: ClassroomController          [Task 4] Service: ClassroomAttendanceGeneratorService
(store, update, show JSON)                        (lock + cek 0 + create + decrement -1 atomic)
                                                         │
                                                         ▼
                                                  [Task 5] Controller: ClassroomScheduleController
                                                  (generateToday pesan habis + destroyAttendance +1 atomic)
    │                                                    │
    └─────────────────────────┬──────────────────────────┘
                              ▼
             [Checkpoint 1: php -l & jalankan 37 test eksisting]
                              │
    ┌─────────────────────────┼──────────────────────────┐
    ▼                         ▼                          ▼
[Task 6] Form:           [Task 7] List:             [Task 8] Detail & Schedule:
_form.blade.php          index.blade.php            show.blade.php & schedule.blade.php
    │                         │                          │
    └─────────────────────────┼──────────────────────────┘
                              ▼
             [Task 9] Feature Test: ClassroomTotalMeetingsTest.php
                              │
                              ▼
             [Checkpoint Final: php artisan test & QA Manual Browser]
```

---

## 4. Rincian Langkah Implementasi (Step-by-Step)

### Task 1: Buat Migration Penambahan Kolom `total_meetings`

1. Jalankan perintah artisan dari root project:
```bash
php artisan make:migration add_total_meetings_to_classrooms_table --table=classrooms
```

2. Buka file migration baru yang terbuat di `database/migrations/` lalu ganti seluruh isinya menjadi:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->unsignedInteger('total_meetings')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropColumn('total_meetings');
        });
    }
};
```

3. Jalankan migration pada environment database Anda:
```bash
php artisan migrate
```

---

### Task 2: Update Model `app/Models/Classroom.php`

Buka `app/Models/Classroom.php` (sekitar baris **17–25**), lalu ubah `$fillable` dan `$casts` menjadi:

```php
    protected $fillable = [
        'name',
        'description',
        'total_meetings',
        'is_active',
    ];

    protected $casts = [
        'total_meetings' => 'integer',
        'is_active' => 'boolean',
    ];
```

> **Catatan:** Di Laravel Eloquent, cast `'integer'` tetap menjaga nilai `NULL` sebagai `null` (tidak mengubah `null` menjadi `0`), sementara nilai angka akan selalu menjadi tipe `int`.

---

### Task 3: Update `app/Http/Controllers/Admin/ClassroomController.php`

Buka `app/Http/Controllers/Admin/ClassroomController.php` dan lakukan 3 perubahan berikut:

#### 3.1. Update `store()` (sekitar baris **180–260**)
1. Tambahkan aturan validasi `'total_meetings'` di `Validator::make($input, [...])`:
```php
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'total_meetings' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
```
2. Tambahkan pesan error validasi di array pesan kedua `Validator::make`:
```php
            'name.required' => 'Nama class wajib diisi.',
            'total_meetings.integer' => 'Jumlah pertemuan harus berupa angka bulat.',
            'total_meetings.min' => 'Jumlah pertemuan tidak boleh kurang dari 0.',
            'total_meetings.max' => 'Jumlah pertemuan maksimal 10.000.',
```
3. Sebelum `DB::transaction`, parse `total_meetings` secara eksplisit (agar nilai `0` tidak dianggap kosong):
```php
        $rawTotalMeetings = $request->input('total_meetings');
        $totalMeetings = ($rawTotalMeetings === null || $rawTotalMeetings === '')
            ? null
            : (int) $rawTotalMeetings;
```
4. Sertakan `$totalMeetings` pada `use (...)` di `DB::transaction` dan pada `Classroom::create([...])`:
```php
        $classroom = DB::transaction(function () use ($request, $mentorIds, $studentIds, $priorityMentorId, $startTime, $endTime, $totalMeetings) {
            $classroom = Classroom::create([
                'name' => $request->input('name'),
                'description' => $request->input('description'),
                'total_meetings' => $totalMeetings,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);
```

#### 3.2. Update JSON Response pada `show()` (sekitar baris **278–296**)
Tambahkan `'total_meetings' => $classroom->total_meetings,` pada array response JSON di dalam blok `if ($request->ajax() || $request->wantsJson())`:
```php
            return $this->successResponse([
                'id' => $classroom->id,
                'name' => $classroom->name,
                'description' => $classroom->description,
                'total_meetings' => $classroom->total_meetings,
                'is_active' => (bool) $classroom->is_active,
```

#### 3.3. Update `update()` (sekitar baris **365–456**)
1. Tambahkan aturan validasi `'total_meetings'` di `Validator::make($input, [...])`:
```php
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'total_meetings' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['required', 'boolean'],
```
2. Tambahkan pesan error validasi:
```php
            'name.required' => 'Nama class wajib diisi.',
            'total_meetings.integer' => 'Jumlah pertemuan harus berupa angka bulat.',
            'total_meetings.min' => 'Jumlah pertemuan tidak boleh kurang dari 0.',
            'total_meetings.max' => 'Jumlah pertemuan maksimal 10.000.',
```
3. Sebelum `DB::transaction`, cek apakah key `total_meetings` dikirim dalam request (untuk kompatibilitas backward):
```php
        $hasTotalMeetingsField = $request->exists('total_meetings');
        $rawTotalMeetings = $request->input('total_meetings');
        $totalMeetings = ($rawTotalMeetings === null || $rawTotalMeetings === '')
            ? null
            : (int) $rawTotalMeetings;
```
4. Di dalam `DB::transaction` (sertakan `$hasTotalMeetingsField, $totalMeetings` di `use (...)`), ubah blok `$classroom->update([...])` menjadi:
```php
            $classroomUpdateData = [
                'name' => $request->input('name'),
                'description' => $request->input('description'),
                'is_active' => $request->boolean('is_active'),
            ];

            if ($hasTotalMeetingsField) {
                $classroomUpdateData['total_meetings'] = $totalMeetings;
            }

            $classroom->update($classroomUpdateData);
```

---

### Task 4: Update `app/Services/ClassroomAttendanceGeneratorService.php` (Auto-Decrement `-1`)

Buka `app/Services/ClassroomAttendanceGeneratorService.php` dan ganti seluruh isinya menjadi:

```php
<?php

namespace App\Services;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ClassroomAttendanceGeneratorService
{
    /**
     * Generate transaksi absensi untuk semua classroom aktif yang terjadwal pada tanggal tertentu.
     * Hanya men-generate jika kolom hari (is_sunday .. is_saturday) bernilai true
     * dan kuota total_meetings belum habis (NULL atau > 0).
     *
     * @return array{date: string, day_column: string, generated: int, skipped: int}
     */
    public function generateForDate(?CarbonInterface $date = null): array
    {
        $targetDate = ($date ? Carbon::instance($date) : now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $dayColumn = ClassroomSchedule::columnForDate($targetDate);
        $dateString = $targetDate->toDateString();

        $schedules = ClassroomSchedule::with(['classroom.priorityMentors'])
            ->where($dayColumn, true)
            ->whereHas('classroom', fn ($q) => $q->where('is_active', true))
            ->get();

        $generated = 0;
        $skipped = 0;

        foreach ($schedules as $schedule) {
            $created = $this->generateForSchedule($schedule, $targetDate);
            if ($created) {
                $generated++;
            } else {
                $skipped++;
            }
        }

        return [
            'date' => $dateString,
            'day_column' => $dayColumn,
            'generated' => $generated,
            'skipped' => $skipped,
        ];
    }

    /**
     * Generate transaksi absensi untuk 1 jadwal pada tanggal tertentu (idempotent & atomic).
     * - Jika classroom memiliki total_meetings === 0 (kuota habis), tidak men-generate dan mengembalikan false.
     * - Jika berhasil membuat transaksi baru dan total_meetings !== null, otomatis mengurangi total_meetings sebesar 1.
     */
    public function generateForSchedule(ClassroomSchedule $schedule, ?CarbonInterface $date = null): bool
    {
        $targetDate = ($date ? Carbon::instance($date) : now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');

        if (! $schedule->isScheduledForDate($targetDate)) {
            return false;
        }

        if (! $schedule->classroom || ! $schedule->classroom->is_active) {
            return false;
        }

        $dateString = $targetDate->toDateString();

        try {
            return DB::transaction(function () use ($schedule, $dateString): bool {
                // Lock row classroom agar pengecekan kuota & decrement aman dari race condition
                $lockedClassroom = Classroom::where('id', $schedule->classroom_id)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedClassroom || ! $lockedClassroom->is_active) {
                    return false;
                }

                // Jika kuota pertemuan diatur (tidak null) dan sudah habis (<= 0), jangan generate
                if ($lockedClassroom->total_meetings !== null && $lockedClassroom->total_meetings <= 0) {
                    return false;
                }

                $alreadyExists = ClassroomAttendance::where('schedule_id', $schedule->id)
                    ->whereDate('meeting_date', $dateString)
                    ->exists();

                if ($alreadyExists) {
                    return false;
                }

                // Prioritaskan mentor_id pada schedule; jika kosong, fallback ke Mentor Utama (is_priority = true)
                $mentorId = $schedule->mentor_id;
                if (! $mentorId) {
                    $primaryMentor = $lockedClassroom->priorityMentors()->first();
                    $mentorId = $primaryMentor?->id;
                }

                ClassroomAttendance::create([
                    'schedule_id' => $schedule->id,
                    'classroom_id' => $schedule->classroom_id,
                    'mentor_id' => $mentorId,
                    'meeting_date' => $dateString,
                    'start_time' => $schedule->formattedStartTime(),
                    'end_time' => $schedule->formattedEndTime(),
                ]);

                // Kurangi kuota pertemuan sebanyak 1 secara atomic jika total_meetings diatur
                if ($lockedClassroom->total_meetings !== null) {
                    $lockedClassroom->decrement('total_meetings', 1);
                }

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
```

---

### Task 5: Update `app/Http/Controllers/Admin/ClassroomScheduleController.php` (Cek Kuota di `generateToday()` & Auto-Increment `+1` di `destroyAttendance()`)

Buka `app/Http/Controllers/Admin/ClassroomScheduleController.php`:

#### 5.1. Tambahkan Import `DB` di Bagian Atas File (sekitar baris **11–14**)
Tambahkan `use Illuminate\Support\Facades\DB;` tepat di atas `use Illuminate\Support\Facades\Storage;`:
```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
```

#### 5.2. Update `destroyAttendance()` agar Otomatis Menambah `total_meetings` `+1` (sekitar baris **177–215**)
Ganti seluruh blok penghapusan file & `$attendance->delete();` (baris **200–208**) menjadi:

```php
        $zoomPath = $attendance->screenshoot_zoom;
        $materiPath = $attendance->file_materi;

        $deletedRows = DB::transaction(function () use ($classroom, $attendance): int {
            $deleted = ClassroomAttendance::where('id', $attendance->id)
                ->where('classroom_id', $classroom->id)
                ->delete();

            // Jika baris transaksi benar-benar terhapus & classroom memakai kuota pertemuan, kembalikan +1
            if ($deleted > 0) {
                Classroom::where('id', $classroom->id)
                    ->whereNotNull('total_meetings')
                    ->increment('total_meetings', 1);
            }

            return $deleted;
        });

        // Bersihkan file di storage public setelah transaksi DB berhasil commit agar tidak meninggalkan file yatim
        if ($deletedRows > 0) {
            if ($zoomPath) {
                Storage::disk('public')->delete($zoomPath);
            }
            if ($materiPath) {
                Storage::disk('public')->delete($materiPath);
            }
        }
```

#### 5.3. Update `generateToday()` agar Memberi Pesan Error Jelas Saat Kuota Pertemuan Habis (`0`) (sekitar baris **360–373**)
Tepat setelah pengecekan `if (! $classroom->schedule->isScheduledForDate($today))` (baris **364**) dan sebelum `$created = $generator->generateForSchedule(...)`, tambahkan:

```php
        if ($classroom->total_meetings !== null && $classroom->total_meetings <= 0) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $classroom->id)
                ->with('error', 'Jumlah pertemuan classroom ini sudah habis (0). Tambahkan jumlah pertemuan di Edit Classroom terlebih dahulu.');
        }
```

---

### Checkpoint 1: Cek Syntax PHP & Test Eksisting

Jalankan perintah berikut sebelum menyentuh view untuk memastikan tidak ada syntax error dan seluruh 37 test lama tetap hijau:

```bash
php -l app/Models/Classroom.php && \
php -l app/Http/Controllers/Admin/ClassroomController.php && \
php -l app/Http/Controllers/Admin/ClassroomScheduleController.php && \
php -l app/Services/ClassroomAttendanceGeneratorService.php && \
php artisan test \
  tests/Feature/ClassroomModuleTest.php \
  tests/Feature/ClassroomScheduleAttendanceTest.php \
  tests/Feature/AdminClassroomTodaySchedulesTest.php \
  tests/Feature/ClassroomScheduleTimeTest.php
```

Pastikan semua test eksisting **PASS** sebelum lanjut ke Task 6!

---

### Task 6: Update Form Create & Edit Classroom (`resources/views/admin/classrooms/_form.blade.php`)

Buka `resources/views/admin/classrooms/_form.blade.php`:

#### 6.1. Tambahkan Input **Jumlah Pertemuan** di Card 1 ("Informasi Classroom")
Tepat setelah blok `<div class="form-group">` untuk `classroomDescription` (sekitar baris **66**) dan sebelum blok `Jadwal Jam Kelas (WIB)`, sisipkan:

```blade
        <div class="form-group">
            <label for="classroomTotalMeetings">Jumlah Pertemuan <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span></label>
            <input type="number"
                   id="classroomTotalMeetings"
                   name="total_meetings"
                   class="form-input"
                   min="0"
                   max="10000"
                   step="1"
                   value="{{ ($isEdit && $classroom->total_meetings !== null) ? $classroom->total_meetings : '' }}"
                   placeholder="Contoh: 12 (kosongkan jika tidak dibatasi)">
            <small style="color: var(--text-secondary); display: block; margin-top: 4px; font-size: 0.8rem;">
                <i class="fas fa-info-circle" style="margin-right: 4px;"></i>
                Otomatis berkurang <strong>1</strong> setiap kali presensi digenerate, dan bertambah <strong>1</strong> jika transaksi presensi dihapus. Kosongkan jika tidak dibatasi.
            </small>
            <span class="error-msg" id="error-total_meetings" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 4px;"></span>
        </div>
```

#### 6.2. Sertakan `total_meetings` dalam Payload Submit JavaScript (sekitar baris **695–704**)
Temukan baris pembuatan `const payload = { ... };` pada listener `submit`, lalu ubah menjadi:

```javascript
        const totalMeetingsRaw = document.getElementById('classroomTotalMeetings').value.trim();

        const payload = {
            name: document.getElementById('classroomName').value,
            description: document.getElementById('classroomDescription').value,
            total_meetings: totalMeetingsRaw === '' ? null : Number(totalMeetingsRaw),
            is_active: document.getElementById('classroomIsActive').checked,
            start_time: document.getElementById('classroomStartTime').value || null,
            end_time: document.getElementById('classroomEndTime').value || null,
            mentor_ids: Array.from(selectedMentors.keys()),
            priority_mentor_id: priorityMentorId ? Number(priorityMentorId) : null,
            student_ids: Array.from(selectedStudents.keys())
        };
```

> **Perhatian:** Jangan ganti `totalMeetingsRaw === '' ? null : Number(totalMeetingsRaw)` dengan `Number(...) || null` agar input `0` tetap terkirim sebagai angka `0`, bukan `null`!

---

### Task 7: Tampilkan Jumlah Pertemuan di Daftar Classroom (`resources/views/admin/classrooms/index.blade.php`)

Buka `resources/views/admin/classrooms/index.blade.php`:

#### 7.1. Tambahkan Header Kolom `PERTEMUAN` di `<thead>` (sekitar baris **49–51**)
Ubah:
```blade
                    <th style="width: 130px; text-align: center;">SISWA</th>
                    <th style="width: 130px; text-align: center;">STATUS</th>
```
Menjadi:
```blade
                    <th style="width: 130px; text-align: center;">SISWA</th>
                    <th style="width: 140px; text-align: center;">PERTEMUAN</th>
                    <th style="width: 130px; text-align: center;">STATUS</th>
```

#### 7.2. Tambahkan Sel Kolom `PERTEMUAN` di `<tbody>` (tepat setelah sel `SISWA`, sekitar baris **99–104**)
Sisipkan `<td>` berikut setelah sel `{{ number_format($classroom->students_count) }} Siswa`:
```blade
                    <td style="text-align: center;">
                        @if($classroom->total_meetings !== null)
                            @if($classroom->total_meetings > 0)
                                <span class="badge" style="background: rgba(13, 148, 136, 0.12); color: #0f766e; font-weight: 600;">
                                    {{ number_format($classroom->total_meetings) }} Pertemuan
                                </span>
                            @else
                                <span class="badge" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; font-weight: 600;">
                                    0 Pertemuan
                                </span>
                            @endif
                        @else
                            <span style="color: var(--text-secondary); font-size: 0.85rem;">-</span>
                        @endif
                    </td>
```

#### 7.3. Ubah `colspan="6"` Menjadi `colspan="7"` pada Baris `@empty` (sekitar baris **128**)
Ubah:
```blade
                    <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-secondary);">
```
Menjadi:
```blade
                    <td colspan="7" style="text-align: center; padding: 40px; color: var(--text-secondary);">
```

---

### Task 8: Tampilkan Badge Jumlah Pertemuan di Detail Classroom & Halaman Setting Jadwal

#### 8.1. `resources/views/admin/classrooms/show.blade.php` (sekitar baris **38–46**)
Di dalam kartu ringkasan Classroom (tepat setelah badge `{{ number_format($totalStudentsCount) }} Siswa`), tambahkan:
```blade
                @if($classroom->total_meetings !== null)
                    <span class="badge" style="padding: 5px 12px; font-weight: 600; {{ $classroom->total_meetings > 0 ? 'background: rgba(13, 148, 136, 0.12); color: #0f766e;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                        <i class="fas fa-calendar-alt" style="margin-right: 5px;"></i>{{ number_format($classroom->total_meetings) }} Pertemuan
                    </span>
                @endif
```

#### 8.2. `resources/views/admin/classrooms/schedule.blade.php` (sekitar baris **45–50**)
Di dalam Card 1 (`Master Jadwal — {{ $classroom->name }}`), tampilkan badge sisa pertemuan jika `total_meetings !== null`:
```blade
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 4px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Master Jadwal — {{ $classroom->name }}</h3>
        @if($classroom->total_meetings !== null)
            <span class="badge" style="padding: 6px 12px; font-weight: 600; {{ $classroom->total_meetings > 0 ? 'background: rgba(13, 148, 136, 0.12); color: #0f766e;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                <i class="fas fa-calendar-alt" style="margin-right: 5px;"></i>Sisa Kuota: {{ number_format($classroom->total_meetings) }} Pertemuan
            </span>
        @endif
    </div>
```
*(Gantikan baris `<h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Master Jadwal — {{ $classroom->name }}</h3>` yang lama dengan blok di atas.)*

---

### Task 9: Buat Automated Feature Test `tests/Feature/ClassroomTotalMeetingsTest.php`

Buat file baru `tests/Feature/ClassroomTotalMeetingsTest.php` dengan isi lengkap berikut:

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

class ClassroomTotalMeetingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor1;
    protected User $student1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor1 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Pertama']);
        $this->student1 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
    }

    public function test_create_and_edit_classroom_with_total_meetings_and_display_in_list_and_detail(): void
    {
        // Form create menampilkan input total_meetings
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.create'))
            ->assertOk()
            ->assertSee('name="total_meetings"', false);

        // Create classroom dengan total_meetings = 12
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Intensif 12x',
                'description' => 'Paket 12 pertemuan',
                'total_meetings' => 12,
                'is_active' => true,
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor1->id,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $classroom = Classroom::where('name', 'Kelas Intensif 12x')->firstOrFail();
        $this->assertSame(12, $classroom->total_meetings);

        // Tampil di daftar classroom (/admin/classrooms) & detail (/admin/classrooms/{id}) & form edit
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('PERTEMUAN')
            ->assertSee('12 Pertemuan');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', $classroom->id))
            ->assertOk()
            ->assertSee('12 Pertemuan');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.edit', $classroom->id))
            ->assertOk()
            ->assertSee('name="total_meetings"', false)
            ->assertSee('value="12"', false);

        // Edit classroom menjadi total_meetings = 0 (nilai 0 harus tersimpan sebagai 0, bukan null)
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Intensif 12x',
                'description' => 'Paket habis',
                'total_meetings' => 0,
                'is_active' => true,
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor1->id,
                'student_ids' => [],
            ])
            ->assertOk();

        $this->assertSame(0, $classroom->fresh()->total_meetings);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('0 Pertemuan');

        // Edit classroom tanpa key total_meetings (backward compatibility) -> nilai lama tidak hilang
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Intensif Renamed',
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertSame(0, $classroom->fresh()->total_meetings);

        // Edit classroom dengan total_meetings = null -> kembali tidak dibatasi
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Intensif Unlimited',
                'total_meetings' => null,
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertNull($classroom->fresh()->total_meetings);
    }

    public function test_total_meetings_validation_rejects_negative_and_non_integer(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Validasi Kuota',
            'total_meetings' => 5,
            'is_active' => true,
        ]);

        // Nilai negatif ditolak pada store
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Negatif',
                'total_meetings' => -1,
            ])
            ->assertStatus(422);

        // Nilai non-integer ditolak pada store
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas String',
                'total_meetings' => 'dua belas',
            ])
            ->assertStatus(422);

        // Nilai negatif ditolak pada update
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Validasi Kuota',
                'total_meetings' => -5,
                'is_active' => true,
            ])
            ->assertStatus(422);

        $this->assertSame(5, $classroom->fresh()->total_meetings);
    }

    public function test_generating_attendance_decrements_total_meetings_and_stops_at_zero(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Kuota 2',
            'total_meetings' => 2,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'is_monday' => true,
            'is_tuesday' => true,
            'is_wednesday' => true,
        ]);

        // 1. Senin 2026-12-14 -> generate berhasil, kuota 2 -> 1
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 1);
        $this->assertSame(1, $classroom->fresh()->total_meetings);

        // 2. Jalankan ulang di tanggal yang sama (idempotent) -> kuota TETAP 1 (tidak double decrement)
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 1);
        $this->assertSame(1, $classroom->fresh()->total_meetings);

        // 3. Selasa 2026-12-15 -> generate berhasil, kuota 1 -> 0
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-15'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 2);
        $this->assertSame(0, $classroom->fresh()->total_meetings);

        // 4. Rabu 2026-12-16 -> kuota 0 (habis), TIDAK boleh generate & kuota TETAP 0 (tidak minus)
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-16'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 2);
        $this->assertSame(0, $classroom->fresh()->total_meetings);
    }

    public function test_manual_generate_today_decrements_total_meetings_and_shows_error_when_exhausted(): void
    {
        $today = now('Asia/Jakarta');
        $dayColumn = ClassroomSchedule::columnForDate($today);

        // 1. Classroom dengan kuota 1 -> generate manual berhasil, kuota menjadi 0
        $classroom = Classroom::create([
            'name' => 'Kelas Manual Kuota 1',
            'total_meetings' => 1,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            $dayColumn => true,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.classrooms.schedule.generate-today', $classroom->id))
            ->assertRedirect(route('admin.classrooms.schedule.edit', $classroom->id))
            ->assertSessionHas('success');

        $this->assertSame(0, $classroom->fresh()->total_meetings);
        $this->assertDatabaseCount('classroom_attendances', 1);

        // 2. Classroom dengan kuota 0 -> generate manual ditolak dengan flash error kuota habis
        $classroomZero = Classroom::create([
            'name' => 'Kelas Manual Habis',
            'total_meetings' => 0,
            'is_active' => true,
        ]);
        $classroomZero->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        ClassroomSchedule::create([
            'classroom_id' => $classroomZero->id,
            'mentor_id' => $this->mentor1->id,
            $dayColumn => true,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.classrooms.schedule.generate-today', $classroomZero->id))
            ->assertRedirect(route('admin.classrooms.schedule.edit', $classroomZero->id))
            ->assertSessionHas('error', 'Jumlah pertemuan classroom ini sudah habis (0). Tambahkan jumlah pertemuan di Edit Classroom terlebih dahulu.');

        $this->assertSame(0, $classroomZero->fresh()->total_meetings);
        $this->assertDatabaseCount('classroom_attendances', 1);
    }

    public function test_deleting_attendance_transaction_increments_total_meetings_for_pending_and_submitted(): void
    {
        Storage::fake('public');

        $classroom = Classroom::create([
            'name' => 'Kelas Refund Kuota',
            'total_meetings' => 0,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'is_monday' => true,
        ]);

        $pending = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'meeting_date' => '2026-12-14',
            'submitted_at' => null,
        ]);

        $zoomPath = UploadedFile::fake()->image('zoom.png')->store('attendances/zoom', 'public');
        $submitted = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'meeting_date' => '2026-12-15',
            'screenshoot_zoom' => $zoomPath,
            'link_materi' => 'https://drive.google.com/materi',
            'submitted_at' => Carbon::now(),
        ]);

        // 1. Hapus transaksi Belum Absen -> kuota 0 -> 1
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$classroom->id, $pending->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(1, $classroom->fresh()->total_meetings);

        // 2. Hapus transaksi Sudah Absen -> kuota 1 -> 2 & file storage ikut terhapus
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$classroom->id, $submitted->id]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(2, $classroom->fresh()->total_meetings);
        Storage::disk('public')->assertMissing($zoomPath);
    }

    public function test_null_total_meetings_remains_null_on_generate_and_delete(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Tanpa Batas',
            'total_meetings' => null,
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);

        $schedule = ClassroomSchedule::create([
            'classroom_id' => $classroom->id,
            'mentor_id' => $this->mentor1->id,
            'is_monday' => true,
        ]);

        // Generate presensi -> tetap NULL
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertNull($classroom->fresh()->total_meetings);
        $attendance = ClassroomAttendance::where('classroom_id', $classroom->id)->firstOrFail();

        // Hapus transaksi presensi -> tetap NULL (tidak berubah jadi 1)
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.attendances.destroy', [$classroom->id, $attendance->id]))
            ->assertOk();

        $this->assertNull($classroom->fresh()->total_meetings);
    }
}
```

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan seluruh test suite Classroom untuk memastikan semua test lama & baru **100% PASS**:

```bash
php artisan test \
  tests/Feature/ClassroomModuleTest.php \
  tests/Feature/ClassroomScheduleAttendanceTest.php \
  tests/Feature/AdminClassroomTodaySchedulesTest.php \
  tests/Feature/ClassroomScheduleTimeTest.php \
  tests/Feature/ClassroomTotalMeetingsTest.php \
  tests/Feature/ParticipantClassroomActivityTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser
Jalankan server lokal (dan pastikan `php artisan migrate` sudah dijalankan pada MySQL), login sebagai **Superadmin**, lalu uji checklist berikut:

- [ ] **Create Classroom dengan Jumlah Pertemuan:**
  1. Buka `http://localhost:8000/admin/classrooms/create`.
  2. Pastikan muncul input **Jumlah Pertemuan** (`number`, min `0`).
  3. Isi nama kelas, set **Jumlah Pertemuan** = `2`, lalu simpan.
  4. Di `http://localhost:8000/admin/classrooms`, pastikan kolom **PERTEMUAN** menampilkan badge `2 Pertemuan`.
- [ ] **Edit Classroom:**
  1. Buka `http://localhost:8000/admin/classrooms/{id}/edit`.
  2. Pastikan input **Jumlah Pertemuan** terisi `2`.
  3. Ubah menjadi `1`, simpan, lalu cek di daftar classroom berubah menjadi `1 Pertemuan`.
- [ ] **Generate Presensi Mengurangi 1:**
  1. Buka `http://localhost:8000/admin/classrooms/{id}/schedule`.
  2. Aktifkan checkbox hari ini, simpan jadwal, lalu klik **Generate Absensi Hari Ini**.
  3. Pastikan muncul pesan sukses, badge sisa kuota berubah dari `1 Pertemuan` menjadi `0 Pertemuan` (berwarna merah), dan di daftar classroom tampil `0 Pertemuan`.
  4. Jika diuji pada classroom lain dengan kuota `0` dan klik **Generate Absensi Hari Ini** $\rightarrow$ harus muncul pesan error *"Jumlah pertemuan classroom ini sudah habis (0)..."* dan tidak membuat baris presensi baru.
- [ ] **Hapus Transaksi Presensi Menambah 1:**
  1. Buka `http://localhost:8000/admin/classrooms/today-schedules`.
  2. Klik ikon **Hapus (Trash)** pada transaksi presensi classroom yang tadi digenerate (`0 Pertemuan`).
  3. Buka kembali `http://localhost:8000/admin/classrooms` $\rightarrow$ pastikan jumlah pertemuan otomatis kembali menjadi `1 Pertemuan`!
- [ ] **Classroom Tanpa Batas (`NULL`):**
  1. Buat classroom dengan field **Jumlah Pertemuan** dikosongkan.
  2. Di daftar classroom tampil `-`.
  3. Generate presensi & hapus presensi $\rightarrow$ jumlah pertemuan tetap `-` (`NULL`).

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Membuat Kolom `total_meetings` `NOT NULL DEFAULT 0`:**
   - *Jebakan:* Semua classroom lama dan 37 test eksisting otomatis mendapat nilai `0` sehingga seluruh proses generate presensi harian berhenti bekerja.
   - *Solusi:* Wajib `unsignedInteger('total_meetings')->nullable()`.
2. **Double-Decrement Saat Generate Ulang di Tanggal yang Sama:**
   - *Jebakan:* Mengurangi `total_meetings` sebelum cek `$alreadyExists` atau di luar `DB::transaction`, sehingga ketika command cron dijalankan 2 kali atau kena `UniqueConstraintViolationException`, kuota ikut berkurang padahal presensi tidak terbuat.
   - *Solusi:* Bungkus pengecekan `$alreadyExists`, `ClassroomAttendance::create()`, dan `decrement('total_meetings', 1)` dalam **1 `DB::transaction`** dengan `lockForUpdate()`.
3. **Nilai `total_meetings` Menjadi Minus (`-1`) atau Error Unsigned Out-of-Range MySQL:**
   - *Jebakan:* Memanggil `decrement('total_meetings', 1)` ketika nilainya `0`. Di MySQL, kolom `UNSIGNED INT` akan melempar SQL error `Numeric value out of range: 1690 BIGINT UNSIGNED value is out of range`!
   - *Solusi:* Selalu cek `if ($lockedClassroom->total_meetings !== null && $lockedClassroom->total_meetings <= 0) { return false; }` di dalam `DB::transaction` dengan `lockForUpdate()` sebelum `create()` dan `decrement()`.
4. **Double-Increment Saat Hapus Transaksi Presensi:**
   - *Jebakan:* Meng-increment `total_meetings` tanpa mengecek apakah row `classroom_attendances` benar-benar terhapus oleh request ini (misal tombol hapus diklik 2x cepat).
   - *Solusi:* Gunakan `$deleted = ClassroomAttendance::where(...)->delete();` di dalam `DB::transaction`, dan hanya jalankan `increment` jika `$deleted > 0`.
5. **Bug Angka `0` Dianggap Kosong (`null`) di JavaScript / PHP:**
   - *Jebakan:* Menulis `Number(input.value) || null` di JS atau `empty($request->input('total_meetings'))` di PHP akan mengubah `0` menjadi `null`.
   - *Solusi:* Di JS gunakan `raw === '' ? null : Number(raw)`. Di PHP gunakan `$raw === null || $raw === ''`.
6. **Lupa Memperbarui `colspan` di `index.blade.php`:**
   - *Jebakan:* Menambah kolom `PERTEMUAN` di `<thead>` & `<tbody>` tetapi lupa mengubah `<td colspan="6">` pada `@empty`, membuat layout tabel rusak saat belum ada data classroom.
   - *Solusi:* Ubah menjadi `<td colspan="7">`.
7. **Menghapus File Storage Sebelum Transaksi DB Commit:**
   - *Jebakan:* Jika `Storage::disk('public')->delete(...)` dipanggil sebelum `DB::transaction`, lalu transaksi DB gagal/rollback, file bukti sudah terlanjur hilang permanen.
   - *Solusi:* Simpan path file ke variabel dulu, jalankan `DB::transaction`, lalu hapus file di storage hanya setelah transaksi commit dan `$deletedRows > 0`.
