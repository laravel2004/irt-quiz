<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ExamSessionParticipant;
use App\Models\ReportCard;
use App\Jobs\GenerateReportCardJob;
use App\Jobs\GenerateReportCardAiAnalysisJob;
use App\Services\MentorAttendanceExportService;
use Illuminate\Database\Eloquent\Builder;

class ParticipantController extends Controller
{
    use ResponseTrait;

    public function index(Request $request)
    {
        $query = User::whereIn('role', ['basic', 'admin_sesi', 'superadmin', 'admin'])->latest();
        
        if ($request->has('search') && !empty($request->search)) {
            $search = strtolower($request->search);
            $query->where(function($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%'])
                  ->orWhereRaw('LOWER(email) LIKE ?', ['%' . $search . '%']);
            });
        }
        
        $participants = $query->paginate(10)->withQueryString();
        
        if ($request->ajax()) {
            return $this->successResponse($participants->items());
        }

        return view('admin.participants.index', compact('participants'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
            'role' => 'required|in:basic,admin_sesi,superadmin,admin',
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) return $this->validationResponse($validator->errors());

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
            'role' => $request->role,
            'password' => Hash::make($request->password),
        ]);

        return $this->successResponse($user, 'Peserta berhasil ditambahkan', 201);
    }

    public function show($id)
    {
        $user = User::findOrFail($id);
        return $this->successResponse($user);
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $id,
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
            'role' => 'required|in:basic,admin_sesi,superadmin,admin',
            'password' => 'nullable|string|min:6',
        ]);

        if ($validator->fails()) return $this->validationResponse($validator->errors());

        $data = $request->only(['name', 'email', 'phone', 'address', 'role']);
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);
        return $this->successResponse($user, 'Data peserta berhasil diperbarui');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);
        $user->delete();
        return $this->successResponse(null, 'Peserta berhasil dihapus');
    }

    /**
     * Ambil daftar sesi ujian yang pernah diikuti user.
     * Digunakan untuk menampilkan checkbox di modal.
     */
    public function getReportSessions($id)
    {
        $user = \App\Models\User::findOrFail($id);

        // Ambil semua sesi ujian yang pernah diikuti user (yang sudah selesai)
        $sessions = ExamSessionParticipant::where('user_id', $user->id)
            ->whereNotNull('finished_at')
            ->with('examSession') // Load relasi nama sesi
            ->get()
            ->groupBy('exam_session_id') // Group agar tidak duplikat per sesi
            ->map(function ($participants) {
                $latest = $participants->sortByDesc('id')->first();
                return [
                    'exam_session_id'   => $latest->exam_session_id,
                    'session_name'      => $latest->examSession->name ?? '-',
                    'finished_at'       => $latest->finished_at,
                    'attempt_count'     => $participants->count(),
                ];
            })
            ->values();

        return $this->successResponse([
            'user_name' => $user->name,
            'sessions'  => $sessions,
        ]);
    }

    /**
     * Ambil history raport yang sudah pernah di-generate untuk peserta ini.
     */
    public function reportHistory($id)
    {
        $user = \App\Models\User::findOrFail($id);

        $reports = ReportCard::where('user_id', $user->id)
            ->with('generatedBy')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($report) {
                $sessionNames = \App\Models\ExamSession::whereIn('id', $report->session_ids)->pluck('name')->implode(', ');
                
                return [
                    'id' => $report->id,
                    'created_at' => $report->created_at->format('d M Y, H:i'),
                    'status' => $report->status,
                    'generated_by_name' => $report->generatedBy->name ?? 'Admin',
                    'sessions_text' => $sessionNames ?: '-',
                ];
            });

        return $this->successResponse([
            'user_name' => $user->name,
            'reports' => $reports
        ]);
    }

    /**
     * Terima pilihan sesi ujian dari admin, buat record ReportCard, dan dispatch Job.
     */
    public function generateReport(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'session_ids'   => 'required|array|min:1',
            'session_ids.*' => 'integer|exists:exam_sessions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $user = \App\Models\User::findOrFail($id);

        // Buat record di tabel report_cards
        $reportCard = ReportCard::create([
            'user_id'      => $user->id,
            'generated_by' => auth()->id(),
            'session_ids'  => $request->session_ids,
            'status'       => 'processing',
        ]);

        // Dispatch job ke queue
        GenerateReportCardJob::dispatch($reportCard->id);

        return $this->successResponse([
            'report_card_id' => $reportCard->id,
        ], 'Raport sedang diproses. Silakan tunggu beberapa saat.');
    }

    /**
     * Cek status generate raport (dipanggil polling dari frontend).
     */
    public function reportStatus($id)
    {
        $reportCard = ReportCard::findOrFail($id);

        return $this->successResponse([
            'status'        => $reportCard->status,
            'error_message' => $reportCard->error_message,
        ]);
    }

    /**
     * Tampilkan halaman raport yang sudah selesai di-generate.
     */
    public function viewReport($id)
    {
        $reportCard = ReportCard::with('user')->findOrFail($id);

        if ($reportCard->status !== 'completed') {
            return redirect()->route('admin.participants.index')
                ->with('error', 'Raport belum selesai diproses.');
        }

        return view('admin.participants.report', compact('reportCard'));
    }

    /**
     * Tampilkan halaman raport untuk dicetak.
     */
    public function printReport($id)
    {
        $reportCard = ReportCard::with('user')->findOrFail($id);

        if ($reportCard->status !== 'completed') {
            return redirect()->route('admin.report-cards.view', $id)
                             ->with('error', 'Raport belum selesai diproses.');
        }

        return view('admin.participants.report-print', compact('reportCard'));
    }

    /**
     * Trigger generate analisis AI untuk sebuah report card.
     * Mendukung generate pertama kali dan re-generate.
     */
    public function generateAiAnalysis(Request $request, $id)
    {
        $reportCard = ReportCard::findOrFail($id);

        // Cek apakah raport sudah completed
        if ($reportCard->status !== 'completed') {
            return $this->errorResponse('Raport belum selesai diproses.', 400);
        }

        // Jika sedang diproses, jangan dispatch lagi
        if ($reportCard->ai_analysis_status === 'processing') {
            return $this->successResponse([
                'ai_analysis_status' => 'processing',
            ], 'Analisis AI sedang diproses.');
        }

        // Reset status dan dispatch job baru (untuk generate pertama kali ATAU re-generate)
        $reportCard->update([
            'ai_analysis_status' => 'processing',
            'ai_analysis'        => null,
        ]);

        GenerateReportCardAiAnalysisJob::dispatch($reportCard->id);

        return $this->successResponse([
            'ai_analysis_status' => 'processing',
        ], 'Analisis AI sedang diproses. Tunggu beberapa saat.');
    }

    /**
     * Cek status analisis AI (dipanggil polling dari frontend).
     */
    public function aiAnalysisStatus($id)
    {
        $reportCard = ReportCard::findOrFail($id);

        return $this->successResponse([
            'ai_analysis_status' => $reportCard->ai_analysis_status,
            'ai_analysis'        => $reportCard->ai_analysis_status === 'completed'
                ? $reportCard->ai_analysis
                : null,
        ]);
    }

    // ==================== BULK RAPORT ====================

    /**
     * Ambil semua peserta role 'basic' (tanpa pagination) untuk modal bulk raport.
     */
    public function allBasicParticipants()
    {
        $users = User::where('role', 'basic')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return $this->successResponse([
            'participants' => $users,
        ]);
    }

    /**
     * Ambil daftar sesi ujian yang SEMUA user terpilih pernah ikuti.
     * Dipanggil via GET dengan query: ?user_ids[]=1&user_ids[]=2&user_ids[]=3
     */
    public function getBulkReportSessions(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_ids'   => 'required|array|min:1',
            'user_ids.*' => 'integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $userIds = $request->user_ids;

        // Untuk setiap user, ambil daftar exam_session_id yang pernah dikerjakan
        $sessionSets = [];
        foreach ($userIds as $userId) {
            $sessionIds = ExamSessionParticipant::where('user_id', $userId)
                ->whereNotNull('finished_at')
                ->pluck('exam_session_id')
                ->unique()
                ->toArray();
            $sessionSets[] = $sessionIds;
        }

        // Cari irisan (intersection) dari semua set
        if (count($sessionSets) === 1) {
            $commonSessionIds = $sessionSets[0];
        } else {
            $commonSessionIds = array_values(array_intersect(...$sessionSets));
        }

        // Ambil data nama sesi
        $sessions = \App\Models\ExamSession::whereIn('id', $commonSessionIds)
            ->get()
            ->map(function ($session) {
                return [
                    'id'   => $session->id,
                    'name' => $session->name,
                ];
            });

        return $this->successResponse([
            'sessions' => $sessions,
        ]);
    }

    /**
     * Bulk generate raport untuk beberapa peserta sekaligus.
     * Menerima: { user_ids: [1,2,3], session_ids: [5,6] }
     * Mengembalikan: array of report_card_id yang baru dibuat
     */
    public function bulkGenerateReport(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_ids'      => 'required|array|min:1',
            'user_ids.*'    => 'integer|exists:users,id',
            'session_ids'   => 'required|array|min:1',
            'session_ids.*' => 'integer|exists:exam_sessions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $reportCards = [];

        foreach ($request->user_ids as $userId) {
            $reportCard = ReportCard::create([
                'user_id'      => $userId,
                'generated_by' => auth()->id(),
                'session_ids'  => $request->session_ids,
                'status'       => 'processing',
            ]);

            GenerateReportCardJob::dispatch($reportCard->id);

            $user = User::find($userId);
            $reportCards[] = [
                'report_card_id' => $reportCard->id,
                'user_id'        => $userId,
                'user_name'      => $user->name,
            ];
        }

        return $this->successResponse([
            'report_cards' => $reportCards,
        ], 'Bulk raport sedang diproses.');
    }

    /**
     * Menampilkan riwayat presensi mentor (role admin_sesi) di seluruh classroom
     * dengan filter start_date, end_date, status, dan classroom_id (urut terbaru paling atas).
     */
    public function attendances(Request $request, int $id)
    {
        $mentor = $this->findMentorOrAbort($id);
        $validated = $this->validateAttendanceFilters($request);
        $query = $this->buildMentorAttendancesQuery($mentor, $validated);

        // Hitung ringkasan statistik sesuai filter yang aktif
        $totalCount = (clone $query)->count();
        $submittedCount = (clone $query)->whereNotNull('submitted_at')->count();
        $pendingCount = (clone $query)->whereNull('submitted_at')->count();

        // Urutkan dari data terbaru paling atas (dengan pagination 15/halaman)
        $attendances = $query
            ->orderByDesc('meeting_date')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Daftar classroom yang pernah memiliki presensi untuk mentor ini (untuk dropdown filter)
        $classroomIds = ClassroomAttendance::where('mentor_id', $mentor->id)
            ->distinct()
            ->pluck('classroom_id');

        $classrooms = Classroom::whereIn('id', $classroomIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.participants.attendances', compact(
            'mentor',
            'attendances',
            'classrooms',
            'totalCount',
            'submittedCount',
            'pendingCount'
        ));
    }

    /**
     * Export seluruh riwayat presensi mentor sesuai filter yang diterapkan (TANPA pagination)
     * dalam format Excel (.xlsx) atau CSV (.csv).
     */
    public function exportAttendances(Request $request, int $id, MentorAttendanceExportService $exportService)
    {
        $mentor = $this->findMentorOrAbort($id);
        $validated = $this->validateAttendanceFilters($request, [
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        // Ambil SEMUA data sesuai filter TANPA pagination, urut terbaru paling atas
        $attendances = $this->buildMentorAttendancesQuery($mentor, $validated)
            ->orderByDesc('meeting_date')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        $format = $validated['format'] ?? 'csv';

        if ($format === 'xlsx') {
            return $exportService->exportXlsx($mentor, $attendances, $validated);
        }

        return $exportService->exportCsv($mentor, $attendances, $validated);
    }

    /**
     * Cari user berdasarkan ID dan pastikan ber-role admin_sesi (mentor).
     */
    private function findMentorOrAbort(int $id): User
    {
        $mentor = User::findOrFail($id);

        if ($mentor->role !== 'admin_sesi') {
            abort(404, 'Riwayat presensi hanya tersedia untuk user dengan role Admin Sesi.');
        }

        return $mentor;
    }

    /**
     * Validasi parameter filter riwayat presensi mentor.
     *
     * @param  array<string, mixed>  $extraRules
     * @return array<string, mixed>
     */
    private function validateAttendanceFilters(Request $request, array $extraRules = []): array
    {
        return $request->validate(array_merge([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:submitted,pending'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
        ], $extraRules), [
            'start_date.date' => 'Format tanggal mulai tidak valid.',
            'end_date.date' => 'Format tanggal akhir tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih kecil dari tanggal mulai.',
            'format.in' => 'Format export harus berupa csv atau xlsx.',
        ]);
    }

    /**
     * Bangun query dasar ClassroomAttendance milik mentor dengan seluruh filter aktif.
     *
     * @param  array<string, mixed>  $filters
     */
    private function buildMentorAttendancesQuery(User $mentor, array $filters): Builder
    {
        $query = ClassroomAttendance::with('classroom')
            ->where('mentor_id', $mentor->id);

        if (! empty($filters['start_date'])) {
            $query->whereDate('meeting_date', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->whereDate('meeting_date', '<=', $filters['end_date']);
        }

        if (! empty($filters['classroom_id'])) {
            $query->where('classroom_id', (int) $filters['classroom_id']);
        }

        if (! empty($filters['status'])) {
            if ($filters['status'] === 'submitted') {
                $query->whereNotNull('submitted_at');
            } else {
                $query->whereNull('submitted_at');
            }
        }

        return $query;
    }
}
