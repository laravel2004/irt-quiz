# Rencana Implementasi: Modul Classroom (`/admin/classrooms`)

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk membangun modul baru **Classroom** pada panel `/admin` di sistem JagoBelajar Tryout IRT.

> **Penting:** Ikuti langkah secara berurutan dari **Langkah 1** sampai **Langkah 8**. Jangan melewati validasi role di backend maupun penulisan automated test di akhir.

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Konteks Sistem Saat Ini
- **Framework:** Laravel 13 (PHP 8.3+) dengan Blade Template + Vanilla JavaScript (`fetch` API).
- **Database:** MySQL (production/local) dan SQLite in-memory (`phpunit.xml` untuk testing).
- **Format JSON API Admin:** Menggunakan trait `App\Traits\ResponseTrait`:
  - `successResponse($data, $message, $code)` $\rightarrow$ `{ status: 'success', message: '...', data: ... }`
  - `errorResponse($message, $code, $data)` $\rightarrow$ `{ status: 'error', message: '...', data: ... }`
  - `validationResponse($errors, $message)` $\rightarrow$ HTTP `422` `{ status: 'error', message: 'Validation Error', data: { field: [...] } }`
- **Role yang ada di tabel `users` (kolom `role`):**
  - `superadmin`: Akses penuh seluruh menu `/admin/*`.
  - `admin_sesi`: Admin Sesi (sekaligus calon **Mentor** pada modul Classroom).
  - `admin`: Admin terbatas pada sesi yang ditugaskan.
  - `basic`: Peserta ujian (calon **Siswa** pada modul Classroom).

### 1.2. Kebutuhan Fitur Baru: Modul Classroom
Modul baru diakses melalui menu **`/admin/classrooms`** dan memiliki data berikut:
1. **Nama Class (`name`)**: Teks wajib (maksimal 255 karakter), contoh: `"Kelas Intensif UTBK - Batch 1"`.
2. **Deskripsi (`description`)**: Teks opsional yang menjelaskan detail/catatan kelas.
3. **Status Aktif (`is_active`)**: Boolean (`true` = Aktif, `false` = Nonaktif), default `true`. Dapat diubah melalui form edit maupun tombol toggle status 1-klik.
4. **Mentor (`classroom_mentor`)**:
   - Daftar user yang berperan sebagai mentor di kelas tersebut.
   - **WAJIB** memiliki role **`admin_sesi`** (tidak boleh `basic`, `admin`, atau `superadmin`).
   - Memiliki atribut **`is_priority`** (`boolean`, default `false`) untuk menandai **Mentor Utama** di kelas tersebut.
   - **Aturan Bisnis `is_priority`:** Dalam satu kelas, maksimal hanya boleh ada **1 Mentor Utama** (`is_priority = true`). Ketika mentor lain dipilih sebagai mentor utama, seluruh mentor lain di kelas yang sama otomatis di-reset menjadi `is_priority = false`.
5. **Siswa (`classroom_student`)**:
   - Daftar user yang terdaftar sebagai siswa di kelas tersebut.
   - **WAJIB** memiliki role **`basic`** (peserta ujian).

### 1.3. Aturan Hak Akses (Authorization)
- Seluruh route `/admin/classrooms*` berada di dalam middleware `AdminMiddleware` dan `SuperAdminMiddleware` (sama seperti `categories`, `questions`, `quizzes`, dan `participants`).
- Hanya user dengan `role === 'superadmin'` yang dapat mengakses dan mengelola modul Classroom.
- User dengan role `admin_sesi`, `admin`, atau `basic` akan ditolak dengan HTTP **403 Forbidden**.
- Guest (belum login) akan di-redirect ke halaman login (`route('login')`).

---

## 2. Desain Skema Database & Relasi (Normalisasi 1NF)

> **Aturan Keras Skema MySQL (1NF):**
> **DILARANG** menyimpan daftar mentor atau daftar siswa dalam kolom `JSON`, `TEXT`, atau comma-separated string (`1,2,3`) di tabel `classrooms`. Semua relasi mentor dan siswa **WAJIB** disimpan di tabel transaksi terpisah dengan Foreign Key, Unique Constraint, dan `ON DELETE CASCADE`.

Arsitektur database terdiri dari **1 Tabel Master** (`classrooms`) dan **2 Tabel Transaksi / Pivot** (`classroom_mentor` dan `classroom_student`):

