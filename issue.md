# Rencana Implementasi: Menu Ujian & Classroom pada Dashboard Basic (Peserta) dan Dashboard Admin Sesi

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk meringkas section daftar ujian di dashboard **Basic (Peserta)** dan **Admin Sesi** menjadi **2 menu navigasi utama: Ujian & Classroom**, di mana masing-masing menu akan membuka **halaman baru (new page)**.

> **Catatan Penting:**
> - **Tidak diperlukan migration database baru.** Tabel `classrooms`, `classroom_mentor`, `classroom_student`, serta relasi `User::mentoredClassrooms()` dan `User::enrolledClassrooms()` sudah tersedia di codebase saat ini.
> - **Jangan memindahkan atau menghapus** section **Quiz Hari Ini**, **Leaderboard Mingguan**, dan **Grafik Nilai Sesi Ujian** di `/dashboard` (peserta).
> - **Jangan mengubah behavior redirect** untuk role `superadmin` (tetap ke `admin.dashboard`) dan role `admin` (tetap ke `admin.sessions.index`, agar `AdminRolePermissionTest` tetap hijau).

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Kondisi Saat Ini
1. **Dashboard Peserta (`/dashboard` — `participant.dashboard`):**
   - Menampilkan: Header + Quiz Hari Ini + Leaderboard Mingguan + Grafik Nilai Sesi Ujian + daftar seluruh kartu sesi ujian langsung di halaman yang sama (membuat halaman terlalu panjang).
   - Belum ada menu untuk melihat **Classroom** yang diikuti siswa.
2. **Admin Sesi (`role = 'admin_sesi'`):**
   - Setelah login atau membuka `/` maupun `/admin-sesi`, langsung diarahkan ke `/admin/sessions` (daftar sesi ujian).
   - Belum memiliki halaman dashboard ringkas yang berisi 2 menu (**Ujian** & **Classroom**), dan belum bisa melihat daftar **Classroom** tempat ia ditugaskan sebagai mentor (`classroom_mentor`).

### 1.2. Target Perubahan
1. **Dashboard Basic / Peserta (`/dashboard`):**
   - **TETAP** menampilkan: Header, **Quiz Hari Ini**, **Leaderboard Mingguan**, dan **Grafik Nilai Sesi Ujian** (Chart.js).
   - Section daftar ujian ("Ujian Saya") **DIRINGKAS** menjadi **2 Kartu Menu Utama**:
     - **Menu Ujian** $\rightarrow$ klik membuka halaman baru `GET /dashboard/exams` (`participant.exams.index`) yang menampilkan seluruh daftar ujian peserta + filter status + pencarian.
     - **Menu Classroom** $\rightarrow$ klik membuka halaman baru `GET /dashboard/classrooms` (`participant.classrooms.index`) yang menampilkan seluruh classroom **aktif** (`is_active = true`) tempat siswa terdaftar + klik detail membuka `GET /dashboard/classrooms/{id}` (`participant.classrooms.show`).
2. **Dashboard Admin Sesi (`/admin-sesi`):**
   - Setelah login atau akses `/`, user dengan `role === 'admin_sesi'` diarahkan ke halaman baru `GET /admin-sesi` (`admin-sesi.dashboard`).
   - Halaman ini menampilkan **2 Kartu Menu Utama**:
     - **Menu Ujian** $\rightarrow$ klik membuka halaman baru `GET /admin/sessions` (`admin.sessions.index`, halaman yang sudah ada dengan tambahan tombol **Kembali ke Dashboard** khusus `admin_sesi`).
     - **Menu Classroom** $\rightarrow$ klik membuka halaman baru `GET /admin-sesi/classrooms` (`admin-sesi.classrooms.index`) yang menampilkan daftar classroom di mana ia menjadi mentor (`classroom_mentor`, termasuk badge `★ Mentor Utama` bila `is_priority = true`) + klik detail membuka `GET /admin-sesi/classrooms/{id}` (`admin-sesi.classrooms.show`).

### 1.3. Peta Route & Hak Akses

| Role Diizinkan | HTTP & URL | Route Name | Controller@Method | Halaman |
| :--- | :--- | :--- | :--- | :--- |
| Auth (Peserta) | `GET /dashboard` | `participant.dashboard` | `Participant\DashboardController@index` | Dashboard Peserta (Quiz + Leaderboard + Grafik + 2 Menu Card) |
| Auth (Peserta) | `GET /dashboard/exams` | `participant.exams.index` | `Participant\DashboardController@exams` | Halaman Baru Daftar Ujian Peserta |
| Auth (Peserta) | `GET /dashboard/classrooms` | `participant.classrooms.index` | `Participant\ClassroomController@index` | Halaman Baru Daftar Classroom Siswa |
| Auth (Peserta) | `GET /dashboard/classrooms/{id}` | `participant.classrooms.show` | `Participant\ClassroomController@show` | Halaman Baru Detail Classroom Siswa |
| `admin_sesi` | `GET /admin-sesi` | `admin-sesi.dashboard` | `AdminSesi\DashboardController@index` | Dashboard Admin Sesi (2 Menu Card) |
| `admin_sesi` | `GET /admin-sesi/classrooms` | `admin-sesi.classrooms.index` | `AdminSesi\ClassroomController@index` | Halaman Baru Daftar Classroom Mentor |
| `admin_sesi` | `GET /admin-sesi/classrooms/{id}` | `admin-sesi.classrooms.show` | `AdminSesi\ClassroomController@show` | Halaman Baru Detail Classroom Mentor |
| `admin_sesi`, `admin`, `superadmin` | `GET /admin/sessions` | `admin.sessions.index` | `Admin\ExamSessionController@index` | Halaman Daftar Ujian (sudah ada, ditambah tombol kembali untuk `admin_sesi`) |

### 1.4. Aturan Keamanan (IDOR & Role Protection)
1. **Route `/admin-sesi*`:**
   - Wajib melewati `AdminMiddleware` **dan** pengecekan role `auth()->user()->role === 'admin_sesi'` (jika bukan `admin_sesi`, kembalikan HTTP **403 Forbidden**).
   - Pada `AdminSesi\ClassroomController@show($id)`: wajib cek apakah `auth()->id()` terdaftar di `classroom_mentor` untuk classroom `$id`. Jika tidak, kembalikan **403 Forbidden**.
2. **Route `/dashboard/classrooms/{id}`:**
   - Pada `Participant\ClassroomController@show($id)`: wajib cek apakah `auth()->id()` terdaftar di `classroom_student` untuk classroom `$id` **DAN** `classroom->is_active === true`. Jika tidak, kembalikan **403 Forbidden**.
