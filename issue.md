# Rencana Implementasi: Fitur Jadwal & Absensi Mentor Classroom

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk membangun fitur **Jadwal Master Classroom**, **Auto-Generate Transaksi Absensi Harian (00:00 WIB)**, **Penggantian Mentor oleh Superadmin**, serta **Notifikasi & Form Absensi Mentor (Admin Sesi)**.

> **Penting:** Ikuti langkah secara berurutan dari **Langkah 1** sampai **Langkah 11**. Pastikan seluruh aturan validasi (role, keanggotaan `classroom_mentor`, lock `mentor_id` setelah absen, dan aturan *either/or* `file_materi` vs `link_materi`) serta automated test dijalankan hingga seluruh test suite **PASS**.

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Bisnis Utama
1. **Setting Jadwal oleh Superadmin:**
   - Pada halaman detail Classroom (`/admin/classrooms/{id}`), Superadmin memiliki tombol **"Setting Jadwal"** yang membuka halaman baru (`/admin/classrooms/{id}/schedule`).
   - Superadmin menentukan **Default Mentor** (secara default memilih **Mentor Utama** / `is_priority = true` dari `classroom_mentor`) dan mencentang hari-hari aktif (`is_sunday` s/d `is_saturday`).
2. **Auto-Generate Transaksi Absensi Harian (00:00 WIB):**
   - Setiap hari tepat pukul **00:00 WIB (`Asia/Jakarta`)**, Laravel Scheduler menjalankan command `classroom:generate-daily-attendances`.
   - Command mengecek seluruh `classroom_schedules` dari classroom yang aktif (`classrooms.is_active = true`).
   - Jika kolom hari untuk hari ini bernilai **`true`** (misal hari Senin $\rightarrow$ `is_monday = true`), sistem membuat 1 baris baru di tabel `classroom_attendances` untuk `meeting_date` hari ini (idempotent — tidak membuat duplikat bila sudah ada).
   - Jika kolom hari untuk hari ini bernilai **`false`**, sistem **TIDAK** membuat baris absensi.
   - Superadmin juga disediakan tombol opsional **"Generate Absensi Hari Ini"** di halaman jadwal agar bisa langsung memicu pembuatan absensi hari ini setelah pertama kali menyetting jadwal tanpa harus menunggu jam 00:00.
3. **Penggantian Mentor oleh Superadmin (Sebelum Absen):**
   - Di halaman jadwal/absensi Classroom, Superadmin dapat mengganti `mentor_id` pada suatu baris pertemuan di `classroom_attendances`.
   - **Syarat 1:** Mentor pengganti **WAJIB** terdaftar pada tabel `classroom_mentor` milik classroom tersebut.
   - **Syarat 2:** Hanya boleh diganti selama mentor **BELUM submit absensi** (`submitted_at === null`). Jika mentor sudah submit absensi (`submitted_at !== null`), `mentor_id` **TERKUNCI** dan tidak bisa diubah lagi (backend menolak dengan HTTP **422**).
4. **Pemberitahuan & Form Absensi di Role Admin Sesi (Mentor):**
   - Ketika `admin_sesi` memiliki jadwal di `classroom_attendances` yang belum disubmit (`submitted_at === null`, untuk hari ini maupun hari sebelumnya yang tertunda):
     - Muncul **Banner Pemberitahuan Absensi** di **Dashboard Admin Sesi** (`/admin-sesi`) beserta tombol langsung **"Isi Absensi"**.
     - Muncul section **Jadwal & Absensi Pertemuan** pada halaman Detail Classroom (`/admin-sesi/classrooms/{id}`) lengkap dengan tombol **"Isi Absensi"** yang membuka halaman form absensi (`/admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}`).
   - **Aturan Form Absensi:**
     - `meeting_date`: otomatis terisi sesuai tanggal pertemuan (read-only; tidak boleh diubah user).
     - `screenshoot_zoom`: file gambar upload (**WAJIB**, format `jpg/jpeg/png/webp`, maks 5 MB).
     - `file_materi`: file upload (**Opsional**, format `pdf/doc/docx/ppt/pptx/xls/xlsx/zip`, maks 10 MB).
     - `link_materi`: teks URL (**Opsional**, valid URL).
     - `link_record_zoom`: teks URL rekaman Zoom (**Opsional**, valid URL).
     - **Aturan Wajib Salah Satu:** Minimal salah satu dari `file_materi` **ATAU** `link_materi` **WAJIB diisi**. Jika `file_materi` diisi, `link_materi` tidak wajib; jika `link_materi` diisi, `file_materi` tidak wajib; keduanya juga boleh diisi sekaligus; jika keduanya kosong $\rightarrow$ validasi gagal (`422`).

---

## 2. Desain Skema Database & Relasi (Normalisasi 1NF)

> **Aturan Skema MySQL:** Semua kolom hari disimpan sebagai kolom boolean atomik (`is_sunday` .. `is_saturday`), tanpa kolom JSON/array. Semua Foreign Key dilengkapi index dan aturan `ON DELETE`.