### 2.1. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    classrooms ||--o{ classroom_mentor : "memiliki banyak"
    users ||--o{ classroom_mentor : "menjadi mentor"
    classrooms ||--o{ classroom_student : "memiliki banyak"
    users ||--o{ classroom_student : "menjadi siswa"

    classrooms {
        bigint id PK
        varchar name "NOT NULL (max 255)"
        text description "NULLABLE"
        boolean is_active "DEFAULT true"
        timestamp created_at
        timestamp updated_at
    }

    classroom_mentor {
        bigint id PK
        bigint classroom_id FK "ON DELETE CASCADE"
        bigint user_id FK "role = admin_sesi, ON DELETE CASCADE"
        boolean is_priority "DEFAULT false (Mentor Utama)"
        timestamp created_at
        timestamp updated_at
    }

    classroom_student {
        bigint id PK
        bigint classroom_id FK "ON DELETE CASCADE"
        bigint user_id FK "role = basic, ON DELETE CASCADE"
        timestamp created_at
        timestamp updated_at
    }

    users {
        bigint id PK
        varchar name
        varchar email
        varchar role "superadmin | admin_sesi | admin | basic"
    }
```

### 2.2. Spesifikasi Detail Kolom & Constraint

#### A. Tabel `classrooms` (Tabel Master)
*(Menggunakan nama plural `classrooms` agar konsisten dengan seluruh tabel master lain di repo ini seperti `users`, `categories`, `exam_sessions`, `quizzes`.)*

| Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID unik kelas |
| `name` | `VARCHAR(255)` | `NOT NULL` | Nama class |
| `description` | `TEXT` | `NULLABLE` | Deskripsi class |
| `is_active` | `BOOLEAN` (`TINYINT(1)`) | `NOT NULL`, `DEFAULT true` | Status aktif/nonaktif kelas |
| `created_at` | `TIMESTAMP` | `NULLABLE` | Waktu dibuat |
| `updated_at` | `TIMESTAMP` | `NULLABLE` | Waktu diperbarui |

#### B. Tabel `classroom_mentor` (Tabel Transaksi Mentor)
| Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID transaksi mentor |
| `classroom_id` | `BIGINT UNSIGNED` | `FK -> classrooms(id) ON DELETE CASCADE` | Relasi ke kelas |
| `user_id` | `BIGINT UNSIGNED` | `FK -> users(id) ON DELETE CASCADE`, `INDEX` | Relasi ke user mentor (`role = 'admin_sesi'`) |
| `is_priority` | `BOOLEAN` (`TINYINT(1)`) | `NOT NULL`, `DEFAULT false` | Penanda mentor utama (`true`/`false`) |
| `created_at` | `TIMESTAMP` | `NULLABLE` | Waktu ditambahkan |
| `updated_at` | `TIMESTAMP` | `NULLABLE` | Waktu diperbarui |
| **Unique Key** | `(classroom_id, user_id)` | `UNIQUE` (`classroom_mentor_unique`) | Mencegah duplikasi mentor di kelas yang sama |

#### C. Tabel `classroom_student` (Tabel Transaksi Siswa)
| Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID transaksi siswa |
| `classroom_id` | `BIGINT UNSIGNED` | `FK -> classrooms(id) ON DELETE CASCADE` | Relasi ke kelas |
| `user_id` | `BIGINT UNSIGNED` | `FK -> users(id) ON DELETE CASCADE`, `INDEX` | Relasi ke user siswa (`role = 'basic'`) |
| `created_at` | `TIMESTAMP` | `NULLABLE` | Waktu ditambahkan |
| `updated_at` | `TIMESTAMP` | `NULLABLE` | Waktu diperbarui |
| **Unique Key** | `(classroom_id, user_id)` | `UNIQUE` (`classroom_student_unique`) | Mencegah duplikasi siswa di kelas yang sama |

---

## 3. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `database/migrations/xxxx_create_classrooms_table.php` | File Baru | Migrasi tabel master `classrooms` |
| 2 | `database/migrations/xxxx_create_classroom_mentor_table.php` | File Baru | Migrasi tabel transaksi `classroom_mentor` (termasuk `is_priority`) |
| 3 | `database/migrations/xxxx_create_classroom_student_table.php` | File Baru | Migrasi tabel transaksi `classroom_student` |
| 4 | `app/Models/Classroom.php` | File Baru | Model `Classroom` beserta relasi `mentors`, `students`, `classroomMentors`, `classroomStudents`, `primaryMentor` |
| 5 | `app/Models/ClassroomMentor.php` | File Baru | Model `ClassroomMentor` (wajib deklarasi `protected $table = 'classroom_mentor'`) |
| 6 | `app/Models/ClassroomStudent.php` | File Baru | Model `ClassroomStudent` (wajib deklarasi `protected $table = 'classroom_student'`) |
| 7 | `app/Models/User.php` | Edit | Tambahkan relasi `mentoredClassrooms()` dan `enrolledClassrooms()` |
| 8 | `routes/web.php` | Edit | Daftarkan route CRUD Classroom, toggle status, dan manajemen mentor/siswa di dalam grup `SuperAdminMiddleware` |
| 9 | `app/Http/Controllers/Admin/ClassroomController.php` | File Baru | Controller utama CRUD Classroom, validasi role mentor/siswa, toggle `is_active`, dan pengelolaan `is_priority` |
| 10 | `resources/views/layouts/admin.blade.php` | Edit | Tambahkan menu sidebar **Classroom** khusus untuk `superadmin` |
| 11 | `resources/views/admin/classrooms/index.blade.php` | File Baru | Halaman daftar Classroom, pencarian, filter status, dan Modal Create/Edit (pilih mentor + mentor utama + siswa) |
| 12 | `resources/views/admin/classrooms/show.blade.php` | File Baru | Halaman detail Classroom untuk mengelola daftar mentor (set mentor utama/hapus/tambah) dan siswa (tambah/hapus) |
| 13 | `tests/Feature/ClassroomModuleTest.php` | File Baru | Automated Feature Test untuk seluruh alur, validasi role, `is_active`, `is_priority`, relasi, dan cascade delete |

---

## 4. Rincian Langkah Implementasi (Step-by-Step)

### Langkah 1: Buat 3 Database Migration

Jalankan 3 perintah artisan berikut secara berurutan agar urutan timestamp migration benar (`classrooms` dibuat lebih dulu sebelum tabel transaksi yang memiliki foreign key ke `classrooms`):

```bash
php artisan make:migration create_classrooms_table
php artisan make:migration create_classroom_mentor_table
php artisan make:migration create_classroom_student_table
```

#### 1.1. Isi file `database/migrations/xxxx_create_classrooms_table.php`
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classrooms');
    }
};
```

#### 1.2. Isi file `database/migrations/xxxx_create_classroom_mentor_table.php`
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_mentor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->boolean('is_priority')->default(false);
            $table->timestamps();

            $table->unique(['classroom_id', 'user_id'], 'classroom_mentor_unique');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_mentor');
    }
};
```

#### 1.3. Isi file `database/migrations/xxxx_create_classroom_student_table.php`
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained('classrooms')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->timestamps();

            $table->unique(['classroom_id', 'user_id'], 'classroom_student_unique');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_student');
    }
};
```

#### 1.4. Jalankan Migration
```bash
php artisan migrate
```
Pastikan ke-3 migration sukses dijalankan tanpa error.

---

### Langkah 2: Buat 3 Eloquent Model & Update `User` Model

> **Perhatian Penting:** Nama tabel transaksi berbentuk **singular** (`classroom_mentor` dan `classroom_student`). Model `ClassroomMentor` dan `ClassroomStudent` **WAJIB** mendefinisikan `protected $table = '...'` secara eksplisit agar Eloquent tidak mencari tabel `classroom_mentors` / `classroom_students`.

#### 2.1. Buat file `app/Models/Classroom.php`
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classroom extends Model
{
    use HasFactory;

    protected $table = 'classrooms';

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Relasi 1:N ke tabel transaksi classroom_mentor.
     */
    public function classroomMentors(): HasMany
    {
        return $this->hasMany(ClassroomMentor::class, 'classroom_id');
    }

    /**
     * Relasi 1:N ke tabel transaksi classroom_student.
     */
    public function classroomStudents(): HasMany
    {
        return $this->hasMany(ClassroomStudent::class, 'classroom_id');
    }

    /**
     * Relasi N:M ke User (Mentor dengan role admin_sesi).
     * Diurutkan agar mentor utama (is_priority = true) selalu tampil paling atas.
     */
    public function mentors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_mentor', 'classroom_id', 'user_id')
            ->withPivot('is_priority')
            ->withTimestamps()
            ->orderByPivot('is_priority', 'desc')
            ->orderBy('users.name');
    }

    /**
     * Relasi N:M khusus untuk mengambil Mentor Utama (is_priority = true).
     */
    public function priorityMentors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_mentor', 'classroom_id', 'user_id')
            ->withPivot('is_priority')
            ->wherePivot('is_priority', true)
            ->withTimestamps();
    }

    /**
     * Relasi N:M ke User (Siswa dengan role basic).
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_student', 'classroom_id', 'user_id')
            ->withTimestamps()
            ->orderBy('users.name');
    }
}
```

#### 2.2. Buat file `app/Models/ClassroomMentor.php`
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomMentor extends Model
{
    use HasFactory;

    protected $table = 'classroom_mentor';

    protected $fillable = [
        'classroom_id',
        'user_id',
        'is_priority',
    ];

    protected $casts = [
        'is_priority' => 'boolean',
    ];

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
```

#### 2.3. Buat file `app/Models/ClassroomStudent.php`
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomStudent extends Model
{
    use HasFactory;

    protected $table = 'classroom_student';

    protected $fillable = [
        'classroom_id',
        'user_id',
    ];

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
```

#### 2.4. Edit file `app/Models/User.php`
Buka `app/Models/User.php`. **Jangan hapus** attribute `#[Fillable(...)]`, `#[Hidden(...)]`, atau method yang sudah ada. Tambahkan 2 method relasi berikut tepat di bawah method `xp()`:

```php
    public function mentoredClassrooms()
    {
        return $this->belongsToMany(Classroom::class, 'classroom_mentor', 'user_id', 'classroom_id')
            ->withPivot('is_priority')
            ->withTimestamps();
    }

    public function enrolledClassrooms()
    {
        return $this->belongsToMany(Classroom::class, 'classroom_student', 'user_id', 'classroom_id')
            ->withTimestamps();
    }
```

---

### Langkah 3: Daftarkan Routes di `routes/web.php`

Buka file `routes/web.php`. Cari blok middleware `SuperAdminMiddleware`:

```php
    // Routes exclusively for Superadmin
    Route::middleware(\App\Http\Middleware\SuperAdminMiddleware::class)->group(function () {
        ...
```

Di dalam blok `SuperAdminMiddleware` tersebut (misalnya tepat di bawah blok `// Cetak Raport` sebelum penutup `});`), tambahkan route berikut:

```php
        // Modul Classroom
        Route::get('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'index'])->name('admin.classrooms.index');
        Route::post('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'store'])->name('admin.classrooms.store');
        Route::get('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'show'])->name('admin.classrooms.show');
        Route::put('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'update'])->name('admin.classrooms.update');
        Route::delete('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'destroy'])->name('admin.classrooms.destroy');
        Route::patch('/admin/classrooms/{id}/toggle-status', [\App\Http\Controllers\Admin\ClassroomController::class, 'toggleStatus'])->name('admin.classrooms.toggle-status');

        // Manajemen Mentor & Siswa di dalam Classroom
        Route::post('/admin/classrooms/{id}/mentors', [\App\Http\Controllers\Admin\ClassroomController::class, 'addMentors'])->name('admin.classrooms.mentors.store');
        Route::patch('/admin/classrooms/{id}/mentors/{userId}/priority', [\App\Http\Controllers\Admin\ClassroomController::class, 'setPriorityMentor'])->name('admin.classrooms.mentors.priority');
        Route::delete('/admin/classrooms/{id}/mentors/{userId}', [\App\Http\Controllers\Admin\ClassroomController::class, 'removeMentor'])->name('admin.classrooms.mentors.destroy');
        Route::post('/admin/classrooms/{id}/students', [\App\Http\Controllers\Admin\ClassroomController::class, 'addStudents'])->name('admin.classrooms.students.store');
        Route::delete('/admin/classrooms/{id}/students/{userId}', [\App\Http\Controllers\Admin\ClassroomController::class, 'removeStudent'])->name('admin.classrooms.students.destroy');
```

---

### Langkah 4: Buat Controller `app/Http/Controllers/Admin/ClassroomController.php`

Buat file baru `app/Http/Controllers/Admin/ClassroomController.php` dengan kode lengkap berikut:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomMentor;
use App\Models\User;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ClassroomController extends Controller
{
    use ResponseTrait;

    /**
     * Menampilkan daftar classroom dengan fitur pencarian & filter status is_active.
     */
    public function index(Request $request)
    {
        $query = Classroom::with(['mentors'])
            ->withCount(['mentors', 'students'])
            ->latest();

        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%'])
                    ->orWhereRaw('LOWER(description) LIKE ?', ['%' . $search . '%']);
            });
        }

        if ($request->filled('status') && in_array($request->status, ['active', 'inactive'], true)) {
            $query->where('is_active', $request->status === 'active');
        }

        $classrooms = $query->paginate(10)->withQueryString();

        // Daftar kandidat mentor (WAJIB role = admin_sesi)
        $availableMentors = User::where('role', 'admin_sesi')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // Daftar kandidat siswa (WAJIB role = basic)
        $availableStudents = User::where('role', 'basic')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'jenjang']);

        if ($request->ajax() || $request->wantsJson()) {
            return $this->successResponse($classrooms->items(), 'Classrooms retrieved successfully');
        }

        return view('admin.classrooms.index', compact('classrooms', 'availableMentors', 'availableStudents'));
    }

    /**
     * Membuat classroom baru beserta relasi mentor (admin_sesi + is_priority) dan siswa (basic).
     */
    public function store(Request $request)
    {
        $mentorIds = array_values(array_unique(array_map('intval', (array) $request->input('mentor_ids', []))));
        $studentIds = array_values(array_unique(array_map('intval', (array) $request->input('student_ids', []))));

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'mentor_ids' => ['required', 'array', 'min:1'],
            'mentor_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'admin_sesi')),
            ],
            'priority_mentor_id' => [
                'nullable',
                'integer',
                Rule::in($mentorIds),
            ],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'basic')),
            ],
        ], [
            'name.required' => 'Nama class wajib diisi.',
            'mentor_ids.required' => 'Minimal pilih 1 mentor (Admin Sesi).',
            'mentor_ids.min' => 'Minimal pilih 1 mentor (Admin Sesi).',
            'mentor_ids.*.exists' => 'User yang dipilih sebagai mentor harus memiliki role admin_sesi.',
            'priority_mentor_id.in' => 'Mentor utama harus termasuk dalam daftar mentor yang dipilih.',
            'student_ids.*.exists' => 'User yang dipilih sebagai siswa harus memiliki role basic.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $priorityMentorId = $request->filled('priority_mentor_id')
            ? (int) $request->input('priority_mentor_id')
            : null;

        $classroom = DB::transaction(function () use ($request, $mentorIds, $studentIds, $priorityMentorId) {
            $classroom = Classroom::create([
                'name' => $request->input('name'),
                'description' => $request->input('description'),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);

            $mentorSyncData = [];
            foreach ($mentorIds as $mentorId) {
                $mentorSyncData[$mentorId] = [
                    'is_priority' => ($priorityMentorId !== null && $mentorId === $priorityMentorId),
                ];
            }
            $classroom->mentors()->sync($mentorSyncData);

            if (! empty($studentIds)) {
                $classroom->students()->sync($studentIds);
            }

            return $classroom->load(['mentors', 'students']);
        });

        return $this->successResponse($classroom, 'Classroom berhasil dibuat.', 201);
    }

    /**
     * Menampilkan detail classroom (atau JSON untuk mengisi Edit Modal).
     */
    public function show(Request $request, int $id)
    {
        $classroom = Classroom::with(['mentors', 'students'])->find($id);

        if (! $classroom) {
            if ($request->ajax() || $request->wantsJson()) {
                return $this->errorResponse('Classroom tidak ditemukan.', 404);
            }

            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        if ($request->ajax() || $request->wantsJson()) {
            $priorityMentor = $classroom->mentors->first(fn ($mentor) => (bool) $mentor->pivot->is_priority);

            return $this->successResponse([
                'id' => $classroom->id,
                'name' => $classroom->name,
                'description' => $classroom->description,
                'is_active' => (bool) $classroom->is_active,
                'mentor_ids' => $classroom->mentors->pluck('id')->values(),
                'priority_mentor_id' => $priorityMentor?->id,
                'student_ids' => $classroom->students->pluck('id')->values(),
                'mentors' => $classroom->mentors,
                'students' => $classroom->students,
            ]);
        }

        $assignedMentorIds = $classroom->mentors->pluck('id')->toArray();
        $assignedStudentIds = $classroom->students->pluck('id')->toArray();

        $availableMentors = User::where('role', 'admin_sesi')
            ->whereNotIn('id', $assignedMentorIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $availableStudents = User::where('role', 'basic')
            ->whereNotIn('id', $assignedStudentIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'jenjang']);

        return view('admin.classrooms.show', compact('classroom', 'availableMentors', 'availableStudents'));
    }

    /**
     * Memperbarui data classroom beserta sinkronisasi mentor (is_priority) dan siswa.
     */
    public function update(Request $request, int $id)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $mentorIds = array_values(array_unique(array_map('intval', (array) $request->input('mentor_ids', []))));
        $studentIds = array_values(array_unique(array_map('intval', (array) $request->input('student_ids', []))));

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
            'mentor_ids' => ['required', 'array', 'min:1'],
            'mentor_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'admin_sesi')),
            ],
            'priority_mentor_id' => [
                'nullable',
                'integer',
                Rule::in($mentorIds),
            ],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'basic')),
            ],
        ], [
            'name.required' => 'Nama class wajib diisi.',
            'mentor_ids.required' => 'Minimal pilih 1 mentor (Admin Sesi).',
            'mentor_ids.min' => 'Minimal pilih 1 mentor (Admin Sesi).',
            'mentor_ids.*.exists' => 'User yang dipilih sebagai mentor harus memiliki role admin_sesi.',
            'priority_mentor_id.in' => 'Mentor utama harus termasuk dalam daftar mentor yang dipilih.',
            'student_ids.*.exists' => 'User yang dipilih sebagai siswa harus memiliki role basic.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $priorityMentorId = $request->filled('priority_mentor_id')
            ? (int) $request->input('priority_mentor_id')
            : null;

        DB::transaction(function () use ($classroom, $request, $mentorIds, $studentIds, $priorityMentorId) {
            $classroom->update([
                'name' => $request->input('name'),
                'description' => $request->input('description'),
                'is_active' => $request->boolean('is_active'),
            ]);

            $mentorSyncData = [];
            foreach ($mentorIds as $mentorId) {
                $mentorSyncData[$mentorId] = [
                    'is_priority' => ($priorityMentorId !== null && $mentorId === $priorityMentorId),
                ];
            }
            $classroom->mentors()->sync($mentorSyncData);
            $classroom->students()->sync($studentIds);
        });

        return $this->successResponse($classroom->fresh(['mentors', 'students']), 'Classroom berhasil diperbarui.');
    }

    /**
     * Menghapus classroom (baris di classroom_mentor & classroom_student otomatis ikut terhapus via cascade).
     */
    public function destroy(int $id)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $classroom->delete();

        return $this->successResponse(null, 'Classroom berhasil dihapus.');
    }

    /**
     * Toggle status is_active (Aktif <-> Nonaktif) secara cepat.
     */
    public function toggleStatus(int $id)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $classroom->update([
            'is_active' => ! $classroom->is_active,
        ]);

        $statusLabel = $classroom->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return $this->successResponse([
            'id' => $classroom->id,
            'is_active' => (bool) $classroom->is_active,
        ], "Classroom berhasil {$statusLabel}.");
    }

    /**
     * Menambahkan 1 atau lebih mentor (role admin_sesi) ke classroom dari halaman detail.
     */
    public function addMentors(Request $request, int $id)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $mentorIds = array_values(array_unique(array_map('intval', (array) $request->input('mentor_ids', []))));

        $validator = Validator::make($request->all(), [
            'mentor_ids' => ['required', 'array', 'min:1'],
            'mentor_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'admin_sesi')),
            ],
            'priority_mentor_id' => [
                'nullable',
                'integer',
                Rule::in($mentorIds),
            ],
        ], [
            'mentor_ids.required' => 'Pilih minimal 1 mentor.',
            'mentor_ids.*.exists' => 'User yang dipilih sebagai mentor harus memiliki role admin_sesi.',
            'priority_mentor_id.in' => 'Mentor utama harus termasuk dalam daftar mentor yang ditambahkan.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $priorityMentorId = $request->filled('priority_mentor_id')
            ? (int) $request->input('priority_mentor_id')
            : null;

        DB::transaction(function () use ($classroom, $mentorIds, $priorityMentorId) {
            if ($priorityMentorId !== null) {
                ClassroomMentor::where('classroom_id', $classroom->id)
                    ->update(['is_priority' => false]);
            }

            $attachData = [];
            foreach ($mentorIds as $mentorId) {
                $attachData[$mentorId] = [
                    'is_priority' => ($priorityMentorId !== null && $mentorId === $priorityMentorId),
                ];
            }

            $classroom->mentors()->syncWithoutDetaching($attachData);
        });

        return $this->successResponse($classroom->fresh('mentors'), 'Mentor berhasil ditambahkan ke classroom.');
    }

    /**
     * Menetapkan 1 mentor sebagai Mentor Utama (is_priority = true) dan mereset mentor lain di kelas ini menjadi false.
     */
    public function setPriorityMentor(int $id, int $userId)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $targetPivot = ClassroomMentor::where('classroom_id', $classroom->id)
            ->where('user_id', $userId)
            ->first();

        if (! $targetPivot) {
            return $this->errorResponse('Mentor tidak terdaftar di classroom ini.', 404);
        }

        DB::transaction(function () use ($classroom, $userId) {
            ClassroomMentor::where('classroom_id', $classroom->id)
                ->update(['is_priority' => false]);

            ClassroomMentor::where('classroom_id', $classroom->id)
                ->where('user_id', $userId)
                ->update(['is_priority' => true]);
        });

        return $this->successResponse($classroom->fresh('mentors'), 'Mentor utama berhasil diperbarui.');
    }

    /**
     * Menghapus mentor dari classroom (detach dari tabel classroom_mentor).
     */
    public function removeMentor(int $id, int $userId)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $detached = $classroom->mentors()->detach($userId);
        if ($detached === 0) {
            return $this->errorResponse('Mentor tidak terdaftar di classroom ini.', 404);
        }

        return $this->successResponse(null, 'Mentor berhasil dihapus dari classroom.');
    }

    /**
     * Menambahkan 1 atau lebih siswa (role basic) ke classroom dari halaman detail.
     */
    public function addStudents(Request $request, int $id)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $studentIds = array_values(array_unique(array_map('intval', (array) $request->input('student_ids', []))));

        $validator = Validator::make($request->all(), [
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'basic')),
            ],
        ], [
            'student_ids.required' => 'Pilih minimal 1 siswa.',
            'student_ids.*.exists' => 'User yang dipilih sebagai siswa harus memiliki role basic.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $classroom->students()->syncWithoutDetaching($studentIds);

        return $this->successResponse($classroom->fresh('students'), 'Siswa berhasil ditambahkan ke classroom.');
    }

    /**
     * Menghapus siswa dari classroom (detach dari tabel classroom_student).
     */
    public function removeStudent(int $id, int $userId)
    {
        $classroom = Classroom::find($id);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $detached = $classroom->students()->detach($userId);
        if ($detached === 0) {
            return $this->errorResponse('Siswa tidak terdaftar di classroom ini.', 404);
        }

        return $this->successResponse(null, 'Siswa berhasil dihapus dari classroom.');
    }
}
```

---

### Langkah 5: Tambahkan Menu Navigasi "Classroom" di Sidebar Admin

Buka file `resources/views/layouts/admin.blade.php`.
Cari blok `@if(auth()->user()->role === 'superadmin')` sekitar baris **84–91** (yang berisi menu `Manajemen Peserta`):

```blade
            @if(auth()->user()->role === 'superadmin')
            <li class="nav-item">
                <a href="{{ route('admin.participants.index') }}" class="nav-link {{ request()->routeIs('admin.participants.*') ? 'active' : '' }}">
                    <i class="fas fa-users"></i>
                    <span>Manajemen Peserta</span>
                </a>
            </li>
            @endif