3. **Skala Data Besar (600+ siswa di production):**
   - Pada halaman daftar classroom (`index`) dan daftar siswa di detail classroom (`show`), **WAJIB** menggunakan `paginate()` (misal 12 kartu/halaman di `index`, 15 siswa/halaman di `show`) dan kolom pencarian agar UI tetap cepat dan rapi.

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `routes/web.php` | Edit | Update redirect `/` untuk `admin_sesi`, tambah route `participant.exams.index`, `participant.classrooms.*`, dan grup `admin-sesi.*` |
| 2 | `app/Http/Controllers/AuthController.php` | Edit | Redirect login `admin_sesi` ke `admin-sesi.dashboard` (sementara `admin` tetap ke `admin.sessions.index`) |
| 3 | `app/Http/Controllers/Participant/DashboardController.php` | Edit | Ringkas `index()` untuk summary counts + tambah method `exams()` |
| 4 | `app/Http/Controllers/Participant/ClassroomController.php` | File Baru | Controller daftar & detail classroom untuk peserta (`basic`) |
| 5 | `app/Http/Controllers/AdminSesi/DashboardController.php` | File Baru | Controller dashboard utama `admin_sesi` (ringkasan jumlah sesi & classroom) |
| 6 | `app/Http/Controllers/AdminSesi/ClassroomController.php` | File Baru | Controller daftar & detail classroom untuk mentor (`admin_sesi`) |
| 7 | `resources/views/participant/dashboard.blade.php` | Edit | Ganti section "Ujian Saya" menjadi 2 Menu Card (**Ujian** & **Classroom**); pertahankan Quiz, Leaderboard, dan Grafik |
| 8 | `resources/views/participant/exams/index.blade.php` | File Baru | Halaman baru daftar ujian peserta (filter status + pencarian + kartu sesi ujian) |
| 9 | `resources/views/participant/session_detail.blade.php` | Edit | Arahkan tombol kembali ke `participant.exams.index` ("Kembali ke Daftar Ujian") |
| 10 | `resources/views/participant/classrooms/index.blade.php` | File Baru | Halaman baru daftar classroom aktif milik peserta |
| 11 | `resources/views/participant/classrooms/show.blade.php` | File Baru | Halaman baru detail classroom peserta (info kelas, mentor, daftar siswa paginated) |
| 12 | `resources/views/admin_sesi/dashboard.blade.php` | File Baru | Halaman dashboard `admin_sesi` berisi 2 Menu Card (**Ujian** & **Classroom**) |
| 13 | `resources/views/admin_sesi/classrooms/index.blade.php` | File Baru | Halaman baru daftar classroom yang diampu `admin_sesi` |
| 14 | `resources/views/admin_sesi/classrooms/show.blade.php` | File Baru | Halaman baru detail classroom `admin_sesi` (mentor + siswa paginated & searchable) |
| 15 | `resources/views/admin/sessions/index.blade.php` | Edit | Tambahkan tombol **← Kembali ke Dashboard** di bagian atas khusus untuk `admin_sesi` |
| 16 | `tests/Feature/DashboardMenuNavigationTest.php` | File Baru | Automated Feature Test untuk seluruh alur Basic & Admin Sesi + proteksi akses |

---

## 3. Rincian Langkah Implementasi (Step-by-Step)

### Langkah 1: Update Redirect & Daftarkan Routes di `routes/web.php`

Buka file `routes/web.php`.

#### 1.1. Perbarui route `/` (baris 5–13)
Ubah:
```php
Route::get('/', function() {
    if (auth()->check()) {
        $role = auth()->user()->role;
        if ($role === 'superadmin') return redirect()->route('admin.dashboard');
        if (in_array($role, ['admin_sesi', 'admin'])) return redirect()->route('admin.sessions.index');
        return redirect()->route('participant.dashboard');
    }
    return view('participant.auth.login');
})->name('login');
```
Menjadi:
```php
Route::get('/', function() {
    if (auth()->check()) {
        $role = auth()->user()->role;
        if ($role === 'superadmin') return redirect()->route('admin.dashboard');
        if ($role === 'admin_sesi') return redirect()->route('admin-sesi.dashboard');
        if ($role === 'admin') return redirect()->route('admin.sessions.index');
        return redirect()->route('participant.dashboard');
    }
    return view('participant.auth.login');
})->name('login');
```

#### 1.2. Tambahkan route halaman baru Peserta di dalam `Route::middleware(['auth'])->group(...)`
Cari baris `Route::get('/dashboard', ...)` (sekitar baris 24) dan tambahkan 3 route berikut tepat di bawah `Route::post('/dashboard', ...)`:
```php
    Route::get('/dashboard/exams', [\App\Http\Controllers\Participant\DashboardController::class, 'exams'])->name('participant.exams.index');
    Route::get('/dashboard/classrooms', [\App\Http\Controllers\Participant\ClassroomController::class, 'index'])->name('participant.classrooms.index');
    Route::get('/dashboard/classrooms/{id}', [\App\Http\Controllers\Participant\ClassroomController::class, 'show'])->name('participant.classrooms.show');
```

#### 1.3. Ganti blok alias `/admin-sesi` (sekitar baris 49–52)
Ubah:
```php
// Alias for admin_sesi dashboard
Route::get('/admin-sesi', function () {
    return redirect()->route('admin.sessions.index');
})->middleware(\App\Http\Middleware\AdminMiddleware::class);
```
Menjadi:
```php
// Dashboard & Modul Classroom khusus Admin Sesi
Route::middleware(\App\Http\Middleware\AdminMiddleware::class)->group(function () {
    Route::get('/admin-sesi', [\App\Http\Controllers\AdminSesi\DashboardController::class, 'index'])->name('admin-sesi.dashboard');
    Route::get('/admin-sesi/classrooms', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'index'])->name('admin-sesi.classrooms.index');
    Route::get('/admin-sesi/classrooms/{id}', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'show'])->name('admin-sesi.classrooms.show');
});
```

---

### Langkah 2: Update Redirect Login di `app/Http/Controllers/AuthController.php`

Buka `app/Http/Controllers/AuthController.php`, cari baris **60–62**:
```php
            if (in_array($user->role, ['admin_sesi', 'admin'])) {
                return redirect()->intended(route('admin.sessions.index'));
            }
```
Ubah menjadi:
```php
            if ($user->role === 'admin_sesi') {
                return redirect()->intended(route('admin-sesi.dashboard'));
            }

            if ($user->role === 'admin') {
                return redirect()->intended(route('admin.sessions.index'));
            }
```

---

### Langkah 3: Update `app/Http/Controllers/Participant/DashboardController.php`

Buka `app/Http/Controllers/Participant/DashboardController.php`.

1. Pada method `index()` (baris 22–82), pertahankan logika `$scoreChartData`, `$quizCard`, dan `$leaderboardData`, lalu tambahkan ringkasan angka untuk 2 menu card (`$totalExamsCount`, `$pendingExamsCount`, `$totalClassroomsCount`):

```php
    public function index()
    {
        $user = auth()->user();

        $registrations = ExamSessionParticipant::where('user_id', $user->id)
            ->with([
                'examSession',
                'result',
            ])
            ->orderBy('created_at', 'asc')
            ->get();

        $groupedRegistrations = $registrations->groupBy('exam_session_id');

        $totalExamsCount = $groupedRegistrations->count();
        $pendingExamsCount = $groupedRegistrations->filter(function ($sessionRegistrations) {
            return ! $sessionRegistrations->contains(fn ($reg) => ! is_null($reg->finished_at));
        })->count();

        $totalClassroomsCount = $user->enrolledClassrooms()
            ->where('classrooms.is_active', true)
            ->count();

        $scoreRows = $registrations
            ->filter(fn ($registration) => $registration->finished_at && $registration->result?->irt_score !== null)
            ->sortBy(fn ($registration) => $registration->finished_at ?? $registration->created_at)
            ->values()
            ->map(function ($registration, $index) {
                $sessionName = $registration->examSession->name ?? 'Sesi Ujian';
                $attemptLabel = $registration->finished_at
                    ? Carbon::parse($registration->finished_at)->format('d M Y')
                    : 'Percobaan '.($index + 1);

                return [
                    'label' => $sessionName.' - '.$attemptLabel,
                    'raw_score' => $registration->examSession->showsRawScoreToParticipant() ? round((float) $registration->result->score, 2) : null,
                    'raw_predicate' => $registration->examSession->showsRawScoreToParticipant() ? $registration->examSession->predicateForRawScore((float) $registration->result->score) : null,
                    'irt_score' => $registration->examSession->showsIrtScoreToParticipant() ? round((float) $registration->result->irt_score, 2) : null,
                    'irt_predicate' => $registration->examSession->showsIrtScoreToParticipant() ? $registration->examSession->predicateForIrtScore((float) $registration->result->irt_score) : null,
                ];
            });

        $scoreChartData = [
            'labels' => $scoreRows->pluck('label')->all(),
            'datasets' => [],
        ];
        if ($scoreRows->contains(fn ($row) => $row['raw_score'] !== null)) {
            $scoreChartData['datasets'][] = [
                'label' => 'Skor Raw',
                'data' => $scoreRows->pluck('raw_score')->all(),
                'predicates' => $scoreRows->pluck('raw_predicate')->all(),
                'borderColor' => '#059669',
            ];
        }
        if ($scoreRows->contains(fn ($row) => $row['irt_score'] !== null)) {
            $scoreChartData['datasets'][] = [
                'label' => 'Skor IRT',
                'data' => $scoreRows->pluck('irt_score')->all(),
                'predicates' => $scoreRows->pluck('irt_predicate')->all(),
                'borderColor' => '#2563eb',
            ];
        }

        $quizService = app(QuizService::class);
        $quizCard = $quizService->todaySummary($user);
        $leaderboardData = $quizService->getWeeklyLeaderboardData($user);

        return view('participant.dashboard', compact(
            'scoreChartData',
            'quizCard',
            'leaderboardData',
            'totalExamsCount',
            'pendingExamsCount',
            'totalClassroomsCount'
        ));
    }
```

