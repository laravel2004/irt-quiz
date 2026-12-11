<?php

namespace App\Http\Controllers\Participant;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomAttendance;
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
     * Menampilkan detail classroom beserta List Activity (absensi mentor yang sudah disubmit).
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

        // List Activity: hanya absensi yang sudah disubmit oleh mentor, terbaru paling atas
        $activitiesQuery = ClassroomAttendance::with('mentor')
            ->where('classroom_id', $classroom->id)
            ->whereNotNull('submitted_at')
            ->orderByDesc('meeting_date')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        $totalActivitiesCount = (clone $activitiesQuery)->count();
        $activities = $activitiesQuery
            ->paginate(10, ['*'], 'activity_page')
            ->withQueryString();

        $mentors = $classroom->mentors()
            ->get(['users.id', 'users.name', 'users.email']);

        return view('participant.classrooms.show', compact(
            'classroom',
            'totalMentorsCount',
            'totalStudentsCount',
            'totalActivitiesCount',
            'activities',
            'mentors'
        ));
    }

    /**
     * Menampilkan detail 1 aktivitas pertemuan berisi link Materi & link Rekaman Zoom Meeting.
     */
    public function showActivity(int $classroomId, int $attendanceId)
    {
        $user = auth()->user();

        $classroom = Classroom::where('id', $classroomId)
            ->where('is_active', true)
            ->whereHas('students', fn ($q) => $q->where('users.id', $user->id))
            ->first();

        if (! $classroom) {
            abort(403, 'Anda tidak memiliki akses ke classroom ini atau classroom tidak aktif.');
        }

        $activity = ClassroomAttendance::with('mentor')
            ->where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->whereNotNull('submitted_at')
            ->first();

        if (! $activity) {
            abort(404, 'Aktivitas pertemuan tidak ditemukan.');
        }

        return view('participant.classrooms.activity_show', compact('classroom', 'activity'));
    }
}
