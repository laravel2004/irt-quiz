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