```

Ubah menjadi:

```blade
            @if(auth()->user()->role === 'superadmin')
            <li class="nav-item">
                <a href="{{ route('admin.classrooms.index') }}" class="nav-link {{ request()->routeIs('admin.classrooms.*') ? 'active' : '' }}">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Classroom</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.participants.index') }}" class="nav-link {{ request()->routeIs('admin.participants.*') ? 'active' : '' }}">
                    <i class="fas fa-users"></i>
                    <span>Manajemen Peserta</span>
                </a>
            </li>
            @endif
```

---

### Langkah 6: Buat View Daftar Classroom (`resources/views/admin/classrooms/index.blade.php`)

Buat folder `resources/views/admin/classrooms/` dan buat file `resources/views/admin/classrooms/index.blade.php`.
View ini menggunakan class CSS yang sudah tersedia di `public/css/app.css` (`.glass`, `.data-table`, `.form-group`, `.form-input`, `.modal-overlay`, `.modal-content`, `.btn-primary`, `.btn-icon`, `.badge`) serta helper global `showToast()` dan `customConfirm()` dari `layouts/admin.blade.php`.

```blade
@extends('layouts.admin')

@section('title', 'Manajemen Classroom')
@section('header_title', 'Manajemen Classroom')

@section('content')
<div class="glass animate-fade-in" style="padding: 32px; margin-bottom: 24px;">
    <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px; gap: 20px; flex-wrap: wrap;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Daftar Classroom</h3>
            <p style="color: var(--text-secondary); font-size: 0.9rem;">Kelola kelas, mentor (Admin Sesi), mentor utama, dan siswa peserta ujian.</p>
        </div>

        <div class="flex-stack-mobile" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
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

            <button type="button" class="btn-primary" onclick="openClassroomModal('create')" style="flex-shrink: 0;">
                <i class="fas fa-plus"></i> Tambah Classroom
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 60px;">ID</th>
                    <th>NAMA CLASS</th>
                    <th>MENTOR (ADMIN SESI)</th>
                    <th style="width: 120px; text-align: center;">SISWA</th>
                    <th style="width: 130px; text-align: center;">STATUS</th>
                    <th style="width: 160px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($classrooms as $classroom)
                <tr id="row-{{ $classroom->id }}">
                    <td>#{{ $classroom->id }}</td>
                    <td>
                        <div style="font-weight: 600; color: var(--text-primary);">{{ $classroom->name }}</div>
                        @if($classroom->description)
                            <div style="font-size: 0.82rem; color: var(--text-secondary); margin-top: 2px;">
                                {{ \Illuminate\Support\Str::limit($classroom->description, 70) }}
                            </div>
                        @endif
                    </td>
                    <td>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                            @forelse($classroom->mentors as $mentor)
                                @if($mentor->pivot->is_priority)
                                    <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); font-size: 0.78rem; padding: 4px 10px;">
                                        <i class="fas fa-star" style="margin-right: 4px;"></i>{{ $mentor->name }} (Utama)
                                    </span>
                                @else
                                    <span class="badge" style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; font-size: 0.78rem; padding: 4px 10px;">
                                        {{ $mentor->name }}
                                    </span>
                                @endif
                            @empty
                                <span style="color: var(--text-secondary); font-size: 0.85rem;">-</span>
                            @endforelse
                        </div>
                    </td>
                    <td style="text-align: center;">
                        <span class="badge" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; font-weight: 600;">
                            {{ $classroom->students_count }} Siswa
                        </span>
                    </td>
                    <td style="text-align: center;">
                        <button type="button"
                                onclick="toggleClassroomStatus({{ $classroom->id }})"
                                title="Klik untuk ubah status"
                                class="badge"
                                style="cursor: pointer; border: none; padding: 6px 12px; font-weight: 600; {{ $classroom->is_active ? 'background: rgba(16, 185, 129, 0.12); color: #059669;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                            <i class="fas {{ $classroom->is_active ? 'fa-check-circle' : 'fa-times-circle' }}" style="margin-right: 4px;"></i>
                            {{ $classroom->is_active ? 'Aktif' : 'Nonaktif' }}
                        </button>
                    </td>
                    <td style="text-align: center;">
                        <a href="{{ route('admin.classrooms.show', $classroom->id) }}" class="btn-icon" title="Detail & Kelola Anggota" style="color: #2563eb;">
                            <i class="fas fa-eye"></i>
                        </a>
                        <button type="button" class="btn-icon" onclick="openEditClassroomModal({{ $classroom->id }})" title="Edit Classroom">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button type="button" class="btn-icon delete" onclick="deleteClassroom({{ $classroom->id }})" title="Hapus Classroom">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-secondary);">
                        Belum ada classroom yang dibuat.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top: 24px; display: flex; justify-content: center;">
        {{ $classrooms->links() }}
    </div>