### 2.1. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    classrooms ||--o| classroom_schedules : "memiliki 1 master jadwal"
    users ||--o{ classroom_schedules : "default mentor"
    classroom_schedules ||--o{ classroom_attendances : "menghasilkan pertemuan"
    classrooms ||--o{ classroom_attendances : "memiliki absensi"
    users ||--o{ classroom_attendances : "mentor pengajar"

    classroom_schedules {
        bigint id PK
        bigint classroom_id FK "UNIQUE, ON DELETE CASCADE"
        bigint mentor_id FK "NULLABLE, ON DELETE SET NULL"
        boolean is_sunday "DEFAULT false"
        boolean is_monday "DEFAULT false"
        boolean is_tuesday "DEFAULT false"
        boolean is_wednesday "DEFAULT false"
        boolean is_thursday "DEFAULT false"
        boolean is_friday "DEFAULT false"
        boolean is_saturday "DEFAULT false"
        timestamp created_at
        timestamp updated_at
    }

    classroom_attendances {
        bigint id PK
        bigint schedule_id FK "ON DELETE CASCADE"
        bigint classroom_id FK "ON DELETE CASCADE"
        bigint mentor_id FK "NULLABLE, ON DELETE SET NULL"
        date meeting_date "NOT NULL"
        varchar screenshoot_zoom "NULLABLE (path file)"
        varchar file_materi "NULLABLE (path file)"
        varchar link_materi "NULLABLE (URL)"
        varchar link_record_zoom "NULLABLE (URL)"
        timestamp submitted_at "NULLABLE (penanda sudah absen)"
        timestamp created_at
        timestamp updated_at
    }
```

### 2.2. Spesifikasi Detail Kolom & Constraint

#### A. Tabel Master Jadwal: `classroom_schedules`
| Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID jadwal |
| `classroom_id` | `BIGINT UNSIGNED` | `UNIQUE`, `FK -> classrooms(id) ON DELETE CASCADE` | 1 classroom memiliki 1 master jadwal |
| `mentor_id` | `BIGINT UNSIGNED` | `NULLABLE`, `FK -> users(id) ON DELETE SET NULL` | Default mentor (default: Mentor Utama `is_priority = true`) |
| `is_sunday` | `BOOLEAN` | `DEFAULT false` | Jadwal hari Minggu |
| `is_monday` | `BOOLEAN` | `DEFAULT false` | Jadwal hari Senin |
| `is_tuesday` | `BOOLEAN` | `DEFAULT false` | Jadwal hari Selasa |
| `is_wednesday` | `BOOLEAN` | `DEFAULT false` | Jadwal hari Rabu |
| `is_thursday` | `BOOLEAN` | `DEFAULT false` | Jadwal hari Kamis |
| `is_friday` | `BOOLEAN` | `DEFAULT false` | Jadwal hari Jumat |
| `is_saturday` | `BOOLEAN` | `DEFAULT false` | Jadwal hari Sabtu |
| `created_at`, `updated_at` | `TIMESTAMP` | `NULLABLE` | Timestamps |

#### B. Tabel Transaksi Absensi: `classroom_attendances`
| Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID transaksi absensi |
| `schedule_id` | `BIGINT UNSIGNED` | `FK -> classroom_schedules(id) ON DELETE CASCADE` | Referensi ke master jadwal |
| `classroom_id` | `BIGINT UNSIGNED` | `FK -> classrooms(id) ON DELETE CASCADE` | Referensi ke classroom |
| `mentor_id` | `BIGINT UNSIGNED` | `NULLABLE`, `FK -> users(id) ON DELETE SET NULL` | Mentor yang bertugas pada pertemuan ini |
| `meeting_date` | `DATE` | `NOT NULL` | Tanggal pertemuan (`YYYY-MM-DD`) |
| `screenshoot_zoom` | `VARCHAR(255)` | `NULLABLE` | Path file bukti screenshot Zoom (`storage/app/public/...`) |
| `file_materi` | `VARCHAR(255)` | `NULLABLE` | Path file materi upload (`storage/app/public/...`) |
| `link_materi` | `VARCHAR(2048)` | `NULLABLE` | URL link materi |
| `link_record_zoom` | `VARCHAR(2048)` | `NULLABLE` | URL link rekaman Zoom |
| `submitted_at` | `TIMESTAMP` | `NULLABLE` | Diisi `now()` saat mentor submit absensi; mengunci `mentor_id` |
| `created_at`, `updated_at` | `TIMESTAMP` | `NULLABLE` | Timestamps |
| **Unique Key** | `(schedule_id, meeting_date)` | `UNIQUE` | Mencegah duplikasi generate harian |
| **Index** | `(mentor_id, meeting_date)` | `INDEX` | Query cepat notifikasi dashboard admin sesi |
| **Index** | `(classroom_id, meeting_date)` | `INDEX` | Query cepat daftar absensi di classroom |

---

## 3. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `database/migrations/xxxx_create_classroom_schedules_table.php` | File Baru | Migration tabel master `classroom_schedules` |
| 2 | `database/migrations/xxxx_create_classroom_attendances_table.php` | File Baru | Migration tabel transaksi `classroom_attendances` |
| 3 | `app/Models/ClassroomSchedule.php` | File Baru | Model master jadwal beserta helper `isScheduledForDate()` & `activeDaysLabels()` |
| 4 | `app/Models/ClassroomAttendance.php` | File Baru | Model transaksi absensi beserta helper `isSubmitted()` & relasi |
| 5 | `app/Models/Classroom.php` | Edit | Tambahkan relasi `schedule()` (`hasOne`) dan `attendances()` (`hasMany`) |
| 6 | `app/Services/ClassroomAttendanceGeneratorService.php` | File Baru | Service generate absensi harian untuk semua / 1 classroom (idempotent) |
| 7 | `app/Console/Commands/GenerateDailyClassroomAttendancesCommand.php` | File Baru | Artisan command `classroom:generate-daily-attendances` |
| 8 | `routes/console.php` | Edit | Daftarkan cron harian pukul `00:00` WIB (`Asia/Jakarta`) |
| 9 | `routes/web.php` | Edit | Route Setting Jadwal, Generate Manual, Ganti Mentor (Superadmin), dan Form/Submit Absensi (Admin Sesi) |
| 10 | `app/Http/Controllers/Admin/ClassroomScheduleController.php` | File Baru | Controller Superadmin: halaman setting jadwal, simpan jadwal, generate hari ini, dan ganti mentor absensi |
| 11 | `app/Http/Controllers/AdminSesi/DashboardController.php` | Edit | Query daftar absensi tertunda (`submitted_at IS NULL`) untuk notifikasi dashboard |
| 12 | `app/Http/Controllers/AdminSesi/ClassroomController.php` | Edit | Muat daftar `attendances` di `show()` + method `attendanceForm()` & `submitAttendance()` |
| 13 | `resources/views/admin/classrooms/show.blade.php` | Edit | Tambahkan tombol **"Setting Jadwal"** + ringkasan hari jadwal |
| 14 | `resources/views/admin/classrooms/schedule.blade.php` | File Baru | Halaman Superadmin Setting Jadwal + Daftar Pertemuan Absensi + Ganti Mentor |
| 15 | `resources/views/admin_sesi/dashboard.blade.php` | Edit | Banner pemberitahuan jadwal absensi yang belum diisi + tombol **Isi Absensi** |
| 16 | `resources/views/admin_sesi/classrooms/show.blade.php` | Edit | Section **Jadwal & Absensi Pertemuan** dengan tombol **Isi Absensi** |
| 17 | `resources/views/admin_sesi/classrooms/attendance_form.blade.php` | File Baru | Halaman form absensi mentor (upload screenshot zoom, file materi / link materi, link record zoom) |
| 18 | `tests/Feature/ClassroomScheduleAttendanceTest.php` | File Baru | Automated Feature Test menyeluruh untuk seluruh 12 poin spesifikasi |

---

## 4. Rincian Langkah Implementasi (Step-by-Step)

### Langkah 1: Buat 2 Database Migration

Jalankan perintah artisan secara berurutan agar `classroom_schedules` dibuat sebelum `classroom_attendances`:

```bash
php artisan make:migration create_classroom_schedules_table
sleep 1
php artisan make:migration create_classroom_attendances_table
```

#### 1.1. Isi `database/migrations/xxxx_create_classroom_schedules_table.php`
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->unique()->constrained('classrooms')->onDelete('cascade');
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_sunday')->default(false);
            $table->boolean('is_monday')->default(false);
            $table->boolean('is_tuesday')->default(false);
            $table->boolean('is_wednesday')->default(false);
            $table->boolean('is_thursday')->default(false);
            $table->boolean('is_friday')->default(false);
            $table->boolean('is_saturday')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_schedules');
    }
};
```

#### 1.2. Isi `database/migrations/xxxx_create_classroom_attendances_table.php`
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('classroom_schedules')->onDelete('cascade');
            $table->foreignId('classroom_id')->constrained('classrooms')->onDelete('cascade');
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('meeting_date');
            $table->string('screenshoot_zoom')->nullable();
            $table->string('file_materi')->nullable();
            $table->string('link_materi', 2048)->nullable();
            $table->string('link_record_zoom', 2048)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'meeting_date'], 'classroom_attendance_schedule_date_unique');
            $table->index(['mentor_id', 'meeting_date']);
            $table->index(['classroom_id', 'meeting_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_attendances');
    }
};
```

---

### Langkah 2: Buat Model `ClassroomSchedule`, `ClassroomAttendance`, dan Update `Classroom`

#### 2.1. Buat `app/Models/ClassroomSchedule.php`
```php
<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassroomSchedule extends Model
{
    use HasFactory;

    protected $table = 'classroom_schedules';

    protected $fillable = [
        'classroom_id',
        'mentor_id',
        'is_sunday',
        'is_monday',
        'is_tuesday',
        'is_wednesday',
        'is_thursday',
        'is_friday',
        'is_saturday',
    ];

    protected $casts = [
        'is_sunday' => 'boolean',
        'is_monday' => 'boolean',
        'is_tuesday' => 'boolean',
        'is_wednesday' => 'boolean',
        'is_thursday' => 'boolean',
        'is_friday' => 'boolean',
        'is_saturday' => 'boolean',
    ];

    public const DAY_COLUMN_MAP = [
        0 => 'is_sunday',
        1 => 'is_monday',
        2 => 'is_tuesday',
        3 => 'is_wednesday',
        4 => 'is_thursday',
        5 => 'is_friday',
        6 => 'is_saturday',
    ];

    public const DAY_LABELS = [
        'is_sunday' => 'Minggu',
        'is_monday' => 'Senin',
        'is_tuesday' => 'Selasa',
        'is_wednesday' => 'Rabu',
        'is_thursday' => 'Kamis',
        'is_friday' => 'Jumat',
        'is_saturday' => 'Sabtu',
    ];

    public static function columnForDate(CarbonInterface $date): string
    {
        return self::DAY_COLUMN_MAP[$date->dayOfWeek];
    }

    public function isScheduledForDate(CarbonInterface $date): bool
    {
        $column = self::columnForDate($date);

        return (bool) $this->{$column};
    }

    /**
     * Mengembalikan array label hari yang aktif, misal ['Senin', 'Rabu', 'Jumat'].
     */
    public function activeDaysLabels(): array
    {
        $labels = [];
        foreach (self::DAY_LABELS as $column => $label) {
            if ($this->{$column}) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ClassroomAttendance::class, 'schedule_id');
    }
}
```

#### 2.2. Buat `app/Models/ClassroomAttendance.php`
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomAttendance extends Model
{
    use HasFactory;

    protected $table = 'classroom_attendances';

    protected $fillable = [
        'schedule_id',
        'classroom_id',
        'mentor_id',
        'meeting_date',
        'screenshoot_zoom',
        'file_materi',
        'link_materi',
        'link_record_zoom',
        'submitted_at',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'submitted_at' => 'datetime',
    ];

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ClassroomSchedule::class, 'schedule_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
```

#### 2.3. Edit `app/Models/Classroom.php`
Tambahkan `use Illuminate\Database\Eloquent\Relations\HasOne;` di bagian import, lalu tambahkan 2 relasi berikut di dalam class `Classroom`:

```php
    /**
     * Relasi 1:1 ke master jadwal classroom_schedules.
     */
    public function schedule(): HasOne
    {
        return $this->hasOne(ClassroomSchedule::class, 'classroom_id');
    }

    /**
     * Relasi 1:N ke transaksi absensi classroom_attendances.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(ClassroomAttendance::class, 'classroom_id');
    }
```

---

### Langkah 3: Buat Service & Artisan Command Auto-Generate Absensi Harian (00:00 WIB)

#### 3.1. Buat `app/Services/ClassroomAttendanceGeneratorService.php`
```php
<?php

namespace App\Services;

use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class ClassroomAttendanceGeneratorService
{
    /**
     * Generate transaksi absensi untuk semua classroom aktif yang terjadwal pada tanggal tertentu.
     * Hanya men-generate jika kolom hari (is_sunday .. is_saturday) bernilai true.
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
     * Generate transaksi absensi untuk 1 jadwal pada tanggal tertentu (idempotent).
     * Mengembalikan true jika baru dibuat, false jika sudah ada atau hari tidak aktif.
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

        // Prioritaskan mentor_id pada schedule; jika kosong, fallback ke Mentor Utama (is_priority = true)
        $mentorId = $schedule->mentor_id;
        if (! $mentorId) {
            $primaryMentor = $schedule->classroom->priorityMentors()->first();
            $mentorId = $primaryMentor?->id;
        }

        $attendance = ClassroomAttendance::firstOrCreate(
            [
                'schedule_id' => $schedule->id,
                'meeting_date' => $targetDate->toDateString(),
            ],
            [
                'classroom_id' => $schedule->classroom_id,
                'mentor_id' => $mentorId,
            ]
        );

        return $attendance->wasRecentlyCreated;
    }
}
```

#### 3.2. Buat `app/Console/Commands/GenerateDailyClassroomAttendancesCommand.php`
```php
<?php

namespace App\Console\Commands;

use App\Services\ClassroomAttendanceGeneratorService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateDailyClassroomAttendancesCommand extends Command
{
    protected $signature = 'classroom:generate-daily-attendances {--date= : Tanggal target format YYYY-MM-DD (default: hari ini WIB)}';

    protected $description = 'Generate transaksi absensi pertemuan harian untuk seluruh classroom yang terjadwal pada hari tersebut';

    public function handle(ClassroomAttendanceGeneratorService $generator): int
    {
        $dateOption = $this->option('date');
        $targetDate = $dateOption
            ? Carbon::createFromFormat('Y-m-d', $dateOption, 'Asia/Jakarta')
            : now('Asia/Jakarta');

        $result = $generator->generateForDate($targetDate);

        $this->info("Generate absensi tanggal {$result['date']} ({$result['day_column']}): {$result['generated']} baru dibuat, {$result['skipped']} sudah ada.");

        return Command::SUCCESS;
    }
}
```

#### 3.3. Daftarkan Jadwal Cron Harian `00:00` di `routes/console.php`
Buka `routes/console.php` dan tambahkan tepat di bawah baris `Schedule::command('leaderboard:reset-weekly')->daily();`:

```php
Schedule::command('classroom:generate-daily-attendances')
    ->dailyAt('00:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
```

> **Catatan Production Server / Docker:** Pastikan cron container/host menjalankan `php artisan schedule:run` setiap menit (`* * * * * cd /app && php artisan schedule:run >> /dev/null 2>&1`) atau jalankan service `php artisan schedule:work` di Docker Compose agar jadwal `00:00` dieksekusi otomatis setiap hari.

---

### Langkah 4: Daftarkan Routes di `routes/web.php`

Buka `routes/web.php`:

#### 4.1. Di dalam grup `Route::middleware(\App\Http\Middleware\SuperAdminMiddleware::class)->group(...)`
Tambahkan route berikut tepat di bawah blok `// Manajemen Mentor & Siswa di dalam Classroom`:

```php
        // Jadwal & Absensi Mentor Classroom (Superadmin)
        Route::get('/admin/classrooms/{id}/schedule', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'edit'])->name('admin.classrooms.schedule.edit');
        Route::put('/admin/classrooms/{id}/schedule', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'update'])->name('admin.classrooms.schedule.update');
        Route::post('/admin/classrooms/{id}/schedule/generate-today', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'generateToday'])->name('admin.classrooms.schedule.generate-today');
        Route::patch('/admin/classrooms/{classroomId}/attendances/{attendanceId}/mentor', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'updateAttendanceMentor'])->name('admin.classrooms.attendances.update-mentor');
```

#### 4.2. Di dalam grup `/admin-sesi` (`AdminMiddleware`)
Tambahkan 2 route form & submit absensi mentor tepat di bawah `admin-sesi.classrooms.show`:

```php
    Route::get('/admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'attendanceForm'])->name('admin-sesi.classrooms.attendances.form');
    Route::post('/admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'submitAttendance'])->name('admin-sesi.classrooms.attendances.submit');
```

---

### Langkah 5: Buat Controller Superadmin `app/Http/Controllers/Admin/ClassroomScheduleController.php`

Buat file baru `app/Http/Controllers/Admin/ClassroomScheduleController.php`:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Services\ClassroomAttendanceGeneratorService;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ClassroomScheduleController extends Controller
{
    use ResponseTrait;

    /**
     * Menampilkan halaman Setting Jadwal & Riwayat Transaksi Absensi Classroom (New Page).
     */
    public function edit(Request $request, int $id)
    {
        $classroom = Classroom::with(['mentors', 'schedule'])->find($id);

        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $schedule = $classroom->schedule;

        // Default mentor_id pada form: mentor pada schedule yang tersimpan, atau fallback ke Mentor Utama (is_priority = true)
        $primaryMentor = $classroom->mentors->first(fn ($mentor) => (bool) $mentor->pivot->is_priority);
        $defaultMentorId = $schedule?->mentor_id ?? $primaryMentor?->id;

        $attendancesQuery = ClassroomAttendance::with('mentor')
            ->where('classroom_id', $classroom->id)
            ->orderByDesc('meeting_date')
            ->orderByDesc('id');

        if ($request->filled('status') && in_array($request->status, ['submitted', 'pending'], true)) {
            if ($request->status === 'submitted') {
                $attendancesQuery->whereNotNull('submitted_at');
            } else {
                $attendancesQuery->whereNull('submitted_at');
            }
        }

        $attendances = $attendancesQuery->paginate(15)->withQueryString();

        return view('admin.classrooms.schedule', compact(
            'classroom',
            'schedule',
            'defaultMentorId',
            'attendances'
        ));
    }

    /**
     * Menyimpan / memperbarui master jadwal di classroom_schedules.
     */
    public function update(Request $request, int $id)
    {
        $classroom = Classroom::with('mentors')->find($id);
        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $validated = $request->validate([
            'mentor_id' => [
                'nullable',
                'integer',
                Rule::exists('classroom_mentor', 'user_id')->where(fn ($q) => $q->where('classroom_id', $classroom->id)),
            ],
            'is_sunday' => ['nullable', 'boolean'],
            'is_monday' => ['nullable', 'boolean'],
            'is_tuesday' => ['nullable', 'boolean'],
            'is_wednesday' => ['nullable', 'boolean'],
            'is_thursday' => ['nullable', 'boolean'],
            'is_friday' => ['nullable', 'boolean'],
            'is_saturday' => ['nullable', 'boolean'],
        ], [
            'mentor_id.exists' => 'Default mentor harus merupakan mentor yang terdaftar di classroom ini.',
        ]);

        // Jika mentor_id tidak dikirim, fallback otomatis ke Mentor Utama (is_priority = true)
        $mentorId = $validated['mentor_id'] ?? $classroom->priorityMentors()->value('users.id');

        ClassroomSchedule::updateOrCreate(
            ['classroom_id' => $classroom->id],
            [
                'mentor_id' => $mentorId,
                'is_sunday' => $request->boolean('is_sunday'),
                'is_monday' => $request->boolean('is_monday'),
                'is_tuesday' => $request->boolean('is_tuesday'),
                'is_wednesday' => $request->boolean('is_wednesday'),
                'is_thursday' => $request->boolean('is_thursday'),
                'is_friday' => $request->boolean('is_friday'),
                'is_saturday' => $request->boolean('is_saturday'),
            ]
        );

        return redirect()
            ->route('admin.classrooms.schedule.edit', $classroom->id)
            ->with('success', 'Jadwal classroom berhasil disimpan.');
    }

    /**
     * Trigger manual pembuatan absensi untuk hari ini (WIB) berdasarkan master jadwal.
     */
    public function generateToday(int $id, ClassroomAttendanceGeneratorService $generator)
    {
        $classroom = Classroom::with('schedule')->find($id);
        if (! $classroom || ! $classroom->schedule) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $id)
                ->with('error', 'Harap simpan setting jadwal terlebih dahulu.');
        }

        $today = now('Asia/Jakarta');
        if (! $classroom->is_active) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $classroom->id)
                ->with('error', 'Classroom sedang nonaktif sehingga absensi tidak dapat digenerate.');
        }

        if (! $classroom->schedule->isScheduledForDate($today)) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $classroom->id)
                ->with('error', 'Hari ini tidak termasuk jadwal aktif classroom ini.');
        }

        $created = $generator->generateForSchedule($classroom->schedule, $today);

        return redirect()
            ->route('admin.classrooms.schedule.edit', $classroom->id)
            ->with($created ? 'success' : 'error', $created
                ? 'Transaksi absensi hari ini berhasil dibuat.'
                : 'Transaksi absensi untuk hari ini sudah pernah dibuat.');
    }

    /**
     * Mengganti mentor_id pada transaksi absensi.
     * Hanya diperbolehkan oleh Superadmin, mentor pengganti wajib terdaftar di classroom_mentor,
     * dan absensi BELUM disubmit (submitted_at === null).
     */
    public function updateAttendanceMentor(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            return $this->errorResponse('Data absensi pertemuan tidak ditemukan.', 404);
        }

        if ($attendance->isSubmitted()) {
            return $this->errorResponse('Mentor tidak dapat diganti karena absensi sudah disubmit.', 422);
        }

        $validator = Validator::make($request->all(), [
            'mentor_id' => [
                'required',
                'integer',
                Rule::exists('classroom_mentor', 'user_id')->where(fn ($q) => $q->where('classroom_id', $classroom->id)),
            ],
        ], [
            'mentor_id.required' => 'Pilih mentor pengganti.',
            'mentor_id.exists' => 'Mentor pengganti harus merupakan mentor yang terdaftar di classroom ini.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $attendance->update([
            'mentor_id' => (int) $request->input('mentor_id'),
        ]);

        return $this->successResponse($attendance->fresh('mentor'), 'Mentor pertemuan berhasil diganti.');
    }
}
```

---

### Langkah 6: Update Controller Admin Sesi (`DashboardController` & `ClassroomController`)

#### 6.1. Edit `app/Http/Controllers/AdminSesi/DashboardController.php`
Tambahkan query `$pendingAttendances` (jadwal absensi milik mentor yang sedang login pada classroom aktif yang `submitted_at IS NULL` dan `meeting_date <= hari ini WIB`):

```php
<?php