2. Tambahkan method baru `exams(Request $request)` tepat di bawah `index()`:

```php
    public function exams(Request $request)
    {
        $user = auth()->user();

        $query = ExamSessionParticipant::where('user_id', $user->id)
            ->with([
                'examSession.sessionCategories.category',
                'examSession.sessionCategories.subCategories.subCategory',
                'result',
            ])
            ->orderBy('created_at', 'asc');

        if ($request->filled('search')) {
            $search = strtolower(trim($request->input('search')));
            $query->whereHas('examSession', function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%'.$search.'%']);
            });
        }

        $registrations = $query->get();
        $groupedRegistrations = $registrations->groupBy('exam_session_id');

        return view('participant.exams.index', compact('groupedRegistrations'));
    }
```

---

### Langkah 4: Buat `app/Http/Controllers/Participant/ClassroomController.php`

Buat file baru `app/Http/Controllers/Participant/ClassroomController.php`:

```php
<?php

namespace App\Http\Controllers\Participant;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use Illuminate\Http\Request;

class ClassroomController extends Controller
{
    /**
     * Menampilkan daftar classroom aktif tempat user (peserta) terdaftar.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        $query = $user->enrolledClassrooms()
            ->where('classrooms.is_active', true)
            ->with(['mentors'])
            ->withCount(['mentors', 'students'])
            ->latest('classrooms.created_at');

        if ($request->filled('search')) {
            $search = strtolower(trim($request->input('search')));
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(classrooms.name) LIKE ?', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(COALESCE(classrooms.description, \'\')) LIKE ?', ['%'.$search.'%']);
            });
        }

        $classrooms = $query->paginate(12)->withQueryString();

        return view('participant.classrooms.index', compact('classrooms'));
    }

    /**
     * Menampilkan detail classroom bagi siswa yang terdaftar pada classroom aktif tersebut.
     */
    public function show(Request $request, int $id)
    {
        $user = auth()->user();

        $classroom = Classroom::where('id', $id)
            ->where('is_active', true)
            ->whereHas('students', fn ($q) => $q->where('users.id', $user->id))
            ->first();

        if (! $classroom) {
            abort(403, 'Anda tidak memiliki akses ke classroom ini atau classroom tidak aktif.');
        }

        $totalMentorsCount = $classroom->mentors()->count();
        $totalStudentsCount = $classroom->students()->count();

        $mentors = $classroom->mentors()
            ->get(['users.id', 'users.name', 'users.email']);

        $studentsQuery = $classroom->students();
        if ($request->filled('student_search')) {
            $search = strtolower(trim($request->input('student_search')));
            $studentsQuery->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(users.name) LIKE ?', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(COALESCE(users.jenjang, \'\')) LIKE ?', ['%'.$search.'%']);
            });
        }

        $students = $studentsQuery
            ->paginate(15, ['users.id', 'users.name', 'users.jenjang'])
            ->withQueryString();

        return view('participant.classrooms.show', compact(
            'classroom',
            'totalMentorsCount',
            'totalStudentsCount',
            'mentors',
            'students'
        ));
    }
}
```

---

### Langkah 5: Buat Controller Khusus Admin Sesi (`app/Http/Controllers/AdminSesi/`)

Buat folder `app/Http/Controllers/AdminSesi/` dan buat 2 controller berikut:

#### 5.1. `app/Http/Controllers/AdminSesi/DashboardController.php`
```php
<?php

namespace App\Http\Controllers\AdminSesi;

use App\Http\Controllers\Controller;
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

        $mentoredClassroomsCount = $user->mentoredClassrooms()->count();
        $activeMentoredClassroomsCount = $user->mentoredClassrooms()
            ->where('classrooms.is_active', true)
            ->count();

        return view('admin_sesi.dashboard', compact(
            'assignedSessionsCount',
            'mentoredClassroomsCount',
            'activeMentoredClassroomsCount'
        ));
    }
}
```

#### 5.2. `app/Http/Controllers/AdminSesi/ClassroomController.php`
```php
<?php

namespace App\Http\Controllers\AdminSesi;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use Illuminate\Http\Request;

class ClassroomController extends Controller
{
    /**
     * Menampilkan daftar classroom di mana Admin Sesi ditugaskan sebagai mentor.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        if ($user->role !== 'admin_sesi') {
            abort(403, 'Akses Ditolak. Halaman ini khusus untuk Admin Sesi.');
        }

        $query = $user->mentoredClassrooms()
            ->with(['mentors'])
            ->withCount(['mentors', 'students'])
            ->orderByPivot('is_priority', 'desc')
            ->latest('classrooms.created_at');

        if ($request->filled('search')) {
            $search = strtolower(trim($request->input('search')));
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(classrooms.name) LIKE ?', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(COALESCE(classrooms.description, \'\')) LIKE ?', ['%'.$search.'%']);
            });
        }

        if ($request->filled('status') && in_array($request->status, ['active', 'inactive'], true)) {
            $query->where('classrooms.is_active', $request->status === 'active');
        }

        $classrooms = $query->paginate(12)->withQueryString();

        return view('admin_sesi.classrooms.index', compact('classrooms'));
    }

    /**
     * Menampilkan detail classroom untuk mentor (Admin Sesi) yang ditugaskan.
     */
    public function show(Request $request, int $id)
    {
        $user = auth()->user();

        if ($user->role !== 'admin_sesi') {
            abort(403, 'Akses Ditolak. Halaman ini khusus untuk Admin Sesi.');
        }

        $classroom = Classroom::where('id', $id)
            ->whereHas('mentors', fn ($q) => $q->where('users.id', $user->id))
            ->first();

        if (! $classroom) {
            abort(403, 'Anda tidak ditugaskan sebagai mentor di classroom ini.');
        }

        $myPivot = $classroom->classroomMentors()
            ->where('user_id', $user->id)
            ->first();
        $isPriorityMentor = (bool) ($myPivot?->is_priority ?? false);

        $totalMentorsCount = $classroom->mentors()->count();
        $totalStudentsCount = $classroom->students()->count();

        $mentors = $classroom->mentors()
            ->paginate(10, ['users.id', 'users.name', 'users.email'], 'mentor_page')
            ->withQueryString();

        $studentsQuery = $classroom->students();
        if ($request->filled('student_search')) {
            $search = strtolower(trim($request->input('student_search')));
            $studentsQuery->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(users.name) LIKE ?', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(users.email) LIKE ?', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(COALESCE(users.phone, \'\')) LIKE ?', ['%'.$search.'%']);
            });
        }

        $students = $studentsQuery
            ->paginate(15, ['users.id', 'users.name', 'users.email', 'users.phone', 'users.jenjang'], 'student_page')
            ->withQueryString();

        return view('admin_sesi.classrooms.show', compact(
            'classroom',
            'isPriorityMentor',
            'totalMentorsCount',
            'totalStudentsCount',
            'mentors',
            'students'
        ));
    }
}
```

---

### Langkah 6: Ringkas Section Ujian di `resources/views/participant/dashboard.blade.php`