</div>

<!-- Create / Edit Classroom Modal -->
<div class="modal-overlay" id="classroomModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 720px; max-height: 90vh; overflow-y: auto;">
        <div class="modal-header">
            <h3 id="classroomModalTitle">Tambah Classroom</h3>
            <button type="button" class="close-modal" onclick="closeClassroomModal()">&times;</button>
        </div>

        <form id="classroomForm">
            @csrf
            <input type="hidden" id="classroomId">

            <div class="form-group">
                <label for="classroomName">Nama Class <span style="color: #ef4444;">*</span></label>
                <input type="text" id="classroomName" name="name" class="form-input" placeholder="Contoh: Kelas Intensif UTBK - Batch 1" required>
                <span class="error-msg" id="error-name" style="color: #ef4444; font-size: 0.8rem; display: none; margin-top: 4px;"></span>
            </div>

            <div class="form-group">
                <label for="classroomDescription">Deskripsi</label>
                <textarea id="classroomDescription" name="description" class="form-input" rows="3" placeholder="Tuliskan deskripsi singkat mengenai kelas ini..."></textarea>
                <span class="error-msg" id="error-description" style="color: #ef4444; font-size: 0.8rem; display: none; margin-top: 4px;"></span>
            </div>

            <div class="form-group" style="display: flex; align-items: center; gap: 10px;">
                <input type="checkbox" id="classroomIsActive" name="is_active" checked style="width: 18px; height: 18px; cursor: pointer;">
                <label for="classroomIsActive" style="margin-bottom: 0; cursor: pointer; font-weight: 600; color: var(--text-primary);">
                    Status Kelas Aktif
                </label>
            </div>

            <!-- Pilih Mentor (Role: admin_sesi) & Mentor Utama (is_priority) -->
            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label style="margin-bottom: 0;">Mentor (Admin Sesi) <span style="color: #ef4444;">*</span></label>
                    <span id="mentorCountLabel" style="font-size: 0.8rem; color: var(--text-secondary);">0 mentor dipilih</span>
                </div>
                <input type="text" id="searchMentorInput" class="form-input" placeholder="Cari mentor..." style="margin-bottom: 8px; padding: 8px 12px;" oninput="filterChecklist('searchMentorInput', '.mentor-item')">

                <div style="border: 1px solid var(--glass-border); border-radius: 8px; max-height: 180px; overflow-y: auto; padding: 8px; background: #f8fafc;">
                    @forelse($availableMentors as $mentor)
                        <div class="mentor-item" data-search="{{ strtolower($mentor->name . ' ' . $mentor->email) }}" style="display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; border-radius: 6px; background: #ffffff; border: 1px solid #e2e8f0; margin-bottom: 6px;">
                            <label style="display: flex; align-items: center; gap: 10px; margin-bottom: 0; cursor: pointer; flex: 1;">
                                <input type="checkbox"
                                       class="mentor-checkbox"
                                       value="{{ $mentor->id }}"
                                       onchange="onMentorToggle({{ $mentor->id }})"
                                       style="width: 16px; height: 16px;">
                                <div>
                                    <div style="font-weight: 600; font-size: 0.9rem; color: var(--text-primary);">{{ $mentor->name }}</div>
                                    <div style="font-size: 0.78rem; color: var(--text-secondary);">{{ $mentor->email }}</div>
                                </div>
                            </label>
                            <label style="display: flex; align-items: center; gap: 6px; margin-bottom: 0; font-size: 0.8rem; color: #b45309; cursor: pointer; white-space: nowrap;">
                                <input type="radio"
                                       name="priority_mentor_id"
                                       class="priority-mentor-radio"
                                       id="priority-radio-{{ $mentor->id }}"
                                       value="{{ $mentor->id }}"
                                       disabled>
                                <span><i class="fas fa-star"></i> Utama</span>
                            </label>
                        </div>
                    @empty
                        <p style="text-align: center; color: var(--text-secondary); font-size: 0.85rem; padding: 16px 0;">
                            Belum ada user dengan role <strong>Admin Sesi</strong>.
                        </p>
                    @endforelse
                </div>
                <span class="error-msg" id="error-mentor_ids" style="color: #ef4444; font-size: 0.8rem; display: none; margin-top: 4px;"></span>
                <span class="error-msg" id="error-priority_mentor_id" style="color: #ef4444; font-size: 0.8rem; display: none; margin-top: 4px;"></span>
            </div>

            <!-- Pilih Siswa (Role: basic) -->
            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label style="margin-bottom: 0;">Daftar Siswa (Peserta Basic)</label>
                    <span id="studentCountLabel" style="font-size: 0.8rem; color: var(--text-secondary);">0 siswa dipilih</span>
                </div>
                <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 8px;">
                    <input type="text" id="searchStudentInput" class="form-input" placeholder="Cari siswa..." style="margin-bottom: 0; padding: 8px 12px; flex: 1;" oninput="filterChecklist('searchStudentInput', '.student-item')">
                    <label style="display: flex; align-items: center; gap: 6px; margin-bottom: 0; font-size: 0.82rem; cursor: pointer; white-space: nowrap;">
                        <input type="checkbox" id="selectAllStudents" onchange="toggleSelectAllStudents(this)">
                        Pilih Semua
                    </label>
                </div>

                <div style="border: 1px solid var(--glass-border); border-radius: 8px; max-height: 200px; overflow-y: auto; padding: 8px; background: #f8fafc;">
                    @forelse($availableStudents as $student)
                        <label class="student-item" data-search="{{ strtolower($student->name . ' ' . $student->email) }}" style="display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 6px; background: #ffffff; border: 1px solid #e2e8f0; margin-bottom: 6px; cursor: pointer;">
                            <input type="checkbox"
                                   class="student-checkbox"
                                   value="{{ $student->id }}"
                                   onchange="updateStudentCounter()"
                                   style="width: 16px; height: 16px;">
                            <div style="flex: 1;">
                                <div style="font-weight: 600; font-size: 0.9rem; color: var(--text-primary);">{{ $student->name }}</div>
                                <div style="font-size: 0.78rem; color: var(--text-secondary);">
                                    {{ $student->email }} {{ $student->jenjang ? '• ' . strtoupper($student->jenjang) : '' }}
                                </div>
                            </div>
                        </label>
                    @empty
                        <p style="text-align: center; color: var(--text-secondary); font-size: 0.85rem; padding: 16px 0;">
                            Belum ada peserta ujian dengan role <strong>Basic</strong>.
                        </p>
                    @endforelse
                </div>
                <span class="error-msg" id="error-student_ids" style="color: #ef4444; font-size: 0.8rem; display: none; margin-top: 4px;"></span>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="button" class="btn-primary" style="background: transparent; border: 1px solid var(--glass-border); color: var(--text-secondary);" onclick="closeClassroomModal()">Batal</button>
                <button type="submit" id="saveClassroomBtn" class="btn-primary" style="flex: 1;">Simpan Classroom</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const classroomModal = document.getElementById('classroomModal');
    const classroomForm = document.getElementById('classroomForm');
    let formMode = 'create';

    function openClassroomModal(mode) {
        formMode = mode;
        document.getElementById('classroomModalTitle').innerText = mode === 'create' ? 'Tambah Classroom' : 'Edit Classroom';
        document.getElementById('classroomId').value = '';
        classroomForm.reset();
        document.getElementById('classroomIsActive').checked = true;
        document.getElementById('searchMentorInput').value = '';
        document.getElementById('searchStudentInput').value = '';
        document.getElementById('selectAllStudents').checked = false;

        // Reset checklist & priority radios
        document.querySelectorAll('.mentor-checkbox').forEach(cb => cb.checked = false);
        document.querySelectorAll('.priority-mentor-radio').forEach(radio => {
            radio.checked = false;
            radio.disabled = true;
        });
        document.querySelectorAll('.student-checkbox').forEach(cb => cb.checked = false);
        filterChecklist('searchMentorInput', '.mentor-item');
        filterChecklist('searchStudentInput', '.student-item');
        updateMentorCounter();
        updateStudentCounter();
        hideErrors();

        classroomModal.classList.add('active');
    }

    function openEditClassroomModal(id) {
        openClassroomModal('edit');
        document.getElementById('classroomId').value = id;

        fetch(`/admin/classrooms/${id}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(res => {
            if (res.status !== 'success') {
                showToast(res.message || 'Gagal memuat data classroom', 'error');
                closeClassroomModal();
                return;
            }
            const data = res.data;
            document.getElementById('classroomName').value = data.name || '';
            document.getElementById('classroomDescription').value = data.description || '';
            document.getElementById('classroomIsActive').checked = Boolean(data.is_active);

            const mentorIds = (data.mentor_ids || []).map(Number);
            document.querySelectorAll('.mentor-checkbox').forEach(cb => {
                const val = Number(cb.value);
                cb.checked = mentorIds.includes(val);
                const radio = document.getElementById(`priority-radio-${val}`);
                if (radio) {
                    radio.disabled = !cb.checked;
                    radio.checked = cb.checked && Number(data.priority_mentor_id) === val;
                }
            });

            const studentIds = (data.student_ids || []).map(Number);
            document.querySelectorAll('.student-checkbox').forEach(cb => {
                cb.checked = studentIds.includes(Number(cb.value));
            });

            updateMentorCounter();
            updateStudentCounter();
        })
        .catch(() => {
            showToast('Terjadi kesalahan saat memuat data.', 'error');
            closeClassroomModal();
        });
    }

    function closeClassroomModal() {
        classroomModal.classList.remove('active');
    }

    function hideErrors() {
        document.querySelectorAll('.error-msg').forEach(el => {
            el.innerText = '';
            el.style.display = 'none';
        });
    }

    function filterChecklist(inputId, itemSelector) {
        const keyword = document.getElementById(inputId).value.toLowerCase().trim();
        document.querySelectorAll(itemSelector).forEach(el => {
            const text = el.getAttribute('data-search') || '';
            el.style.display = text.includes(keyword) ? 'flex' : 'none';
        });
    }

    function onMentorToggle(mentorId) {
        const checkbox = document.querySelector(`.mentor-checkbox[value="${mentorId}"]`);
        const radio = document.getElementById(`priority-radio-${mentorId}`);
        if (radio) {
            radio.disabled = !checkbox.checked;
            if (!checkbox.checked && radio.checked) {
                radio.checked = false;
            }
        }
        updateMentorCounter();
    }

    function updateMentorCounter() {
        const count = document.querySelectorAll('.mentor-checkbox:checked').length;
        document.getElementById('mentorCountLabel').innerText = `${count} mentor dipilih`;
    }

    function updateStudentCounter() {
        const count = document.querySelectorAll('.student-checkbox:checked').length;
        document.getElementById('studentCountLabel').innerText = `${count} siswa dipilih`;
    }

    function toggleSelectAllStudents(masterCheckbox) {
        document.querySelectorAll('.student-item').forEach(item => {
            if (item.style.display !== 'none') {
                const cb = item.querySelector('.student-checkbox');
                if (cb) cb.checked = masterCheckbox.checked;
            }
        });
        updateStudentCounter();
    }

    classroomForm.addEventListener('submit', function(e) {
        e.preventDefault();
        hideErrors();

        const id = document.getElementById('classroomId').value;
        const mentorIds = Array.from(document.querySelectorAll('.mentor-checkbox:checked')).map(cb => Number(cb.value));
        const studentIds = Array.from(document.querySelectorAll('.student-checkbox:checked')).map(cb => Number(cb.value));
        const priorityRadio = document.querySelector('.priority-mentor-radio:checked');

        const payload = {
            name: document.getElementById('classroomName').value,
            description: document.getElementById('classroomDescription').value,
            is_active: document.getElementById('classroomIsActive').checked,
            mentor_ids: mentorIds,
            priority_mentor_id: priorityRadio ? Number(priorityRadio.value) : null,
            student_ids: studentIds
        };

        const url = formMode === 'create' ? "{{ route('admin.classrooms.store') }}" : `/admin/classrooms/${id}`;
        const method = formMode === 'create' ? 'POST' : 'PUT';

        fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message || 'Berhasil disimpan!');
                setTimeout(() => location.reload(), 500);
            } else {
                if (data.data && typeof data.data === 'object') {
                    Object.keys(data.data).forEach(field => {
                        const baseField = field.split('.')[0];
                        const errEl = document.getElementById(`error-${baseField}`);
                        if (errEl) {
                            errEl.innerText = data.data[field][0];
                            errEl.style.display = 'block';
                        }
                    });
                }
                showToast(data.message || 'Periksa kembali input Anda.', 'error');
            }
        })
        .catch(() => showToast('Gagal memproses permintaan.', 'error'));
    });

    function toggleClassroomStatus(id) {
        fetch(`/admin/classrooms/${id}/toggle-status`, {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal mengubah status', 'error');
            }
        });
    }

    function deleteClassroom(id) {
        customConfirm('Hapus classroom ini? Data relasi mentor dan siswa di kelas ini juga akan dihapus.', function() {
            fetch(`/admin/classrooms/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message || 'Classroom berhasil dihapus!');
                    const row = document.getElementById(`row-${id}`);
                    if (row) row.remove();
                } else {
                    showToast(data.message || 'Gagal menghapus classroom.', 'error');
                }
            });
        });
    }