namespace App\Http\Controllers\AdminSesi;

use App\Http\Controllers\Controller;
use App\Models\ClassroomAttendance;
use App\Models\ExamSession;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        if ($user->role !== 'admin_sesi') {
            abort(403, 'Akses Ditolak. Halaman ini khusus untuk Admin Sesi.');
        }

        $assignedSessionsCount = ExamSession::whereHas('participants', function ($q) use ($user) {
            $q->where('user_id', $user->id);
        })->count();

        $mentoredClassroomsCount = $user->mentoredClassrooms()
            ->where('classrooms.is_active', true)
            ->count();

        // Pemberitahuan jadwal absensi yang belum disubmit (hari ini & tertunda sebelumnya)
        $pendingAttendances = ClassroomAttendance::with('classroom')
            ->where('mentor_id', $user->id)
            ->whereNull('submitted_at')
            ->whereDate('meeting_date', '<=', now('Asia/Jakarta')->toDateString())
            ->whereHas('classroom', fn ($q) => $q->where('is_active', true))
            ->orderByDesc('meeting_date')
            ->get();

        return view('admin_sesi.dashboard', compact(
            'assignedSessionsCount',
            'mentoredClassroomsCount',
            'pendingAttendances'
        ));
    }
}
```

#### 6.2. Edit `app/Http/Controllers/AdminSesi/ClassroomController.php`
1. Import `App\Models\ClassroomAttendance;` di bagian atas.
2. Di dalam method `show()`, muat daftar `attendances` classroom tersebut (paginated 10/halaman, terbaru di atas) dan kirim ke view:

```php
        $attendances = ClassroomAttendance::with('mentor')
            ->where('classroom_id', $classroom->id)
            ->orderByDesc('meeting_date')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'attendance_page')
            ->withQueryString();
