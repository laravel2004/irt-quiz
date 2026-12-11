<?php

namespace App\Http\Controllers\AdminSesi;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use Illuminate\Http\Request;

class ClassroomController extends Controller
{
    /**
     * Menampilkan daftar classroom aktif di mana Admin Sesi ditugaskan sebagai mentor.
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
     * Menampilkan detail classroom aktif untuk mentor (Admin Sesi) yang ditugaskan.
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
        $totalAttendancesCount = $classroom->attendances()->count();

        $attendancePerPage = (int) $request->input('attendance_per_page', 5);
        if (! in_array($attendancePerPage, [5, 10, 15, 25], true)) {
            $attendancePerPage = 5;
        }

        $attendancesQuery = ClassroomAttendance::with('mentor')
            ->where('classroom_id', $classroom->id)
            ->orderByDesc('meeting_date')
            ->orderByDesc('id');

        if ($request->filled('attendance_status') && in_array($request->attendance_status, ['pending', 'submitted'], true)) {
            if ($request->attendance_status === 'submitted') {
                $attendancesQuery->whereNotNull('submitted_at');
            } else {
                $attendancesQuery->whereNull('submitted_at');
            }
        }

        $attendances = $attendancesQuery
            ->paginate($attendancePerPage, ['*'], 'attendance_page')
            ->withQueryString();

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
            'totalAttendancesCount',
            'attendancePerPage',
            'attendances',
            'mentors',
            'students'
        ));
    }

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
            ->with('success', 'Absensi pertemuan tanggal '.$attendance->meeting_date->format('d M Y').' berhasil disubmit.');
    }
}