</script>
@endpush
```

---

### Langkah 7: Buat View Detail Classroom (`resources/views/admin/classrooms/show.blade.php`)

Buat file `resources/views/admin/classrooms/show.blade.php` untuk mengelola anggota mentor (tambah, hapus, dan set **Mentor Utama / `is_priority`**) serta daftar siswa secara terpisah:

```blade
@extends('layouts.admin')

@section('title', 'Detail Classroom - ' . $classroom->name)
@section('header_title', 'Detail Classroom')

@section('content')
<div style="margin-bottom: 20px;">
    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>
</div>

<!-- Ringkasan Info Classroom -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
        <div>
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 8px;">
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $classroom->name }}</h2>
                <span class="badge" style="padding: 6px 12px; font-weight: 600; {{ $classroom->is_active ? 'background: rgba(16, 185, 129, 0.12); color: #059669;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                    {{ $classroom->is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </div>
            <p style="color: var(--text-secondary); font-size: 0.92rem; max-width: 720px;">
                {{ $classroom->description ?: 'Tidak ada deskripsi.' }}
            </p>
        </div>

        <button type="button"
                onclick="toggleStatus()"
                class="btn-primary"
                style="background: {{ $classroom->is_active ? '#ef4444' : '#10b981' }};">
            <i class="fas {{ $classroom->is_active ? 'fa-ban' : 'fa-check' }}"></i>
            {{ $classroom->is_active ? 'Nonaktifkan Kelas' : 'Aktifkan Kelas' }}
        </button>
    </div>