```
Lalu sertakan `'attendances'` di dalam `compact(...)` pada return `view('admin_sesi.classrooms.show', ...)`.

3. Tambahkan 2 method baru di bawah `show()` pada `app/Http/Controllers/AdminSesi/ClassroomController.php`:

```php
    /**
     * Menampilkan halaman Form Absensi Pertemuan untuk Mentor yang ditugaskan.
     */
    public function attendanceForm(int $classroomId, int $attendanceId)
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

        return view('admin_sesi.classrooms.attendance_form', compact('classroom', 'attendance'));
    }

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
            ->with('success', 'Absensi pertemuan tanggal ' . $attendance->meeting_date->format('d M Y') . ' berhasil disubmit.');
    }
```

---

### Langkah 7: Tambahkan Tombol "Setting Jadwal" di `resources/views/admin/classrooms/show.blade.php`

Buka `resources/views/admin/classrooms/show.blade.php`.
Cari blok header atas (baris **6–13**):
```blade
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>
    <a href="{{ route('admin.classrooms.edit', $classroom->id) }}" class="btn-primary" style="text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-edit"></i> Edit Classroom
    </a>
</div>
```
Ubah menjadi (menambahkan tombol **"Setting Jadwal"**):
```blade
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="{{ route('admin.classrooms.schedule.edit', $classroom->id) }}" class="btn-primary" style="background: #7c3aed; text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-calendar-check"></i> Setting Jadwal
        </a>
        <a href="{{ route('admin.classrooms.edit', $classroom->id) }}" class="btn-primary" style="text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-edit"></i> Edit Classroom
        </a>
    </div>