Buka `resources/views/participant/dashboard.blade.php`:
- **BIARKAN UTUH** baris **1–228** (Logo Header, Greeting, Quiz Hari Ini, Leaderboard Mingguan, dan Grafik Nilai Sesi Ujian).
- **GANTI** blok `<div class="glass animate-fade-in" style="padding: 32px;"> ... Ujian Saya ... </div>` (baris **230–313**) dengan **Section 2 Menu Utama (Ujian & Classroom)** berikut:

```blade
    <!-- Menu Utama: Ujian & Classroom -->
    <div class="glass animate-fade-in" style="padding: 32px;">
        <div style="margin-bottom: 24px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin: 0 0 6px;">Menu Belajar</h3>
            <p style="color: var(--text-secondary); margin: 0; font-size: 0.92rem;">
                Pilih menu di bawah untuk melihat daftar sesi ujian atau classroom yang kamu ikuti.
            </p>
        </div>

        <div class="responsive-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px;">
            <!-- Menu 1: Ujian -->
            <a href="{{ route('participant.exams.index') }}" class="glass card-hover" style="padding: 28px; border-radius: 18px; text-decoration: none; color: inherit; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #dbeafe; background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%);">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                    <div style="width: 54px; height: 54px; border-radius: 14px; background: rgba(37, 99, 235, 0.12); color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end;">
                        <span class="badge" style="background: #dbeafe; color: #1d4ed8; padding: 5px 12px; border-radius: 99px;">
                            {{ number_format($totalExamsCount ?? 0) }} Sesi
                        </span>
                        @if(($pendingExamsCount ?? 0) > 0)
                            <span class="badge" style="background: #fef3c7; color: #92400e; padding: 5px 12px; border-radius: 99px;">
                                {{ number_format($pendingExamsCount) }} Belum Dikerjakan
                            </span>
                        @endif
                    </div>
                </div>
                <div>
                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.3rem; margin: 0 0 6px; color: #0f172a;">Ujian</h4>
                    <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                        Lihat daftar sesi tryout & ujian yang terdaftar, mulai ujian, atau tinjau hasil pengerjaanmu.
                    </p>
                </div>
                <div style="color: #2563eb; font-weight: 600; font-size: 0.92rem; display: flex; align-items: center; gap: 8px;">
                    <span>Buka Daftar Ujian</span>
                    <i class="fas fa-arrow-right"></i>
                </div>
            </a>

            <!-- Menu 2: Classroom -->
            <a href="{{ route('participant.classrooms.index') }}" class="glass card-hover" style="padding: 28px; border-radius: 18px; text-decoration: none; color: inherit; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #ede9fe; background: linear-gradient(135deg, #ffffff 0%, #f5f3ff 100%);">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                    <div style="width: 54px; height: 54px; border-radius: 14px; background: rgba(124, 58, 237, 0.12); color: #7c3aed; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <span class="badge" style="background: #ede9fe; color: #6d28d9; padding: 5px 12px; border-radius: 99px;">
                        {{ number_format($totalClassroomsCount ?? 0) }} Classroom
                    </span>
                </div>
                <div>
                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.3rem; margin: 0 0 6px; color: #0f172a;">Classroom</h4>
                    <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                        Lihat daftar kelas yang kamu ikuti beserta mentor pembimbing dan teman sekelasmu.
                    </p>
                </div>
                <div style="color: #7c3aed; font-weight: 600; font-size: 0.92rem; display: flex; align-items: center; gap: 8px;">
                    <span>Buka Daftar Classroom</span>
                    <i class="fas fa-arrow-right"></i>
                </div>
            </a>
        </div>
    </div>
```

> **Catatan:** Hapus fungsi JavaScript `filterExam()` dari `dashboard.blade.php` (karena sudah dipindahkan ke halaman `participant/exams/index.blade.php`), tetapi **PERTAHANKAN** skrip `Chart.js` untuk `scoreChart` agar Grafik Nilai Sesi Ujian tetap bekerja 100%.

---

### Langkah 7: Buat Halaman Baru Daftar Ujian Peserta & Update `session_detail.blade.php`

#### 7.1. Buat file `resources/views/participant/exams/index.blade.php`
```blade
@extends('layouts.app')

@section('title', 'Daftar Ujian Saya')

@section('content')
<div class="container" style="padding: 40px 20px; max-width: 1200px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px;">
        <a href="{{ route('participant.dashboard') }}" class="btn-primary" style="background: #ffffff; color: #0f172a; border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        <a href="{{ route('participant.classrooms.index') }}" class="btn-primary" style="background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-chalkboard-teacher"></i> Lihat Classroom
        </a>
    </div>

    <div class="glass animate-fade-in" style="padding: 32px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
            <div>
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0 0 4px;">Ujian Saya</h2>
                <p style="color: var(--text-secondary); margin: 0; font-size: 0.9rem;">Daftar seluruh sesi ujian yang terdaftar pada akunmu.</p>
            </div>

            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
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

                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn-primary" onclick="filterExam('all')" id="btn-filter-all" style="padding: 8px 16px; font-size: 0.85rem; border-radius: 99px;">Semua</button>
                    <button type="button" class="btn-primary" onclick="filterExam('pending')" id="btn-filter-pending" style="background: #f1f5f9; color: #475569; padding: 8px 16px; font-size: 0.85rem; border-radius: 99px; border: 1px solid #cbd5e1;">Belum Dikerjakan</button>
                    <button type="button" class="btn-primary" onclick="filterExam('done')" id="btn-filter-done" style="background: #f1f5f9; color: #475569; padding: 8px 16px; font-size: 0.85rem; border-radius: 99px; border: 1px solid #cbd5e1;">Pernah Dikerjakan</button>
                </div>
            </div>
        </div>

        <div class="responsive-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 24px;">
            @forelse($groupedRegistrations as $sessionId => $sessionRegistrations)
            @php
                $session = $sessionRegistrations->first()->examSession;
                $latestReg = $sessionRegistrations->last();

                $now = now();
                $start = \Carbon\Carbon::parse($session->start_date . ' ' . $session->start_time);
                $end = \Carbon\Carbon::parse($session->end_date . ' ' . $session->end_time);
                $isPastEnd = $now->gt($end);
                $isClosed = ! $session->is_active || $isPastEnd;
                $hasFinishedAny = $sessionRegistrations->contains(fn ($reg) => ! is_null($reg->finished_at));
                $statusPengerjaan = $hasFinishedAny ? 'done' : 'pending';
            @endphp
            <div class="glass card-hover exam-card" data-status="{{ $statusPengerjaan }}" style="padding: 24px; border-radius: 16px; display: flex; flex-direction: column; justify-content: space-between; position: relative;">
                <div style="position: absolute; top: 24px; right: 24px;">
                    @if($latestReg->privilege === 'premium')
                        <span class="badge" style="font-size: 0.7rem; background: #fef9c3; color: #854d0e; border: 1px solid #fde047;">
                            <i class="fas fa-star" style="margin-right: 4px;"></i> Premium
                        </span>
                    @else
                        <span class="badge" style="font-size: 0.7rem; background: #eff6ff; color: var(--text-secondary);">
                            General
                        </span>
                    @endif
                </div>
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; padding-right: 100px;">
                        <span class="badge {{ $session->is_active ? 'active' : '' }}" style="font-size: 0.7rem;">
                            {{ $session->is_active ? 'Sesi Terbuka' : 'Sesi Tertutup' }}
                        </span>
                    </div>
                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.2rem; margin-bottom: 12px; color: #0f172a;">{{ $session->name }}</h4>

                    <div style="background: #f8fafc; border-radius: 12px; padding: 16px; margin-bottom: 20px;">
                        <div style="display: flex; flex-direction: column; gap: 10px; font-size: 0.85rem; color: var(--text-secondary);">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-calendar-check" style="width: 16px; color: #10b981;"></i>
                                <span><strong>Mulai:</strong> {{ $start->translatedFormat('d M Y, H:i') }} WIB</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-calendar-times" style="width: 16px; color: #ef4444;"></i>
                                <span><strong>Berakhir:</strong> {{ $end->translatedFormat('d M Y, H:i') }} WIB</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <a href="{{ route('participant.session.show', $session->id) }}" class="btn-primary" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; width: 100%; height: 44px; display: flex; align-items: center; justify-content: center; text-decoration: none; font-size: 0.9rem;">
                        <i class="fas fa-circle-info" style="margin-right: 8px;"></i> Detail Sesi
                    </a>

                    @if($isClosed && $session->discussion_pdf && $latestReg->privilege === 'premium')
                        <a href="{{ asset('storage/' . $session->discussion_pdf) }}" target="_blank" class="btn-primary" style="background: #dcfce7; color: #166534; border: 1px solid #86efac; width: 100%; height: 44px; display: flex; align-items: center; justify-content: center; text-decoration: none;">
                            <i class="fas fa-file-pdf" style="margin-right: 8px;"></i> Download PDF Pembahasan
                        </a>
                    @endif
                </div>
            </div>
            @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px; color: var(--text-secondary);">
                <i class="fas fa-book-open" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                <p>{{ request('search') ? 'Tidak ada sesi ujian yang cocok dengan pencarian.' : 'Anda belum terdaftar di sesi ujian manapun.' }}</p>
            </div>
            @endforelse
        </div>
    </div>
</div>

<script>
function filterExam(status) {
    document.querySelectorAll('.exam-card').forEach(card => {
        card.style.display = (status === 'all' || card.dataset.status === status) ? 'flex' : 'none';
    });

    ['all', 'pending', 'done'].forEach(btn => {
        const el = document.getElementById('btn-filter-' + btn);
        if (!el) return;
        if (btn === status) {
            el.style.background = '#2563eb';
            el.style.color = '#fff';
            el.style.border = 'none';
        } else {
            el.style.background = '#f1f5f9';
            el.style.color = '#475569';
            el.style.border = '1px solid #cbd5e1';
        }
    });
}
</script>
@endsection
```