</div>

<!-- Section 1: Daftar Mentor (Admin Sesi) -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">
                Daftar Mentor ({{ $classroom->mentors->count() }})
            </h3>
            <p style="color: var(--text-secondary); font-size: 0.85rem;">User dengan role <strong>Admin Sesi</strong> yang mengampu kelas ini.</p>
        </div>
        <button type="button" class="btn-primary" onclick="document.getElementById('addMentorModal').classList.add('active')">
            <i class="fas fa-user-plus"></i> Tambah Mentor
        </button>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>NAMA MENTOR</th>
                    <th>EMAIL</th>
                    <th>STATUS MENTOR</th>
                    <th style="width: 220px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($classroom->mentors as $mentor)
                <tr>
                    <td style="font-weight: 600;">{{ $mentor->name }}</td>
                    <td>{{ $mentor->email }}</td>
                    <td>
                        @if($mentor->pivot->is_priority)
                            <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); padding: 6px 12px; font-weight: 600;">
                                <i class="fas fa-star"></i> Mentor Utama
                            </span>
                        @else
                            <span class="badge" style="background: rgba(100, 116, 139, 0.12); color: #475569; padding: 6px 12px;">
                                Mentor Pendamping
                            </span>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        @if(! $mentor->pivot->is_priority)
                            <button type="button" class="btn-primary" onclick="setPriorityMentor({{ $mentor->id }})" style="padding: 6px 12px; font-size: 0.8rem; background: #f59e0b; margin-right: 6px;">
                                <i class="fas fa-star"></i> Jadikan Utama
                            </button>
                        @endif
                        <button type="button" class="btn-icon delete" onclick="removeMentor({{ $mentor->id }})" title="Hapus dari Kelas">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" style="text-align: center; padding: 32px; color: var(--text-secondary);">
                        Belum ada mentor di classroom ini.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Section 2: Daftar Siswa (Role Basic) -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">
                Daftar Siswa ({{ $classroom->students->count() }})
            </h3>
            <p style="color: var(--text-secondary); font-size: 0.85rem;">Peserta ujian dengan role <strong>Basic</strong> yang tergabung di kelas ini.</p>
        </div>
        <button type="button" class="btn-primary" style="background: #10b981;" onclick="document.getElementById('addStudentModal').classList.add('active')">
            <i class="fas fa-user-plus"></i> Tambah Siswa
        </button>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>NAMA SISWA</th>
                    <th>EMAIL</th>
                    <th>WHATSAPP</th>
                    <th>JENJANG</th>
                    <th style="width: 100px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($classroom->students as $student)
                <tr>
                    <td style="font-weight: 600;">{{ $student->name }}</td>
                    <td>{{ $student->email }}</td>
                    <td>{{ $student->phone ?? '-' }}</td>
                    <td>{{ $student->jenjang ? strtoupper($student->jenjang) : '-' }}</td>
                    <td style="text-align: center;">
                        <button type="button" class="btn-icon delete" onclick="removeStudent({{ $student->id }})" title="Keluarkan Siswa">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" style="text-align: center; padding: 32px; color: var(--text-secondary);">
                        Belum ada siswa yang terdaftar di classroom ini.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Mentor -->