</div>
```

---

### Langkah 8: Buat Halaman Setting Jadwal & Absensi Superadmin (`resources/views/admin/classrooms/schedule.blade.php`)

Buat file baru `resources/views/admin/classrooms/schedule.blade.php`:

```blade
@extends('layouts.admin')

@section('title', 'Setting Jadwal - ' . $classroom->name)
@section('header_title', 'Setting Jadwal & Absensi Mentor')

@section('content')
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Detail Classroom
    </a>

    @if($schedule)
        <form action="{{ route('admin.classrooms.schedule.generate-today', $classroom->id) }}" method="POST" style="margin: 0;">
            @csrf
            <button type="submit" class="btn-primary" style="background: #10b981; padding: 10px 16px;">
                <i class="fas fa-bolt"></i> Generate Absensi Hari Ini
            </button>
        </form>
    @endif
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

@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <ul style="margin: 0; padding-left: 18px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<!-- Card 1: Form Master Jadwal -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Master Jadwal — {{ $classroom->name }}</h3>
    <p style="color: var(--text-secondary); font-size: 0.9rem; margin-bottom: 24px;">
        Sistem akan men-generate transaksi absensi otomatis setiap hari pukul <strong>00:00 WIB</strong> hanya untuk hari yang dicentang aktif.
    </p>

    <form action="{{ route('admin.classrooms.schedule.update', $classroom->id) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label for="mentorIdSelect">Default Mentor (By default: Mentor Utama)</label>
            <select id="mentorIdSelect" name="mentor_id" class="form-input">
                <option value="">-- Belum ditentukan / Ikuti Mentor Utama --</option>
                @foreach($classroom->mentors as $mentor)
                    <option value="{{ $mentor->id }}" {{ (string) old('mentor_id', $defaultMentorId) === (string) $mentor->id ? 'selected' : '' }}>
                        {{ $mentor->name }} ({{ $mentor->email }}){{ $mentor->pivot->is_priority ? ' ★ Mentor Utama' : '' }}
                    </option>
                @endforeach
            </select>
            @if($classroom->mentors->isEmpty())
                <small style="color: #b45309; display: block; margin-top: 6px;">
                    <i class="fas fa-info-circle"></i> Belum ada mentor yang terdaftar pada classroom ini. Tambahkan mentor terlebih dahulu di halaman Detail Classroom.
                </small>
            @endif
        </div>

        <div class="form-group">
            <label style="margin-bottom: 12px;">Hari Pertemuan Aktif</label>
            @php
                $days = \App\Models\ClassroomSchedule::DAY_LABELS;
            @endphp
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(145px, 1fr)); gap: 12px;">
                @foreach($days as $column => $label)
                    @php
                        $checked = old($column, $schedule?->{$column} ?? false);
                    @endphp
                    <label style="display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--glass-border); background: #f8fafc; cursor: pointer; margin-bottom: 0;">
                        <input type="hidden" name="{{ $column }}" value="0">
                        <input type="checkbox" name="{{ $column }}" value="1" {{ $checked ? 'checked' : '' }} style="width: 18px; height: 18px; cursor: pointer;">
                        <span style="font-weight: 600; color: var(--text-primary);">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; margin-top: 24px;">
            <button type="submit" class="btn-primary">
                <i class="fas fa-save"></i> Simpan Jadwal
            </button>
        </div>
    </form>