#### 7.2. Update link kembali di `resources/views/participant/session_detail.blade.php` (baris 7–11)
Ubah link `Kembali ke Dashboard` menjadi:
```blade
    <div style="margin-bottom: 24px; display: flex; gap: 16px; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('participant.exams.index') }}" style="color: #475569; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; font-size: 0.95rem;">
            <i class="fas fa-arrow-left"></i> Kembali ke Daftar Ujian
        </a>
    </div>
```

---

### Langkah 8: Buat Halaman Baru Classroom Peserta (`resources/views/participant/classrooms/`)

#### 8.1. Buat file `resources/views/participant/classrooms/index.blade.php`
```blade
@extends('layouts.app')

@section('title', 'Classroom Saya')

@section('content')
<div class="container" style="padding: 40px 20px; max-width: 1200px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px;">
        <a href="{{ route('participant.dashboard') }}" class="btn-primary" style="background: #ffffff; color: #0f172a; border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        <a href="{{ route('participant.exams.index') }}" class="btn-primary" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-file-alt"></i> Lihat Daftar Ujian
        </a>
    </div>

    <div class="glass animate-fade-in" style="padding: 32px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
            <div>
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0 0 4px;">Classroom Saya</h2>
                <p style="color: var(--text-secondary); margin: 0; font-size: 0.9rem;">Daftar kelas aktif yang kamu ikuti.</p>
            </div>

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
        </div>

        <div class="responsive-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
            @forelse($classrooms as $classroom)
            @php
                $visibleMentors = $classroom->mentors->take(3);
                $extraMentors = max(0, $classroom->mentors_count - $visibleMentors->count());
            @endphp
            <div class="glass card-hover" style="padding: 24px; border-radius: 16px; display: flex; flex-direction: column; justify-content: space-between; gap: 16px;">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <span class="badge active" style="font-size: 0.72rem;">Aktif</span>
                        <span class="badge" style="background: #eff6ff; color: #1d4ed8; font-size: 0.75rem;">
                            <i class="fas fa-users" style="margin-right: 4px;"></i>{{ number_format($classroom->students_count) }} Siswa
                        </span>
                    </div>

                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.2rem; margin: 0 0 8px; color: #0f172a;">{{ $classroom->name }}</h4>
                    <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0 0 16px; line-height: 1.5;">
                        {{ \Illuminate\Support\Str::limit($classroom->description ?: 'Tidak ada deskripsi kelas.', 100) }}
                    </p>

                    <div style="background: #f8fafc; border-radius: 12px; padding: 12px;">
                        <div style="font-size: 0.76rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 8px; text-transform: uppercase;">Mentor Pembimbing</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                            @forelse($visibleMentors as $mentor)
                                @if($mentor->pivot->is_priority)
                                    <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.75rem;">
                                        <i class="fas fa-star" style="margin-right: 3px;"></i>{{ $mentor->name }} (Utama)
                                    </span>
                                @else
                                    <span class="badge" style="background: #f3e8ff; color: #6d28d9; font-size: 0.75rem;">
                                        {{ $mentor->name }}
                                    </span>
                                @endif
                            @empty
                                <span style="font-size: 0.82rem; color: var(--text-secondary);">Belum ada mentor</span>
                            @endforelse
                            @if($extraMentors > 0)
                                <span class="badge" style="background: #e2e8f0; color: #475569; font-size: 0.72rem;">+{{ $extraMentors }} lainnya</span>
                            @endif
                        </div>
                    </div>
                </div>

                <a href="{{ route('participant.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe; width: 100%; height: 42px; text-decoration: none; font-size: 0.9rem;">
                    Detail Classroom <i class="fas fa-arrow-right"></i>
                </a>
            </div>
            @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px; color: var(--text-secondary);">
                <i class="fas fa-chalkboard-teacher" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                <p>{{ request('search') ? 'Tidak ada classroom yang cocok dengan pencarian.' : 'Kamu belum terdaftar di classroom aktif manapun.' }}</p>
            </div>
            @endforelse
        </div>

        @if($classrooms->hasPages())
            <div style="margin-top: 24px; display: flex; justify-content: center;">
                {{ $classrooms->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
```

#### 8.2. Buat file `resources/views/participant/classrooms/show.blade.php`
```blade
@extends('layouts.app')

@section('title', 'Detail Classroom - ' . $classroom->name)

@section('content')
<div class="container" style="padding: 40px 20px; max-width: 1200px; margin: 0 auto;">
    <div style="margin-bottom: 24px;">
        <a href="{{ route('participant.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: #0f172a; border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
        </a>
    </div>

    <!-- Info Classroom -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 8px;">
            <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $classroom->name }}</h2>
            <span class="badge active">Aktif</span>
        </div>
        <p style="color: var(--text-secondary); margin: 0 0 16px; line-height: 1.6;">
            {{ $classroom->description ?: 'Tidak ada deskripsi kelas.' }}
        </p>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <span class="badge" style="background: #f3e8ff; color: #6d28d9; padding: 6px 12px;">
                <i class="fas fa-chalkboard-teacher" style="margin-right: 5px;"></i>{{ number_format($totalMentorsCount) }} Mentor
            </span>
            <span class="badge" style="background: #dbeafe; color: #1d4ed8; padding: 6px 12px;">
                <i class="fas fa-user-graduate" style="margin-right: 5px;"></i>{{ number_format($totalStudentsCount) }} Siswa
            </span>
        </div>
    </div>

    <!-- Daftar Mentor -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin: 0 0 16px;">Mentor Pembimbing ({{ number_format($totalMentorsCount) }})</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px;">
            @forelse($mentors as $mentor)
                <div style="padding: 16px; border-radius: 14px; background: #f8fafc; border: 1px solid {{ $mentor->pivot->is_priority ? '#fde68a' : '#e2e8f0' }};">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px;">
                        <strong style="color: #0f172a;">{{ $mentor->name }}</strong>
                        @if($mentor->pivot->is_priority)
                            <span class="badge" style="background: #fef3c7; color: #92400e; font-size: 0.72rem;">
                                <i class="fas fa-star"></i> Utama
                            </span>
                        @endif
                    </div>
                    <div style="font-size: 0.84rem; color: var(--text-secondary);">{{ $mentor->email }}</div>
                </div>
            @empty
                <p style="color: var(--text-secondary); margin: 0;">Belum ada mentor di classroom ini.</p>
            @endforelse
        </div>
    </div>

    <!-- Daftar Teman Sekelas (Paginated 15/halaman + Search) -->
    <div class="glass animate-fade-in" style="padding: 28px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Daftar Siswa ({{ number_format($totalStudentsCount) }})</h3>
            <form method="GET" action="{{ route('participant.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; margin: 0;">
                <input type="text" name="student_search" class="form-input" placeholder="Cari nama siswa..." value="{{ request('student_search') }}" style="padding: 8px 14px; width: 220px; margin-bottom: 0; font-size: 0.88rem;">
                @if(request('student_search'))
                    <a href="{{ route('participant.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 8px 14px; font-size: 0.85rem; text-decoration: none;">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">NO</th>
                        <th>NAMA SISWA</th>
                        <th>JENJANG</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($students as $student)
                    <tr>
                        <td style="color: var(--text-secondary);">{{ $students->firstItem() + $loop->index }}</td>
                        <td style="font-weight: 600;">
                            {{ $student->name }}
                            @if($student->id === auth()->id())
                                <span class="badge" style="margin-left: 6px; font-size: 0.7rem;">Kamu</span>
                            @endif
                        </td>
                        <td>{{ $student->jenjang ? strtoupper($student->jenjang) : '-' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 28px; color: var(--text-secondary);">Tidak ada siswa yang cocok.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($students->total() > 0)
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 16px;">
                <span style="font-size: 0.84rem; color: var(--text-secondary);">
                    Menampilkan {{ $students->firstItem() }}–{{ $students->lastItem() }} dari {{ number_format($students->total()) }} siswa
                </span>
                <div>{{ $students->links() }}</div>
            </div>
        @endif
    </div>
</div>
@endsection
```

