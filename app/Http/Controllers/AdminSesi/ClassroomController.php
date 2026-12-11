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
            ->where('classrooms.is_active', true)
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
            ->where('is_active', true)
            ->whereHas('mentors', fn ($q) => $q->where('users.id', $user->id))
            ->first();

        if (! $classroom) {
            abort(403, 'Anda tidak ditugaskan sebagai mentor di classroom ini atau classroom tidak aktif.');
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
