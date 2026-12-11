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

        $mentoredClassroomsCount = $user->mentoredClassrooms()
            ->where('classrooms.is_active', true)
            ->count();

        return view('admin_sesi.dashboard', compact(
            'assignedSessionsCount',
            'mentoredClassroomsCount'
        ));
    }
}