</div>

<!-- Card 2: Daftar Transaksi Absensi Pertemuan & Ganti Mentor -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Riwayat Transaksi Absensi</h3>
            <p style="color: var(--text-secondary); font-size: 0.88rem;">
                Mentor dapat diganti oleh Superadmin selama status masih <strong>Belum Absen</strong>. Setelah mentor submit absensi, mentor otomatis terkunci.
            </p>
        </div>

        <form method="GET" action="{{ route('admin.classrooms.schedule.edit', $classroom->id) }}" style="margin: 0;">
            <select name="status" class="form-input" style="width: 170px; margin-bottom: 0;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Belum Absen</option>
                <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Sudah Absen</option>
            </select>
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>TANGGAL PERTEMUAN</th>
                    <th>MENTOR BERTUGAS</th>
                    <th>STATUS</th>
                    <th>BUKTI & MATERI</th>
                    <th style="width: 240px;">GANTI MENTOR</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendances as $attendance)
                <tr>
                    <td style="font-weight: 600; white-space: nowrap;">
                        {{ $attendance->meeting_date->translatedFormat('l, d M Y') }}
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $attendance->mentor->name ?? '-' }}</div>
                        @if($attendance->mentor)
                            <div style="font-size: 0.78rem; color: var(--text-secondary);">{{ $attendance->mentor->email }}</div>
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
                                    <a href="{{ asset('storage/' . $attendance->screenshoot_zoom) }}" target="_blank" class="badge" style="background: #eff6ff; color: #1d4ed8; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-image"></i> Screenshot Zoom
                                    </a>
                                @endif
                                @if($attendance->file_materi)
                                    <a href="{{ asset('storage/' . $attendance->file_materi) }}" target="_blank" class="badge" style="background: #f0fdf4; color: #15803d; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-file-download"></i> File Materi
                                    </a>
                                @endif
                                @if($attendance->link_materi)
                                    <a href="{{ $attendance->link_materi }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #f5f3ff; color: #6d28d9; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-link"></i> Link Materi
                                    </a>
                                @endif
                                @if($attendance->link_record_zoom)
                                    <a href="{{ $attendance->link_record_zoom }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #fef2f2; color: #b91c1c; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-video"></i> Record Zoom
                                    </a>
                                @endif
                            </div>
                        @else
                            <span style="color: var(--text-secondary); font-size: 0.84rem;">-</span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->isSubmitted())
                            <span class="badge" style="background: #f1f5f9; color: #64748b; padding: 6px 10px;">
                                <i class="fas fa-lock"></i> Terkunci
                            </span>
                        @elseif($classroom->mentors->isEmpty())
                            <span style="font-size: 0.82rem; color: var(--text-secondary);">Belum ada mentor di kelas</span>
                        @else
                            <div style="display: flex; gap: 6px; align-items: center;">
                                <select id="mentor-select-{{ $attendance->id }}" class="form-input" style="padding: 6px 10px; font-size: 0.82rem; margin-bottom: 0;">
                                    @foreach($classroom->mentors as $mentor)
                                        <option value="{{ $mentor->id }}" {{ (int) $attendance->mentor_id === (int) $mentor->id ? 'selected' : '' }}>
                                            {{ $mentor->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <button type="button" onclick="updateAttendanceMentor({{ $attendance->id }})" class="btn-primary" style="padding: 7px 12px; font-size: 0.8rem; flex-shrink: 0;">
                                    Simpan
                                </button>
                            </div>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                        Belum ada data transaksi absensi pada classroom ini.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($attendances->hasPages())
        <div style="margin-top: 20px; display: flex; justify-content: center;">
            {{ $attendances->links() }}
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const classroomId = {{ $classroom->id }};

    function updateAttendanceMentor(attendanceId) {
        const selectEl = document.getElementById(`mentor-select-${attendanceId}`);
        if (!selectEl) return;

        fetch(`/admin/classrooms/${classroomId}/attendances/${attendanceId}/mentor`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ mentor_id: Number(selectEl.value) })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message || 'Mentor berhasil diganti.');
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal mengganti mentor.', 'error');
            }
        })
        .catch(() => showToast('Terjadi kesalahan saat mengganti mentor.', 'error'));
    }
</script>
@endpush
```

---

### Langkah 9: Update View Dashboard & Detail Classroom Admin Sesi + Buat Form Absensi Mentor

#### 9.1. Edit `resources/views/admin_sesi/dashboard.blade.php`
Tambahkan **Banner Pemberitahuan Jadwal Absensi** di bagian atas (di atas kartu Menu Utama) apabila `$pendingAttendances->isNotEmpty()`:

```blade
@if(isset($pendingAttendances) && $pendingAttendances->isNotEmpty())
<div class="glass animate-fade-in" style="padding: 24px 28px; max-width: 1100px; margin: 0 auto 24px; border-left: 4px solid #f59e0b; background: linear-gradient(135deg, #fffbeb 0%, #ffffff 100%);">
    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 14px;">
        <div style="width: 40px; height: 40px; border-radius: 12px; background: rgba(245, 158, 11, 0.15); color: #d97706; display: flex; align-items: center; justify-content: center; font-size: 1.15rem;">
            <i class="fas fa-bell"></i>
        </div>
        <div>
            <h4 style="font-family: 'Outfit', sans-serif; margin: 0; color: #92400e;">
                Pemberitahuan Jadwal Absensi ({{ $pendingAttendances->count() }} Pertemuan Belum Diisi)
            </h4>
            <p style="margin: 2px 0 0; font-size: 0.86rem; color: #78350f;">
                Anda memiliki jadwal mengajar yang perlu segera diisi absensinya.
            </p>
        </div>
    </div>

    <div style="display: flex; flex-direction: column; gap: 10px;">
        @foreach($pendingAttendances as $item)
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 16px; border-radius: 12px; background: #ffffff; border: 1px solid #fde68a;">
            <div>
                <div style="font-weight: 600; color: #0f172a;">{{ $item->classroom->name ?? 'Classroom' }}</div>
                <div style="font-size: 0.84rem; color: var(--text-secondary);">
                    <i class="fas fa-calendar-day" style="color: #d97706; margin-right: 4px;"></i>
                    Pertemuan: <strong>{{ $item->meeting_date->translatedFormat('l, d M Y') }}</strong>
                    @if($item->meeting_date->isToday())
                        <span class="badge" style="background: #fef3c7; color: #92400e; margin-left: 6px; font-size: 0.72rem;">Hari Ini</span>
                    @endif
                </div>
            </div>
            <a href="{{ route('admin-sesi.classrooms.attendances.form', [$item->classroom_id, $item->id]) }}" class="btn-primary" style="background: #f59e0b; padding: 8px 16px; font-size: 0.86rem; text-decoration: none;">
                <i class="fas fa-clipboard-check"></i> Isi Absensi
            </a>
        </div>
        @endforeach
    </div>