---

### Langkah 9: Buat Dashboard & Halaman Classroom untuk Admin Sesi (`resources/views/admin_sesi/`)

Semua view di `resources/views/admin_sesi/` menggunakan `@extends('layouts.admin')` (sidebar superadmin otomatis disembunyikan oleh `layouts/admin.blade.php` untuk role `admin_sesi`).

#### 9.1. Buat file `resources/views/admin_sesi/dashboard.blade.php`
```blade
@extends('layouts.admin')

@section('title', 'Dashboard Admin Sesi')
@section('header_title', 'Dashboard Admin Sesi')

@section('content')
<div class="glass animate-fade-in" style="padding: 32px; max-width: 1100px; margin: 0 auto;">
    <div style="margin-bottom: 28px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 6px;">Menu Utama Admin Sesi</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Pilih menu di bawah untuk mengelola sesi ujian yang ditugaskan atau melihat classroom yang Anda ampu sebagai mentor.
        </p>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 24px;">
        <!-- Menu 1: Ujian -->
        <a href="{{ route('admin.sessions.index') }}" class="glass card-hover" style="padding: 28px; border-radius: 18px; text-decoration: none; color: inherit; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #dbeafe; background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(37, 99, 235, 0.12); color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <span class="badge" style="background: #dbeafe; color: #1d4ed8; padding: 6px 12px; border-radius: 99px; font-weight: 600;">
                    {{ number_format($assignedSessionsCount) }} Sesi Ujian
                </span>
            </div>
            <div>
                <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.35rem; margin: 0 0 6px; color: #0f172a;">Ujian</h4>
                <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                    Kelola sesi ujian yang ditugaskan kepada Anda, pantau peserta, dan lihat hasil ujian.
                </p>
            </div>
            <div style="color: #2563eb; font-weight: 600; font-size: 0.92rem; display: flex; align-items: center; gap: 8px;">
                <span>Buka Daftar Ujian</span>
                <i class="fas fa-arrow-right"></i>
            </div>
        </a>

        <!-- Menu 2: Classroom -->
        <a href="{{ route('admin-sesi.classrooms.index') }}" class="glass card-hover" style="padding: 28px; border-radius: 18px; text-decoration: none; color: inherit; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #ede9fe; background: linear-gradient(135deg, #ffffff 0%, #f5f3ff 100%);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(124, 58, 237, 0.12); color: #7c3aed; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div style="display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end;">
                    <span class="badge" style="background: #ede9fe; color: #6d28d9; padding: 6px 12px; border-radius: 99px; font-weight: 600;">
                        {{ number_format($mentoredClassroomsCount) }} Classroom
                    </span>
                    <span class="badge" style="background: #dcfce7; color: #166534; padding: 6px 12px; border-radius: 99px; font-weight: 600;">
                        {{ number_format($activeMentoredClassroomsCount) }} Aktif
                    </span>
                </div>
            </div>
            <div>
                <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.35rem; margin: 0 0 6px; color: #0f172a;">Classroom</h4>
                <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                    Lihat seluruh kelas yang Anda ampu sebagai mentor beserta daftar mentor dan peserta siswa di dalamnya.
                </p>
            </div>
            <div style="color: #7c3aed; font-weight: 600; font-size: 0.92rem; display: flex; align-items: center; gap: 8px;">
                <span>Buka Daftar Classroom</span>
                <i class="fas fa-arrow-right"></i>
            </div>
        </a>
    </div>
</div>
@endsection
```

#### 9.2. Buat file `resources/views/admin_sesi/classrooms/index.blade.php`
```blade
@extends('layouts.admin')

@section('title', 'Classroom Saya - Admin Sesi')
@section('header_title', 'Daftar Classroom')

@section('content')
<div style="max-width: 1200px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <a href="{{ route('admin-sesi.dashboard') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        <a href="{{ route('admin.sessions.index') }}" class="btn-primary" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-calendar-alt"></i> Lihat Daftar Ujian
        </a>
    </div>

    <div class="glass animate-fade-in" style="padding: 32px;">
        <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 28px; gap: 16px; flex-wrap: wrap;">
            <div>
                <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Classroom yang Anda Ampu</h3>
                <p style="color: var(--text-secondary); font-size: 0.9rem;">Daftar kelas di mana Anda ditugaskan sebagai Mentor.</p>
            </div>

            <form method="GET" action="{{ route('admin-sesi.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 220px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari classroom..." value="{{ request('search') }}" style="padding-left: 36px; margin-bottom: 0;">
                </div>
                <select name="status" class="form-input" style="width: 140px; margin-bottom: 0;" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
                @if(request('search') || request('status'))
                    <a href="{{ route('admin-sesi.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">Reset</a>
                @endif
            </form>
        </div>

        <div class="responsive-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
            @forelse($classrooms as $classroom)
            <div class="glass card-hover" style="padding: 24px; border-radius: 16px; display: flex; flex-direction: column; justify-content: space-between; gap: 16px;">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 12px; flex-wrap: wrap;">
                        <span class="badge" style="padding: 4px 10px; font-weight: 600; {{ $classroom->is_active ? 'background: rgba(16, 185, 129, 0.12); color: #059669;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                            {{ $classroom->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                        @if($classroom->pivot->is_priority)
                            <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); font-size: 0.75rem;">
                                <i class="fas fa-star"></i> Mentor Utama
                            </span>
                        @else
                            <span class="badge" style="background: rgba(100, 116, 139, 0.12); color: #475569; font-size: 0.75rem;">
                                Mentor Pendamping
                            </span>
                        @endif
                    </div>

                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.2rem; margin: 0 0 8px; color: #0f172a;">{{ $classroom->name }}</h4>
                    <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0 0 16px; line-height: 1.5;">
                        {{ \Illuminate\Support\Str::limit($classroom->description ?: 'Tidak ada deskripsi.', 100) }}
                    </p>

                    <div style="display: flex; gap: 12px; font-size: 0.84rem; color: var(--text-secondary);">
                        <span><i class="fas fa-chalkboard-teacher" style="color: #7c3aed; margin-right: 4px;"></i>{{ number_format($classroom->mentors_count) }} Mentor</span>
                        <span><i class="fas fa-user-graduate" style="color: #2563eb; margin-right: 4px;"></i>{{ number_format($classroom->students_count) }} Siswa</span>
                    </div>
                </div>

                <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="width: 100%; height: 42px; text-decoration: none;">
                    Lihat Detail Classroom <i class="fas fa-arrow-right"></i>
                </a>
            </div>
            @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px; color: var(--text-secondary);">
                <i class="fas fa-chalkboard-teacher" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                <p>{{ request('search') || request('status') ? 'Tidak ada classroom yang cocok dengan filter.' : 'Anda belum ditugaskan sebagai mentor di classroom manapun.' }}</p>
            </div>
            @endforelse
        </div>

        @if($classrooms->hasPages())
            <div style="margin-top: 24px; display: flex; justify-content: center;">
                {{ $classrooms->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
```

