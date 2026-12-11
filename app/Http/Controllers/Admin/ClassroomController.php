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

        if ($request->ajax() || $request->wantsJson()) {
            return $this->successResponse($classrooms->items(), 'Classrooms retrieved successfully');
        }

        return view('admin.classrooms.index', compact('classrooms'));
    }

    /**
     * Halaman form tambah classroom baru (dedicated page).
     */
    public function create()
    {
        $perPage = 25;

        $initialMentors = User::where('role', 'admin_sesi')
            ->orderBy('name')
            ->limit($perPage)
            ->get(['id', 'name', 'email']);

        $initialStudents = User::where('role', 'basic')
            ->orderBy('name')
            ->limit($perPage)
            ->get(['id', 'name', 'email', 'jenjang']);

        $totalMentors = User::where('role', 'admin_sesi')->count();
        $totalStudents = User::where('role', 'basic')->count();

        return view('admin.classrooms.create', compact(
            'initialMentors',
            'initialStudents',
            'totalMentors',
            'totalStudents',
            'perPage'
        ));
    }

    /**
     * Halaman form edit classroom (dedicated page).
     */
    public function edit(int $id)
    {
        $classroom = Classroom::with([
            'mentors' => fn ($q) => $q->select('users.id', 'users.name', 'users.email'),
            'students' => fn ($q) => $q->select('users.id', 'users.name', 'users.email', 'users.jenjang'),
        ])->find($id);

        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $perPage = 25;

        $initialMentors = User::where('role', 'admin_sesi')
            ->orderBy('name')
            ->limit($perPage)
            ->get(['id', 'name', 'email']);

        $initialStudents = User::where('role', 'basic')
            ->orderBy('name')
            ->limit($perPage)
            ->get(['id', 'name', 'email', 'jenjang']);

        $totalMentors = User::where('role', 'admin_sesi')->count();
        $totalStudents = User::where('role', 'basic')->count();

        $priorityMentor = $classroom->mentors->first(fn ($mentor) => (bool) $mentor->pivot->is_priority);
        $priorityMentorId = $priorityMentor?->id;

        return view('admin.classrooms.edit', compact(
            'classroom',
            'initialMentors',
            'initialStudents',
            'totalMentors',
            'totalStudents',
            'perPage',
            'priorityMentorId'
        ));
    }

    /**
     * Endpoint AJAX pencarian mentor (admin_sesi) atau siswa (basic) ber-paginasi untuk filter debounce + Load More.
     */
    public function searchUsers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role' => ['required', Rule::in(['admin_sesi', 'basic'])],
            'search' => ['nullable', 'string', 'max:255'],
            'exclude_classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $role = $request->input('role');
        $perPage = (int) $request->input('per_page', 25);
        $page = (int) $request->input('page', 1);

        $query = User::where('role', $role);

        if ($request->filled('exclude_classroom_id')) {
            $excludeClassroomId = (int) $request->input('exclude_classroom_id');
            if ($role === 'admin_sesi') {
                $query->whereDoesntHave('mentoredClassrooms', fn ($q) => $q->where('classrooms.id', $excludeClassroomId));
            } else {
                $query->whereDoesntHave('enrolledClassrooms', fn ($q) => $q->where('classrooms.id', $excludeClassroomId));
            }
        }

        if ($request->filled('search')) {
            $search = strtolower(trim($request->input('search')));
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%'])
                    ->orWhereRaw('LOWER(email) LIKE ?', ['%' . $search . '%']);
            });
        }

        $paginator = $query->orderBy('name')
            ->paginate($perPage, ['id', 'name', 'email', 'jenjang'], 'page', $page);

        return $this->successResponse([
            'users' => $paginator->items(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
        ]);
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
            'mentor_ids' => ['nullable', 'array'],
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
     * Menampilkan detail classroom dengan pagination & search untuk daftar mentor dan siswa (skala ratusan/ribuan user).
     */
    public function show(Request $request, int $id)
    {
        $classroom = Classroom::find($id);

        if (! $classroom) {
            if ($request->ajax() || $request->wantsJson()) {
                return $this->errorResponse('Classroom tidak ditemukan.', 404);
            }

            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        if ($request->ajax() || $request->wantsJson()) {
            $classroom->load(['mentors', 'students']);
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

        $totalMentorsCount = $classroom->mentors()->count();
        $totalStudentsCount = $classroom->students()->count();

        // Daftar mentor terdaftar di kelas (paginated 10/halaman + search)
        $enrolledMentorsQuery = $classroom->mentors();
        if ($request->filled('mentor_search')) {
            $mentorSearch = strtolower(trim($request->input('mentor_search')));
            $enrolledMentorsQuery->where(function ($q) use ($mentorSearch) {
                $q->whereRaw('LOWER(users.name) LIKE ?', ['%' . $mentorSearch . '%'])
                    ->orWhereRaw('LOWER(users.email) LIKE ?', ['%' . $mentorSearch . '%']);
            });
        }
        $enrolledMentors = $enrolledMentorsQuery
            ->paginate(10, ['users.id', 'users.name', 'users.email'], 'mentor_page')
            ->withQueryString();

        // Daftar siswa terdaftar di kelas (paginated 15/halaman + search)
        $enrolledStudentsQuery = $classroom->students();
        if ($request->filled('student_search')) {
            $studentSearch = strtolower(trim($request->input('student_search')));
            $enrolledStudentsQuery->where(function ($q) use ($studentSearch) {
                $q->whereRaw('LOWER(users.name) LIKE ?', ['%' . $studentSearch . '%'])
                    ->orWhereRaw('LOWER(users.email) LIKE ?', ['%' . $studentSearch . '%'])
                    ->orWhereRaw('LOWER(COALESCE(users.phone, \'\')) LIKE ?', ['%' . $studentSearch . '%']);
            });
        }
        $enrolledStudents = $enrolledStudentsQuery
            ->paginate(15, ['users.id', 'users.name', 'users.email', 'users.phone', 'users.jenjang'], 'student_page')
            ->withQueryString();

        // Kandidat mentor & siswa yang belum masuk kelas (initial 25 + Load More via searchUsers)
        $perPage = 25;

        $availableMentorsQuery = User::where('role', 'admin_sesi')
            ->whereDoesntHave('mentoredClassrooms', fn ($q) => $q->where('classrooms.id', $classroom->id));
        $availableMentorsTotal = (clone $availableMentorsQuery)->count();
        $availableMentors = $availableMentorsQuery
            ->orderBy('name')
            ->limit($perPage)
            ->get(['id', 'name', 'email']);

        $availableStudentsQuery = User::where('role', 'basic')
            ->whereDoesntHave('enrolledClassrooms', fn ($q) => $q->where('classrooms.id', $classroom->id));
        $availableStudentsTotal = (clone $availableStudentsQuery)->count();
        $availableStudents = $availableStudentsQuery
            ->orderBy('name')
            ->limit($perPage)
            ->get(['id', 'name', 'email', 'jenjang']);

        return view('admin.classrooms.show', compact(
            'classroom',
            'totalMentorsCount',
            'totalStudentsCount',
            'enrolledMentors',
            'enrolledStudents',
            'availableMentors',
            'availableMentorsTotal',
            'availableStudents',
            'availableStudentsTotal',
            'perPage'
        ));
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
            'mentor_ids' => ['nullable', 'array'],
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
