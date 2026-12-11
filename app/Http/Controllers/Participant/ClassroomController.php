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