#### 9.3. Buat file `resources/views/admin_sesi/classrooms/show.blade.php`
```blade
@extends('layouts.admin')

@section('title', 'Detail Classroom - ' . $classroom->name)
@section('header_title', 'Detail Classroom')

@section('content')
<div style="max-width: 1200px; margin: 0 auto;">
    <div style="margin-bottom: 20px;">
        <a href="{{ route('admin-sesi.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
        </a>
    </div>

    <!-- Ringkasan Classroom -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px;">
            <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $classroom->name }}</h2>
            <span class="badge" style="padding: 5px 12px; font-weight: 600; {{ $classroom->is_active ? 'background: rgba(16, 185, 129, 0.12); color: #059669;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                {{ $classroom->is_active ? 'Aktif' : 'Nonaktif' }}
            </span>
            @if($isPriorityMentor)
                <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); padding: 5px 12px; font-weight: 600;">
                    <i class="fas fa-star"></i> Anda adalah Mentor Utama
                </span>
            @endif
        </div>
        <p style="color: var(--text-secondary); font-size: 0.92rem; margin: 0 0 14px;">
            {{ $classroom->description ?: 'Tidak ada deskripsi.' }}
        </p>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <span class="badge" style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; padding: 5px 12px; font-weight: 600;">
                {{ number_format($totalMentorsCount) }} Mentor
            </span>
            <span class="badge" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; padding: 5px 12px; font-weight: 600;">
                {{ number_format($totalStudentsCount) }} Siswa
            </span>
        </div>
    </div>

    <!-- Daftar Mentor -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 16px;">Daftar Mentor ({{ number_format($totalMentorsCount) }})</h3>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>NAMA MENTOR</th>
                        <th>EMAIL</th>
                        <th>STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($mentors as $mentor)
                    <tr>
                        <td style="font-weight: 600;">
                            {{ $mentor->name }}
                            @if($mentor->id === auth()->id())
                                <span class="badge" style="margin-left: 6px; font-size: 0.72rem;">Anda</span>
                            @endif
                        </td>
                        <td>{{ $mentor->email }}</td>
                        <td>
                            @if($mentor->pivot->is_priority)
                                <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; font-weight: 600;">
                                    <i class="fas fa-star"></i> Mentor Utama
                                </span>
                            @else
                                <span class="badge" style="background: rgba(100, 116, 139, 0.12); color: #475569;">Mentor Pendamping</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 28px; color: var(--text-secondary);">Belum ada mentor.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($mentors->hasPages())
            <div style="margin-top: 16px; display: flex; justify-content: center;">{{ $mentors->links() }}</div>
        @endif
    </div>

    <!-- Daftar Siswa (Paginated 15/halaman + Debounced Search) -->
    <div class="glass animate-fade-in" style="padding: 28px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Daftar Siswa ({{ number_format($totalStudentsCount) }})</h3>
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
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">NO</th>
                        <th>NAMA SISWA</th>
                        <th>EMAIL</th>
                        <th>WHATSAPP</th>
                        <th>JENJANG</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($students as $student)
                    <tr>
                        <td style="color: var(--text-secondary);">{{ $students->firstItem() + $loop->index }}</td>
                        <td style="font-weight: 600;">{{ $student->name }}</td>
                        <td>{{ $student->email }}</td>
                        <td>{{ $student->phone ?? '-' }}</td>
                        <td>{{ $student->jenjang ? strtoupper($student->jenjang) : '-' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 32px; color: var(--text-secondary);">
                            {{ request('student_search') ? 'Tidak ada siswa yang cocok dengan pencarian.' : 'Belum ada siswa di classroom ini.' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($students->total() > 0)
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 16px;">
                <span style="font-size: 0.84rem; color: var(--text-secondary);">
                    Menampilkan {{ $students->firstItem() }}–{{ $students->lastItem() }} dari {{ number_format($students->total()) }} siswa
                </span>
                <div>{{ $students->links() }}</div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function() {
        let timer = null;
        const input = document.getElementById('mentorStudentSearchInput');
        if (!input) return;
        input.addEventListener('input', function() {
            clearTimeout(timer);
            timer = setTimeout(() => {
                document.getElementById('mentorStudentSearchForm').submit();
            }, 400);
        });
    })();
</script>
@endpush
```

#### 9.4. Tambahkan Tombol Kembali ke Dashboard di `resources/views/admin/sessions/index.blade.php`
Buka `resources/views/admin/sessions/index.blade.php`. Tepat di atas `<div class="glass animate-fade-in" style="padding: 32px; margin-bottom: 24px;">` (sekitar baris **88**), tambahkan blok khusus `admin_sesi`:

```blade
@if(auth()->user() && auth()->user()->role === 'admin_sesi')
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin-sesi.dashboard') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
    </a>
    <a href="{{ route('admin-sesi.classrooms.index') }}" class="btn-primary" style="background: rgba(124, 58, 237, 0.1); color: #7c3aed; text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-chalkboard-teacher"></i> Lihat Daftar Classroom
    </a>
</div>
@endif
```

---

### Langkah 10: Buat Automated Feature Test (`tests/Feature/DashboardMenuNavigationTest.php`)