</div>
@endif
```

#### 9.2. Edit `resources/views/admin_sesi/classrooms/show.blade.php`
1. Tambahkan flash alert `session('success')` / `session('error')` tepat di bawah tombol kembali.
2. Tambahkan section **"Jadwal & Absensi Pertemuan"** tepat di bawah Ringkasan Classroom (di atas Daftar Mentor):

```blade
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

    <!-- Section Jadwal & Absensi Pertemuan -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <div style="margin-bottom: 16px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Jadwal & Absensi Pertemuan</h3>
            <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">Isi absensi untuk pertemuan yang ditugaskan kepada Anda.</p>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>TANGGAL PERTEMUAN</th>
                        <th>MENTOR BERTUGAS</th>
                        <th>STATUS</th>
                        <th>BUKTI & MATERI</th>
                        <th style="width: 150px; text-align: center;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attendances as $attendance)
                    <tr>
                        <td style="font-weight: 600; white-space: nowrap;">
                            {{ $attendance->meeting_date->translatedFormat('l, d M Y') }}
                        </td>
                        <td>
                            {{ $attendance->mentor->name ?? '-' }}
                            @if((int) $attendance->mentor_id === (int) auth()->id())
                                <span class="badge" style="margin-left: 6px; font-size: 0.72rem;">Anda</span>
                            @endif
                        </td>
                        <td>
                            @if($attendance->isSubmitted())
                                <span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; font-weight: 600;">
                                    <i class="fas fa-check-circle"></i> Sudah Absen
                                </span>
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
                            @if(! $attendance->isSubmitted() && (int) $attendance->mentor_id === (int) auth()->id())
                                <a href="{{ route('admin-sesi.classrooms.attendances.form', [$classroom->id, $attendance->id]) }}" class="btn-primary" style="background: #f59e0b; padding: 7px 14px; font-size: 0.82rem; text-decoration: none;">
                                    <i class="fas fa-clipboard-check"></i> Isi Absensi
                                </a>
                            @elseif($attendance->isSubmitted())
                                <span style="color: #059669; font-size: 0.82rem; font-weight: 600;">Selesai</span>
                            @else
                                <span style="color: var(--text-secondary); font-size: 0.82rem;">-</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 28px; color: var(--text-secondary);">
                            Belum ada jadwal absensi pada classroom ini.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($attendances->hasPages())
            <div class="classroom-pagination" style="margin-top: 16px; display: flex; justify-content: center;">
                {{ $attendances->links() }}
            </div>
        @endif
    </div>
```

#### 9.3. Buat Halaman Form Absensi Mentor (`resources/views/admin_sesi/classrooms/attendance_form.blade.php`)
Buat file baru `resources/views/admin_sesi/classrooms/attendance_form.blade.php`:

```blade
@extends('layouts.admin')

@section('title', 'Isi Absensi - ' . $classroom->name)
@section('header_title', 'Form Absensi Mentor')

@section('content')
<div style="max-width: 820px; margin: 0 auto;">
    <div style="margin-bottom: 20px;">
        <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Detail Classroom
        </a>
    </div>

    @if($errors->any())
        <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
            <strong style="display: block; margin-bottom: 6px;">Gagal menyimpan absensi:</strong>
            <ul style="margin: 0; padding-left: 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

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

                <div class="form-group">
                    <label for="linkRecordZoom">Link Record Zoom <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span></label>
                    <input type="url"
                           id="linkRecordZoom"
                           name="link_record_zoom"
                           class="form-input"
                           value="{{ old('link_record_zoom') }}"
                           placeholder="https://zoom.us/rec/...">
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                    <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-secondary); text-decoration: none;">
                        Batal
                    </a>
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-paper-plane"></i> Submit Absensi
                    </button>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