<div class="modal-overlay" id="addMentorModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 560px;">
        <div class="modal-header">
            <h3>Tambah Mentor (Admin Sesi)</h3>
            <button type="button" class="close-modal" onclick="document.getElementById('addMentorModal').classList.remove('active')">&times;</button>
        </div>
        <form id="addMentorForm">
            @csrf
            <div class="form-group">
                <div style="border: 1px solid var(--glass-border); border-radius: 8px; max-height: 260px; overflow-y: auto; padding: 8px; background: #f8fafc;">
                    @forelse($availableMentors as $mentor)
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 6px;">
                            <label style="display: flex; align-items: center; gap: 10px; margin-bottom: 0; cursor: pointer; flex: 1;">
                                <input type="checkbox" class="add-mentor-cb" value="{{ $mentor->id }}" style="width: 16px; height: 16px;">
                                <div>
                                    <div style="font-weight: 600;">{{ $mentor->name }}</div>
                                    <div style="font-size: 0.78rem; color: var(--text-secondary);">{{ $mentor->email }}</div>
                                </div>
                            </label>
                        </div>
                    @empty
                        <p style="text-align: center; padding: 20px; color: var(--text-secondary);">Semua mentor Admin Sesi sudah terdaftar di kelas ini.</p>
                    @endforelse
                </div>
            </div>
            <div style="display: flex; gap: 12px;">
                <button type="button" class="btn-primary" style="background: transparent; border: 1px solid var(--glass-border); color: var(--text-secondary);" onclick="document.getElementById('addMentorModal').classList.remove('active')">Batal</button>
                <button type="submit" class="btn-primary" style="flex: 1;">Tambahkan Mentor</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tambah Siswa -->
<div class="modal-overlay" id="addStudentModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 560px;">
        <div class="modal-header">
            <h3>Tambah Siswa (Peserta Basic)</h3>
            <button type="button" class="close-modal" onclick="document.getElementById('addStudentModal').classList.remove('active')">&times;</button>
        </div>
        <form id="addStudentForm">
            @csrf
            <div class="form-group">
                <input type="text" id="detailSearchStudent" class="form-input" placeholder="Cari siswa..." style="margin-bottom: 8px;" oninput="filterDetailStudents()">
                <div style="border: 1px solid var(--glass-border); border-radius: 8px; max-height: 260px; overflow-y: auto; padding: 8px; background: #f8fafc;">
                    @forelse($availableStudents as $student)
                        <label class="detail-student-item" data-search="{{ strtolower($student->name . ' ' . $student->email) }}" style="display: flex; align-items: center; gap: 10px; padding: 8px 10px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 6px; cursor: pointer;">
                            <input type="checkbox" class="add-student-cb" value="{{ $student->id }}" style="width: 16px; height: 16px;">
                            <div>
                                <div style="font-weight: 600;">{{ $student->name }}</div>
                                <div style="font-size: 0.78rem; color: var(--text-secondary);">{{ $student->email }}</div>
                            </div>
                        </label>
                    @empty
                        <p style="text-align: center; padding: 20px; color: var(--text-secondary);">Semua peserta Basic sudah terdaftar di kelas ini.</p>
                    @endforelse
                </div>
            </div>
            <div style="display: flex; gap: 12px;">
                <button type="button" class="btn-primary" style="background: transparent; border: 1px solid var(--glass-border); color: var(--text-secondary);" onclick="document.getElementById('addStudentModal').classList.remove('active')">Batal</button>
                <button type="submit" class="btn-primary" style="flex: 1; background: #10b981;">Tambahkan Siswa</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const classroomId = {{ $classroom->id }};

    function filterDetailStudents() {
        const keyword = document.getElementById('detailSearchStudent').value.toLowerCase().trim();
        document.querySelectorAll('.detail-student-item').forEach(el => {
            el.style.display = (el.getAttribute('data-search') || '').includes(keyword) ? 'flex' : 'none';
        });
    }

    function toggleStatus() {
        fetch(`/admin/classrooms/${classroomId}/toggle-status`, {
            method: 'PATCH',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal mengubah status', 'error');
            }
        });
    }

    document.getElementById('addMentorForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const mentorIds = Array.from(document.querySelectorAll('.add-mentor-cb:checked')).map(cb => Number(cb.value));
        if (mentorIds.length === 0) {
            showToast('Pilih minimal 1 mentor.', 'error');
            return;
        }
        fetch(`/admin/classrooms/${classroomId}/mentors`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ mentor_ids: mentorIds })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal menambahkan mentor.', 'error');
            }
        });
    });

    function setPriorityMentor(userId) {
        fetch(`/admin/classrooms/${classroomId}/mentors/${userId}/priority`, {
            method: 'PATCH',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal mengatur mentor utama.', 'error');
            }
        });
    }

    function removeMentor(userId) {
        customConfirm('Hapus mentor ini dari classroom?', function() {
            fetch(`/admin/classrooms/${classroomId}/mentors/${userId}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message);
                    setTimeout(() => location.reload(), 400);
                } else {
                    showToast(data.message || 'Gagal menghapus mentor.', 'error');
                }
            });
        });
    }

    document.getElementById('addStudentForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const studentIds = Array.from(document.querySelectorAll('.add-student-cb:checked')).map(cb => Number(cb.value));
        if (studentIds.length === 0) {
            showToast('Pilih minimal 1 siswa.', 'error');
            return;
        }
        fetch(`/admin/classrooms/${classroomId}/students`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ student_ids: studentIds })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal menambahkan siswa.', 'error');
            }
        });
    });

    function removeStudent(userId) {
        customConfirm('Keluarkan siswa ini dari classroom?', function() {
            fetch(`/admin/classrooms/${classroomId}/students/${userId}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message);
                    setTimeout(() => location.reload(), 400);
                } else {
                    showToast(data.message || 'Gagal mengeluarkan siswa.', 'error');
                }
            });
        });
    }