Buat file baru `tests/Feature/DashboardMenuNavigationTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Classroom;
use App\Models\ExamSession;
use App\Models\ExamSessionCategory;
use App\Models\ExamSessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardMenuNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected User $basicUser;
    protected User $otherBasicUser;
    protected User $adminSesiUser;
    protected User $otherAdminSesiUser;
    protected User $regularAdminUser;
    protected ExamSession $session;
    protected Classroom $activeClassroom;
    protected Classroom $inactiveClassroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Basic']);
        $this->otherBasicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Lain']);
        $this->adminSesiUser = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Utama']);
        $this->otherAdminSesiUser = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Lain']);
        $this->regularAdminUser = User::factory()->create(['role' => 'admin', 'name' => 'Admin Biasa']);

        $category = Category::create(['name' => 'Matematika', 'slug' => 'matematika']);
        $this->session = ExamSession::create([
            'name' => 'Tryout UTBK Batch 1',
            'code' => 'UTBK001',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '23:59',
            'is_active' => true,
        ]);
        ExamSessionCategory::create([
            'exam_session_id' => $this->session->id,
            'category_id' => $category->id,
            'duration' => 60,
        ]);

        ExamSessionParticipant::create([
            'exam_session_id' => $this->session->id,
            'user_id' => $this->basicUser->id,
            'name' => $this->basicUser->name,
            'whatsapp' => '08123456789',
            'access_code' => 'BASIC01',
        ]);
        ExamSessionParticipant::create([
            'exam_session_id' => $this->session->id,
            'user_id' => $this->adminSesiUser->id,
            'name' => $this->adminSesiUser->name,
            'whatsapp' => '08123456780',
            'access_code' => 'SESI01',
        ]);

        $this->activeClassroom = Classroom::create([
            'name' => 'Kelas Intensif IPA',
            'description' => 'Kelas persiapan UTBK IPA',
            'is_active' => true,
        ]);
        $this->activeClassroom->mentors()->attach($this->adminSesiUser->id, ['is_priority' => true]);
        $this->activeClassroom->students()->attach($this->basicUser->id);

        $this->inactiveClassroom = Classroom::create([
            'name' => 'Kelas Arsip Nonaktif',
            'description' => 'Sudah ditutup',
            'is_active' => false,
        ]);
        $this->inactiveClassroom->mentors()->attach($this->adminSesiUser->id, ['is_priority' => false]);
        $this->inactiveClassroom->students()->attach($this->basicUser->id);
    }

    public function test_basic_dashboard_keeps_chart_and_shows_two_menu_links(): void
    {
        $response = $this->actingAs($this->basicUser)->get(route('participant.dashboard'));

        $response->assertOk()
            ->assertSee('Grafik Nilai Sesi Ujian')
            ->assertSee('Buka Daftar Ujian')
            ->assertSee('Buka Daftar Classroom')
            ->assertSee(route('participant.exams.index'), false)
            ->assertSee(route('participant.classrooms.index'), false)
            ->assertDontSee('Detail Sesi'); // Daftar kartu ujian tidak lagi langsung di dashboard
    }

    public function test_basic_user_can_open_exams_and_classrooms_new_pages(): void
    {
        // Halaman baru Daftar Ujian
        $this->actingAs($this->basicUser)
            ->get(route('participant.exams.index'))
            ->assertOk()
            ->assertSee('Tryout UTBK Batch 1')
            ->assertSee('Detail Sesi');

        // Halaman baru Daftar Classroom (hanya menampilkan classroom aktif)
        $this->actingAs($this->basicUser)
            ->get(route('participant.classrooms.index'))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertDontSee('Kelas Arsip Nonaktif');

        // Halaman baru Detail Classroom aktif
        $this->actingAs($this->basicUser)
            ->get(route('participant.classrooms.show', $this->activeClassroom->id))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertSee('Mentor Utama');

        // Ditolak akses ke classroom nonaktif atau classroom yang bukan miliknya
        $this->actingAs($this->basicUser)
            ->get(route('participant.classrooms.show', $this->inactiveClassroom->id))
            ->assertForbidden();

        $this->actingAs($this->otherBasicUser)
            ->get(route('participant.classrooms.show', $this->activeClassroom->id))
            ->assertForbidden();
    }

    public function test_admin_sesi_redirects_to_dashboard_and_sees_two_menus(): void
    {
        // Redirect root '/' untuk admin_sesi ke admin-sesi.dashboard
        $this->actingAs($this->adminSesiUser)
            ->get('/')
            ->assertRedirect(route('admin-sesi.dashboard'));

        // Role admin biasa TETAP redirect ke admin.sessions.index
        $this->actingAs($this->regularAdminUser)
            ->get('/')
            ->assertRedirect(route('admin.sessions.index'));

        // Dashboard admin_sesi menampilkan 2 menu: Ujian & Classroom
        $this->actingAs($this->adminSesiUser)
            ->get(route('admin-sesi.dashboard'))
            ->assertOk()
            ->assertSee('Buka Daftar Ujian')
            ->assertSee('Buka Daftar Classroom')
            ->assertSee(route('admin.sessions.index'), false)
            ->assertSee(route('admin-sesi.classrooms.index'), false);
    }

    public function test_admin_sesi_can_open_assigned_classrooms_and_blocks_unauthorized_access(): void
    {
        // Daftar classroom milik admin_sesi
        $this->actingAs($this->adminSesiUser)
            ->get(route('admin-sesi.classrooms.index'))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertSee('Kelas Arsip Nonaktif')
            ->assertSee('Mentor Utama');

        // Detail classroom yang diampu
        $this->actingAs($this->adminSesiUser)
            ->get(route('admin-sesi.classrooms.show', $this->activeClassroom->id))
            ->assertOk()
            ->assertSee('Kelas Intensif IPA')
            ->assertSee('Siswa Basic');

        // Admin sesi lain yang tidak ditugaskan -> 403
        $this->actingAs($this->otherAdminSesiUser)
            ->get(route('admin-sesi.classrooms.show', $this->activeClassroom->id))
            ->assertForbidden();

        // Role basic dan admin biasa ditolak masuk /admin-sesi
        $this->actingAs($this->basicUser)->get(route('admin-sesi.dashboard'))->assertForbidden();
        $this->actingAs($this->regularAdminUser)->get(route('admin-sesi.dashboard'))->assertForbidden();
    }
}
```

Jalankan pengujian:
```bash
php artisan test --filter=DashboardMenuNavigationTest
php artisan test
```

---

## 4. Kesalahan Umum yang Harus Dihindari

1. **Memindahkan Quiz / Leaderboard / Grafik dari `/dashboard`:**
   - **Dilarang.** Pastikan ketiganya tetap berada di `resources/views/participant/dashboard.blade.php` karena dibutuhkan user dan diuji oleh `DailyQuizTest`, `WeeklyLeaderboardTest`, dan `ParticipantScoreVisibilityTest`.
2. **Mengubah redirect role `admin` menjadi ke `admin-sesi.dashboard`:**
   - Hanya `role === 'admin_sesi'` yang diarahkan ke `admin-sesi.dashboard`. Role `admin` tetap diarahkan ke `admin.sessions.index`.
3. **Lupa validasi keanggotaan pada halaman Detail Classroom (`show`):**
   - Siswa (`basic`) hanya boleh melihat classroom **aktif** tempat ia terdaftar di `classroom_student`.
   - Mentor (`admin_sesi`) hanya boleh melihat classroom tempat ia terdaftar di `classroom_mentor`.
4. **Menampilkan seluruh siswa tanpa pagination di Detail Classroom:**
   - Di production sudah ada **600+ siswa**. Selalu gunakan `paginate(15)` dan fitur pencarian di halaman detail classroom.

---

## 5. Checklist Verifikasi Manual (QA Acceptance Criteria)

1. [ ] **Peserta (Basic) — Dashboard (`/dashboard`):**
   - Quiz Hari Ini, Leaderboard Mingguan, dan Grafik Nilai Sesi Ujian tetap tampil normal.
   - Section daftar ujian telah diringkas menjadi 2 kartu menu: **Ujian** dan **Classroom**.
2. [ ] **Peserta (Basic) — Halaman Baru Ujian (`/dashboard/exams`):**
   - Klik menu **Ujian** membuka halaman baru berisi seluruh daftar ujian, filter status (`Semua`, `Belum Dikerjakan`, `Pernah Dikerjakan`), pencarian, dan tombol **Kembali ke Dashboard**.
   - Klik **Detail Sesi** lalu klik **Kembali** mengarah kembali ke `/dashboard/exams`.
3. [ ] **Peserta (Basic) — Halaman Baru Classroom (`/dashboard/classrooms` & `/dashboard/classrooms/{id}`):**
   - Klik menu **Classroom** membuka halaman baru berisi classroom **aktif** yang diikuti siswa.
   - Klik **Detail Classroom** menampilkan mentor (beserta badge `★ Utama`) dan daftar siswa dengan pagination & pencarian.
4. [ ] **Admin Sesi — Dashboard (`/admin-sesi`):**
   - Login sebagai `admin_sesi` langsung masuk ke `/admin-sesi` dan melihat 2 kartu menu: **Ujian** dan **Classroom**.
5. [ ] **Admin Sesi — Halaman Baru Ujian (`/admin/sessions`) & Classroom (`/admin-sesi/classrooms`):**
   - Klik **Ujian** membuka daftar sesi ujian yang ditugaskan beserta tombol **Kembali ke Dashboard**.
   - Klik **Classroom** membuka daftar classroom yang diampu (beserta tanda `★ Mentor Utama`), dan klik detail menampilkan daftar mentor & siswa dengan pagination dan pencarian.
6. [ ] **Automated Test:**
   - `php artisan test --filter=DashboardMenuNavigationTest` $\rightarrow$ semua **PASS**.
   - `php artisan test` $\rightarrow$ seluruh test suite project tetap **PASS** tanpa regresi.