```

---

### Langkah 10: Buat Automated Feature Test (`tests/Feature/ClassroomScheduleAttendanceTest.php`)

Buat file baru `tests/Feature/ClassroomScheduleAttendanceTest.php` untuk menguji seluruh 12 poin spesifikasi:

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

class ClassroomScheduleAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $primaryMentor;
    protected User $secondMentor;
    protected User $outsideMentor;
    protected Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->primaryMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Utama']);
        $this->secondMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Kedua']);
        $this->outsideMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Luar']);

        $this->classroom = Classroom::create([
            'name' => 'Kelas Intensif UTBK',
            'description' => 'Persiapan intensif',
            'is_active' => true,
        ]);

        $this->classroom->mentors()->attach([
            $this->primaryMentor->id => ['is_priority' => true],
            $this->secondMentor->id => ['is_priority' => false],
        ]);
    }

    public function test_superadmin_can_configure_schedule_and_defaults_to_primary_mentor(): void
    {
        // Non-superadmin tidak boleh akses setting jadwal
        $this->actingAs($this->primaryMentor)
            ->get(route('admin.classrooms.schedule.edit', $this->classroom->id))
            ->assertForbidden();

        // Superadmin buka halaman setting jadwal
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.schedule.edit', $this->classroom->id))
            ->assertOk()
            ->assertSee('Master Jadwal');

        // Simpan jadwal tanpa mengirim mentor_id -> otomatis default ke mentor utama
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'is_monday' => true,
                'is_wednesday' => true,
                'is_friday' => false,
            ])
            ->assertRedirect(route('admin.classrooms.schedule.edit', $this->classroom->id));

        $this->assertDatabaseHas('classroom_schedules', [
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
            'is_wednesday' => true,
            'is_friday' => false,
            'is_sunday' => false,
        ]);

        // Mentor di luar classroom_mentor harus ditolak
        $this->actingAs($this->superAdmin)
            ->put(route('admin.classrooms.schedule.update', $this->classroom->id), [
                'mentor_id' => $this->outsideMentor->id,
                'is_monday' => true,
            ])
            ->assertSessionHasErrors('mentor_id');
    }

    public function test_daily_command_generates_only_when_day_flag_is_true_and_is_idempotent(): void
    {
        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
            'is_tuesday' => false,
        ]);

        // 2026-12-14 adalah hari Senin (is_monday = true) -> harus ter-generate
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();

        $this->assertDatabaseCount('classroom_attendances', 1);
        $this->assertDatabaseHas('classroom_attendances', [
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
        ]);

        // Jalankan ulang di tanggal yang sama -> tidak boleh duplikat
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-14'])
            ->assertSuccessful();
        $this->assertDatabaseCount('classroom_attendances', 1);

        // 2026-12-15 adalah hari Selasa (is_tuesday = false) -> TIDAK boleh digenerate
        $this->artisan('classroom:generate-daily-attendances', ['--date' => '2026-12-15'])
            ->assertSuccessful();
        $this->assertDatabaseCount('classroom_attendances', 1);
    }

    public function test_superadmin_can_change_mentor_only_before_attendance_is_submitted(): void
    {
        $schedule = ClassroomSchedule::create([
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'is_monday' => true,
        ]);

        $attendance = ClassroomAttendance::create([
            'schedule_id' => $schedule->id,
            'classroom_id' => $this->classroom->id,
            'mentor_id' => $this->primaryMentor->id,
            'meeting_date' => '2026-12-14',
        ]);

        // Tolak jika mentor pengganti tidak terdaftar di classroom_mentor kelas ini
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-mentor', [$this->classroom->id, $attendance->id]), [
                'mentor_id' => $this->outsideMentor->id,
            ])
            ->assertStatus(422);

        // Berhasil ganti ke secondMentor karena belum submit absensi
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-mentor', [$this->classroom->id, $attendance->id]), [
                'mentor_id' => $this->secondMentor->id,
            ])
            ->assertOk();

        $this->assertEquals($this->secondMentor->id, $attendance->fresh()->mentor_id);

        // Tandai sudah submit absensi -> tidak boleh diganti lagi!
        $attendance->update(['submitted_at' => now()]);

        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.attendances.update-mentor', [$this->classroom->id, $attendance->id]), [
                'mentor_id' => $this->primaryMentor->id,
            ])
            ->assertStatus(422);

        $this->assertEquals($this->secondMentor->id, $attendance->fresh()->mentor_id);
    }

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
}
```

### Langkah 11: Jalankan Migration & Seluruh Automated Tests

```bash
php artisan migrate
php artisan test --filter=ClassroomScheduleAttendanceTest
php artisan test
```

---

## 5. Daftar Kesalahan Umum yang Harus Dihindari

1. **Salah ejaan kolom `screenshoot_zoom`:**
   - Ikuti persis nama kolom `screenshoot_zoom` (dua huruf `o`) di migration, `$fillable`, controller, dan Blade agar konsisten dengan spesifikasi.
2. **Mengambil `meeting_date` dari request user saat submit absensi:**
   - **Dilarang.** `meeting_date` sudah terisi otomatis saat transaksi dibuat dan hanya ditampilkan `readonly` di form.
3. **Lupa mengunci `mentor_id` setelah absensi disubmit:**
   - Wajib cek `if ($attendance->isSubmitted())` sebelum mengizinkan Superadmin mengganti mentor.
4. **Lupa memvalidasi bahwa mentor pengganti adalah anggota `classroom_mentor` kelas tersebut:**
   - Jangan hanya cek `exists:users,id` atau `role = admin_sesi`; wajib cek `Rule::exists('classroom_mentor', 'user_id')->where('classroom_id', $classroom->id)`.
5. **Men-generate absensi pada hari yang bernilai `false` atau untuk classroom yang nonaktif:**
   - Command harian wajib memfilter `where($dayColumn, true)` dan `whereHas('classroom', fn ($q) => $q->where('is_active', true))`, serta memakai `firstOrCreate` agar idempotent.
6. **Lupa `storage:link` di environment baru:**
   - Pastikan `php artisan storage:link` sudah dijalankan agar link `asset('storage/...')` untuk screenshot zoom dan file materi dapat dibuka dari browser.

---

## 6. Checklist Verifikasi Manual (QA Acceptance Criteria)

1. [ ] **Superadmin — Setting Jadwal:**
   - Buka Detail Classroom $\rightarrow$ klik **Setting Jadwal**.
   - Pastikan default mentor otomatis mengarah ke **Mentor Utama** (`is_priority = true`).
   - Centang beberapa hari (misal Senin & Rabu), simpan, lalu reload dan pastikan tersimpan.
2. [ ] **Auto-Generate Absensi (Cron 00:00 WIB & Command):**
   - Jalankan `php artisan classroom:generate-daily-attendances --date=YYYY-MM-DD` pada tanggal yang harinya `true` $\rightarrow$ data masuk ke `classroom_attendances`.
   - Jalankan ulang tanggal yang sama $\rightarrow$ tidak duplikat.
   - Jalankan pada tanggal yang harinya `false` $\rightarrow$ tidak ada data baru dibuat.
3. [ ] **Superadmin — Ganti Mentor:**
   - Pada absensi berstatus **Belum Absen**, ubah mentor ke mentor lain di kelas tersebut $\rightarrow$ berhasil tersimpan.
   - Setelah mentor men-submit absensi, pastikan dropdown ganti mentor berubah menjadi badge **Terkunci**.
4. [ ] **Admin Sesi — Notifikasi & Form Absensi:**
   - Login sebagai `admin_sesi` yang memiliki jadwal absensi belum diisi $\rightarrow$ banner **Pemberitahuan Jadwal Absensi** muncul di `/admin-sesi`.
   - Klik **Isi Absensi** (atau melalui Detail Classroom $\rightarrow$ section **Jadwal & Absensi Pertemuan**).
   - Pastikan `meeting_date` otomatis terisi dan tidak bisa diedit.
   - Coba submit tanpa `file_materi` dan tanpa `link_materi` $\rightarrow$ muncul error validasi.
   - Submit dengan `screenshoot_zoom` + `link_materi` saja $\rightarrow$ berhasil; uji juga dengan `screenshoot_zoom` + `file_materi` saja $\rightarrow$ berhasil.
   - Setelah submit, pemberitahuan di dashboard hilang dan bukti screenshot/materi dapat dibuka oleh mentor maupun superadmin.
5. [ ] **Automated Test:**
   - `php artisan test --filter=ClassroomScheduleAttendanceTest` $\rightarrow$ semua **PASS**.
   - `php artisan test` $\rightarrow$ seluruh test suite project **PASS**.