</script>
@endpush
```

---

### Langkah 8: Buat Automated Feature Test (`tests/Feature/ClassroomModuleTest.php`)

Buat file baru `tests/Feature/ClassroomModuleTest.php` untuk memastikan seluruh fitur, validasi role, `is_active`, `is_priority`, relasi Eloquent, dan cascade delete berjalan tanpa bug:

```php
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomMentor;
use App\Models\ClassroomStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentor1;
    protected User $mentor2;
    protected User $regularAdmin;
    protected User $student1;
    protected User $student2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor1 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Pertama']);
        $this->mentor2 = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Kedua']);
        $this->regularAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Biasa']);
        $this->student1 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
        $this->student2 = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Dua']);
    }

    public function test_only_superadmin_can_access_classroom_module(): void
    {
        $this->get(route('admin.classrooms.index'))->assertRedirect(route('login'));
        $this->actingAs($this->student1)->get(route('admin.classrooms.index'))->assertForbidden();
        $this->actingAs($this->mentor1)->get(route('admin.classrooms.index'))->assertForbidden();
        $this->actingAs($this->regularAdmin)->get(route('admin.classrooms.index'))->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('Daftar Classroom');
    }

    public function test_superadmin_can_create_classroom_with_mentors_priority_and_students(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Intensif UTBK',
                'description' => 'Persiapan intensif tryout IRT',
                'is_active' => true,
                'mentor_ids' => [$this->mentor1->id, $this->mentor2->id],
                'priority_mentor_id' => $this->mentor1->id,
                'student_ids' => [$this->student1->id, $this->student2->id],
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success');

        $classroom = Classroom::first();
        $this->assertNotNull($classroom);
        $this->assertEquals('Kelas Intensif UTBK', $classroom->name);
        $this->assertTrue($classroom->is_active);

        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => true,
        ]);
        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor2->id,
            'is_priority' => false,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student1->id,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student2->id,
        ]);
    }

    public function test_mentor_must_have_admin_sesi_role(): void
    {
        // Tolak user role basic sebagai mentor
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Mentor Basic',
                'mentor_ids' => [$this->student1->id],
            ])
            ->assertStatus(422);

        // Tolak user role superadmin sebagai mentor
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Mentor Superadmin',
                'mentor_ids' => [$this->superAdmin->id],
            ])
            ->assertStatus(422);

        // Tolak user role admin biasa sebagai mentor
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Mentor Admin',
                'mentor_ids' => [$this->regularAdmin->id],
            ])
            ->assertStatus(422);
    }

    public function test_student_must_have_basic_role(): void
    {
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Student',
                'mentor_ids' => [$this->mentor1->id],
                'student_ids' => [$this->mentor2->id],
            ])
            ->assertStatus(422);
    }

    public function test_priority_mentor_must_be_in_selected_mentor_ids(): void
    {
        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.store'), [
                'name' => 'Kelas Invalid Priority',
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor2->id,
            ])
            ->assertStatus(422);
    }

    public function test_superadmin_can_update_classroom_and_toggle_status(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Lama',
            'description' => 'Deskripsi lama',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach($this->mentor1->id, ['is_priority' => true]);
        $classroom->students()->attach($this->student1->id);

        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.classrooms.update', $classroom->id), [
                'name' => 'Kelas Baru',
                'description' => 'Deskripsi baru',
                'is_active' => false,
                'mentor_ids' => [$this->mentor1->id, $this->mentor2->id],
                'priority_mentor_id' => $this->mentor2->id,
                'student_ids' => [$this->student2->id],
            ])
            ->assertOk();

        $classroom->refresh();
        $this->assertEquals('Kelas Baru', $classroom->name);
        $this->assertFalse($classroom->is_active);

        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => false,
        ]);
        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor2->id,
            'is_priority' => true,
        ]);
        $this->assertDatabaseMissing('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student1->id,
        ]);
        $this->assertDatabaseHas('classroom_student', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->student2->id,
        ]);

        // Toggle is_active dari false -> true
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.toggle-status', $classroom->id))
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertTrue($classroom->fresh()->is_active);
    }

    public function test_set_priority_mentor_switches_primary_mentor_atomically(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Priority Switch',
            'is_active' => true,
        ]);
        $classroom->mentors()->attach([
            $this->mentor1->id => ['is_priority' => true],
            $this->mentor2->id => ['is_priority' => false],
        ]);

        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.classrooms.mentors.priority', [$classroom->id, $this->mentor2->id]))
            ->assertOk();

        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => false,
        ]);
        $this->assertDatabaseHas('classroom_mentor', [
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor2->id,
            'is_priority' => true,
        ]);
    }

    public function test_detail_page_add_and_remove_mentors_and_students(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Detail',
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.mentors.store', $classroom->id), [
                'mentor_ids' => [$this->mentor1->id],
                'priority_mentor_id' => $this->mentor1->id,
            ])
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.classrooms.students.store', $classroom->id), [
                'student_ids' => [$this->student1->id],
            ])
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.show', $classroom->id))
            ->assertOk()
            ->assertSee('Kelas Detail')
            ->assertSee('Mentor Pertama')
            ->assertSee('Siswa Satu');

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.mentors.destroy', [$classroom->id, $this->mentor1->id]))
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.students.destroy', [$classroom->id, $this->student1->id]))
            ->assertOk();

        $this->assertDatabaseCount('classroom_mentor', 0);
        $this->assertDatabaseCount('classroom_student', 0);
    }

    public function test_deleting_classroom_cascades_pivot_records_and_eloquent_relations_work(): void
    {
        $classroom = Classroom::create([
            'name' => 'Kelas Cascade',
            'is_active' => true,
        ]);
        ClassroomMentor::create([
            'classroom_id' => $classroom->id,
            'user_id' => $this->mentor1->id,
            'is_priority' => true,
        ]);
        ClassroomStudent::create([
            'classroom_id' => $classroom->id,
            'user_id' => $this->student1->id,
        ]);

        // Verifikasi relasi 2 arah
        $this->assertEquals(1, $classroom->mentors()->count());
        $this->assertEquals(1, $classroom->priorityMentors()->count());
        $this->assertEquals(1, $classroom->students()->count());
        $this->assertEquals(1, $this->mentor1->mentoredClassrooms()->count());
        $this->assertEquals(1, $this->student1->enrolledClassrooms()->count());

        // Hapus classroom
        $this->actingAs($this->superAdmin)
            ->deleteJson(route('admin.classrooms.destroy', $classroom->id))
            ->assertOk();

        $this->assertDatabaseCount('classrooms', 0);
        $this->assertDatabaseCount('classroom_mentor', 0);
        $this->assertDatabaseCount('classroom_student', 0);
    }
}
```

Jalankan pengujian otomatis:
```bash
php artisan test --filter=ClassroomModuleTest
```
Lalu jalankan seluruh test suite untuk memastikan tidak ada regresi pada fitur lain:
```bash
php artisan test
```

---

## 5. Daftar Kesalahan Umum yang Harus Dihindari (Checklist untuk Junior / AI)

1. **Lupa deklarasi `protected $table` di pivot model:**
   - `ClassroomMentor` **wajib** memiliki `protected $table = 'classroom_mentor';`.
   - `ClassroomStudent` **wajib** memiliki `protected $table = 'classroom_student';`.
2. **Menyimpan mentor/siswa dalam kolom JSON di `classrooms`:**
   - **Dilarang.** Semua relasi harus tersimpan sebagai baris terpisah di `classroom_mentor` dan `classroom_student`.
3. **Hanya memfilter role di Frontend tanpa validasi Backend:**
   - Backend **wajib** memvalidasi `Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'admin_sesi'))` untuk mentor dan `role = 'basic'` untuk siswa.
4. **Lupa mereset `is_priority = false` saat mengganti Mentor Utama:**
   - Saat mengganti mentor utama, selalu reset seluruh baris mentor di `classroom_id` tersebut menjadi `false` terlebih dahulu di dalam `DB::transaction()` sebelum men-set mentor target menjadi `true`.
5. **Salah meletakkan route di luar `SuperAdminMiddleware`:**
   - Pastikan seluruh route `/admin/classrooms*` berada di dalam grup `SuperAdminMiddleware`, bukan di grup `AdminMiddleware` saja.

---

## 6. Checklist Verifikasi Manual (QA Acceptance Criteria)

Lakukan pengujian manual setelah seluruh kode selesai diimplementasikan:

1. [ ] **Database & Relasi:**
   - Jalankan `php artisan migrate:status` dan pastikan tabel `classrooms`, `classroom_mentor`, dan `classroom_student` sudah berstatus `Ran`.
   - Pastikan tabel `classrooms` memiliki kolom `name`, `description`, `is_active`.
   - Pastikan tabel `classroom_mentor` memiliki kolom `classroom_id`, `user_id`, `is_priority`.
2. [ ] **Akses & Menu Sidebar:**
   - Login sebagai **Superadmin** $\rightarrow$ pastikan menu **Classroom** muncul di sidebar kiri dan dapat dibuka di `/admin/classrooms`.
   - Login sebagai **Admin Sesi** / **Basic** $\rightarrow$ akses langsung `/admin/classrooms` harus mengembalikan **403 Forbidden**.
3. [ ] **Tambah Classroom:**
   - Klik **Tambah Classroom**.
   - Isi Nama Class, Deskripsi, centang **Status Kelas Aktif**.
   - Pastikan daftar pilihan Mentor **hanya** menampilkan user dengan role `admin_sesi`.
   - Centang 2 mentor dan pilih 1 di antaranya sebagai **Utama** (`is_priority = true`).
   - Pastikan daftar pilihan Siswa **hanya** menampilkan user dengan role `basic`. Centang beberapa siswa lalu klik **Simpan**.
   - Pastikan data tersimpan, badge mentor utama bertanda bintang `★ Utama` muncul paling awal, jumlah siswa sesuai, dan status `Aktif`.
4. [ ] **Edit & Toggle Status Classroom:**
   - Klik tombol badge status `Aktif` $\rightarrow$ status berubah menjadi `Nonaktif` tanpa perlu membuka modal edit.
   - Klik ikon **Edit** $\rightarrow$ pastikan nama, deskripsi, status `is_active`, checklist mentor, radio mentor utama, dan checklist siswa terisi otomatis dengan benar. Ubah data dan simpan.
5. [ ] **Detail Classroom & Pergantian Mentor Utama:**
   - Klik ikon **Detail (mata)** untuk membuka `/admin/classrooms/{id}`.
   - Uji tombol **Jadikan Utama** pada mentor pendamping $\rightarrow$ pastikan mentor baru menjadi `★ Mentor Utama` dan mentor utama lama otomatis berubah menjadi `Mentor Pendamping`.
   - Uji **Tambah Mentor**, **Hapus Mentor**, **Tambah Siswa**, dan **Keluarkan Siswa**.
6. [ ] **Hapus Classroom (Cascade):**
   - Hapus sebuah classroom dari daftar $\rightarrow$ pastikan data classroom terhapus dan tidak ada data yatim (*orphan*) tersisa di `classroom_mentor` maupun `classroom_student`.
7. [ ] **Automated Test:**
   - Jalankan `php artisan test --filter=ClassroomModuleTest` $\rightarrow$ semua test **PASS**.
   - Jalankan `php artisan test` $\rightarrow$ seluruh test suite project tetap **PASS**.
