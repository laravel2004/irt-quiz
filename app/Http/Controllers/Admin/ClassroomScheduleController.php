<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Services\ClassroomAttendanceGeneratorService;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ClassroomScheduleController extends Controller
{
    use ResponseTrait;

    /**
     * Menampilkan seluruh jadwal absensi di semua classroom untuk hari ini (WIB).
     */
    public function todaySchedules(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,submitted'],
        ]);

        $today = now('Asia/Jakarta');
        $todayDate = $today->toDateString();

        // Statistik keseluruhan hari ini (semua classroom)
        $statsQuery = ClassroomAttendance::whereDate('meeting_date', $todayDate);
        $totalCount = (clone $statsQuery)->count();
        $submittedCount = (clone $statsQuery)->whereNotNull('submitted_at')->count();
        $pendingCount = (clone $statsQuery)->whereNull('submitted_at')->count();

        // Query daftar jadwal hari ini dengan relasi classroom, daftar mentor kelas, dan mentor bertugas
        $query = ClassroomAttendance::with(['classroom.mentors', 'mentor'])
            ->whereDate('meeting_date', $todayDate);

        if (! empty($validated['search'])) {
            $search = strtolower(trim($validated['search']));
            $query->where(function ($q) use ($search) {
                $q->whereHas('classroom', function ($cq) use ($search) {
                    $cq->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%']);
                })->orWhereHas('mentor', function ($mq) use ($search) {
                    $mq->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%']);
                });
            });
        }

        if (! empty($validated['status'])) {
            if ($validated['status'] === 'submitted') {
                $query->whereNotNull('submitted_at');
            } else {
                $query->whereNull('submitted_at');
            }
        }

        // Prioritaskan Belum Absen di atas, lalu urut berdasarkan classroom_id dan id
        $attendances = $query
            ->orderByRaw('CASE WHEN submitted_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('classroom_id')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.classrooms.today_schedules', compact(
            'today',
            'attendances',
            'totalCount',
            'submittedCount',
            'pendingCount'
        ));
    }

    /**
     * Mengedit jadwal absensi yang BELUM disubmit (ubah mentor bertugas & tanggal pertemuan).
     */
    public function updatePendingAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            return $this->errorResponse('Data jadwal absensi tidak ditemukan.', 404);
        }

        if ($attendance->isSubmitted()) {
            return $this->errorResponse('Jadwal absensi sudah disubmit. Gunakan halaman Edit Absensi untuk mengubah bukti & materi.', 422);
        }

        $validator = Validator::make($request->all(), [
            'mentor_id' => [
                'nullable',
                'integer',
                Rule::exists('classroom_mentor', 'user_id')->where(fn ($q) => $q->where('classroom_id', $classroom->id)),
            ],
            'meeting_date' => ['required', 'date_format:Y-m-d'],
        ], [
            'mentor_id.exists' => 'Mentor harus merupakan mentor yang terdaftar di classroom ini.',
            'meeting_date.required' => 'Tanggal pertemuan wajib diisi.',
            'meeting_date.date_format' => 'Format tanggal pertemuan harus YYYY-MM-DD.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $targetDate = $request->input('meeting_date');

        // Cek duplikasi tanggal untuk schedule_id yang sama (menggunakan whereDate agar konsisten di MySQL & SQLite)
        $duplicateExists = ClassroomAttendance::where('schedule_id', $attendance->schedule_id)
            ->whereDate('meeting_date', $targetDate)
            ->where('id', '!=', $attendance->id)
            ->exists();

        if ($duplicateExists) {
            return $this->errorResponse('Sudah terdapat jadwal absensi untuk classroom ini pada tanggal tersebut.', 422);
        }

        $attendance->update([
            'mentor_id' => $request->filled('mentor_id') ? (int) $request->input('mentor_id') : null,
            'meeting_date' => $targetDate,
        ]);

        return $this->successResponse(
            $attendance->fresh(['mentor', 'classroom']),
            'Jadwal absensi berhasil diperbarui.'
        );
    }

    /**
     * Menghapus jadwal absensi (baik belum absen maupun sudah absen) beserta file upload terkait jika ada.
     */
    public function destroyAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            if ($request->ajax() || $request->wantsJson()) {
                return $this->errorResponse('Classroom tidak ditemukan.', 404);
            }

            return redirect()->route('admin.classrooms.today-schedules.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            if ($request->ajax() || $request->wantsJson()) {
                return $this->errorResponse('Data jadwal absensi tidak ditemukan.', 404);
            }

            return redirect()->route('admin.classrooms.today-schedules.index')->with('error', 'Data jadwal absensi tidak ditemukan.');
        }

        // Bersihkan file di storage public agar tidak meninggalkan file yatim
        if ($attendance->screenshoot_zoom) {
            Storage::disk('public')->delete($attendance->screenshoot_zoom);
        }
        if ($attendance->file_materi) {
            Storage::disk('public')->delete($attendance->file_materi);
        }

        $attendance->delete();

        if ($request->ajax() || $request->wantsJson()) {
            return $this->successResponse(null, 'Jadwal absensi berhasil dihapus.');
        }

        return back()->with('success', 'Jadwal absensi berhasil dihapus.');
    }

    /**
     * Menampilkan halaman Setting Jadwal & Riwayat Transaksi Absensi Classroom (New Page).
     */
    public function edit(Request $request, int $id)
    {
        $classroom = Classroom::with(['mentors', 'schedule'])->find($id);

        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $schedule = $classroom->schedule;

        // Default mentor_id pada form: mentor pada schedule yang tersimpan, atau fallback ke Mentor Utama (is_priority = true)
        $primaryMentor = $classroom->mentors->first(fn ($mentor) => (bool) $mentor->pivot->is_priority);
        $defaultMentorId = $schedule?->mentor_id ?? $primaryMentor?->id;

        $attendancesQuery = ClassroomAttendance::with('mentor')
            ->where('classroom_id', $classroom->id)
            ->orderByDesc('meeting_date')
            ->orderByDesc('id');

        if ($request->filled('status') && in_array($request->status, ['submitted', 'pending'], true)) {
            if ($request->status === 'submitted') {
                $attendancesQuery->whereNotNull('submitted_at');
            } else {
                $attendancesQuery->whereNull('submitted_at');
            }
        }

        $attendances = $attendancesQuery->paginate(15)->withQueryString();

        return view('admin.classrooms.schedule', compact(
            'classroom',
            'schedule',
            'defaultMentorId',
            'attendances'
        ));
    }

    /**
     * Menyimpan / memperbarui master jadwal di classroom_schedules.
     */
    public function update(Request $request, int $id)
    {
        $classroom = Classroom::with('mentors')->find($id);
        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $validated = $request->validate([
            'mentor_id' => [
                'nullable',
                'integer',
                Rule::exists('classroom_mentor', 'user_id')->where(fn ($q) => $q->where('classroom_id', $classroom->id)),
            ],
            'is_sunday' => ['nullable', 'boolean'],
            'is_monday' => ['nullable', 'boolean'],
            'is_tuesday' => ['nullable', 'boolean'],
            'is_wednesday' => ['nullable', 'boolean'],
            'is_thursday' => ['nullable', 'boolean'],
            'is_friday' => ['nullable', 'boolean'],
            'is_saturday' => ['nullable', 'boolean'],
        ], [
            'mentor_id.exists' => 'Default mentor harus merupakan mentor yang terdaftar di classroom ini.',
        ]);

        // Jika mentor_id tidak dikirim, fallback otomatis ke Mentor Utama (is_priority = true)
        $mentorId = $validated['mentor_id'] ?? $classroom->priorityMentors()->value('users.id');

        ClassroomSchedule::updateOrCreate(
            ['classroom_id' => $classroom->id],
            [
                'mentor_id' => $mentorId,
                'is_sunday' => $request->boolean('is_sunday'),
                'is_monday' => $request->boolean('is_monday'),
                'is_tuesday' => $request->boolean('is_tuesday'),
                'is_wednesday' => $request->boolean('is_wednesday'),
                'is_thursday' => $request->boolean('is_thursday'),
                'is_friday' => $request->boolean('is_friday'),
                'is_saturday' => $request->boolean('is_saturday'),
            ]
        );

        return redirect()
            ->route('admin.classrooms.schedule.edit', $classroom->id)
            ->with('success', 'Jadwal classroom berhasil disimpan.');
    }

    /**
     * Trigger manual pembuatan absensi untuk hari ini (WIB) berdasarkan master jadwal.
     */
    public function generateToday(int $id, ClassroomAttendanceGeneratorService $generator)
    {
        $classroom = Classroom::with('schedule')->find($id);
        if (! $classroom || ! $classroom->schedule) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $id)
                ->with('error', 'Harap simpan setting jadwal terlebih dahulu.');
        }

        $today = now('Asia/Jakarta');
        if (! $classroom->is_active) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $classroom->id)
                ->with('error', 'Classroom sedang nonaktif sehingga absensi tidak dapat digenerate.');
        }

        if (! $classroom->schedule->isScheduledForDate($today)) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $classroom->id)
                ->with('error', 'Hari ini tidak termasuk jadwal aktif classroom ini.');
        }

        $created = $generator->generateForSchedule($classroom->schedule, $today);

        return redirect()
            ->route('admin.classrooms.schedule.edit', $classroom->id)
            ->with($created ? 'success' : 'error', $created
                ? 'Transaksi absensi hari ini berhasil dibuat.'
                : 'Transaksi absensi untuk hari ini sudah pernah dibuat.');
    }

    /**
     * Mengganti mentor_id pada transaksi absensi.
     * Hanya diperbolehkan oleh Superadmin, mentor pengganti wajib terdaftar di classroom_mentor,
     * dan absensi BELUM disubmit (submitted_at === null).
     */
    public function updateAttendanceMentor(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            return $this->errorResponse('Classroom tidak ditemukan.', 404);
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            return $this->errorResponse('Data absensi pertemuan tidak ditemukan.', 404);
        }

        if ($attendance->isSubmitted()) {
            return $this->errorResponse('Mentor tidak dapat diganti karena absensi sudah disubmit.', 422);
        }

        $validator = Validator::make($request->all(), [
            'mentor_id' => [
                'required',
                'integer',
                Rule::exists('classroom_mentor', 'user_id')->where(fn ($q) => $q->where('classroom_id', $classroom->id)),
            ],
        ], [
            'mentor_id.required' => 'Pilih mentor pengganti.',
            'mentor_id.exists' => 'Mentor pengganti harus merupakan mentor yang terdaftar di classroom ini.',
        ]);

        if ($validator->fails()) {
            return $this->validationResponse($validator->errors());
        }

        $attendance->update([
            'mentor_id' => (int) $request->input('mentor_id'),
        ]);

        return $this->successResponse($attendance->fresh('mentor'), 'Mentor pertemuan berhasil diganti.');
    }

    /**
     * Halaman edit data upload & link absensi mentor yang sudah disubmit (khusus Superadmin).
     */
    public function editAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $redirectTo = $request->query('redirect_to') === 'today_schedules' ? 'today_schedules' : 'schedule';
        $fallbackRoute = $redirectTo === 'today_schedules'
            ? route('admin.classrooms.today-schedules.index')
            : route('admin.classrooms.schedule.edit', $classroom->id);

        $attendance = ClassroomAttendance::with('mentor')
            ->where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            return redirect($fallbackRoute)
                ->with('error', 'Data absensi pertemuan tidak ditemukan.');
        }

        if (! $attendance->isSubmitted()) {
            return redirect($fallbackRoute)
                ->with('error', 'Absensi ini belum disubmit oleh mentor sehingga belum dapat diedit.');
        }

        return view('admin.classrooms.attendance_edit', compact('classroom', 'attendance', 'redirectTo'));
    }

    /**
     * Memperbarui upload & link absensi mentor yang sudah disubmit (mengganti atau melengkapi field).
     */
    public function updateAttendance(Request $request, int $classroomId, int $attendanceId)
    {
        $classroom = Classroom::find($classroomId);
        if (! $classroom) {
            return redirect()->route('admin.classrooms.index')->with('error', 'Classroom tidak ditemukan.');
        }

        $attendance = ClassroomAttendance::where('id', $attendanceId)
            ->where('classroom_id', $classroom->id)
            ->first();

        if (! $attendance) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $classroom->id)
                ->with('error', 'Data absensi pertemuan tidak ditemukan.');
        }

        if (! $attendance->isSubmitted()) {
            return redirect()
                ->route('admin.classrooms.schedule.edit', $classroom->id)
                ->with('error', 'Absensi ini belum disubmit oleh mentor.');
        }

        $validated = $request->validate([
            'screenshoot_zoom' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'file_materi' => ['nullable', 'file', 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip', 'max:10240'],
            'remove_file_materi' => ['nullable', 'boolean'],
            'link_materi' => ['nullable', 'string', 'max:2048', 'url'],
            'link_record_zoom' => ['nullable', 'string', 'max:2048', 'url'],
        ], [
            'screenshoot_zoom.image' => 'Screenshot Zoom harus berupa file gambar (JPG, PNG, WEBP).',
            'screenshoot_zoom.max' => 'Ukuran Screenshot Zoom maksimal 5 MB.',
            'file_materi.mimes' => 'File Materi harus berformat PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, atau ZIP.',
            'file_materi.max' => 'Ukuran File Materi maksimal 10 MB.',
            'link_materi.url' => 'Link Materi harus berupa URL yang valid (misal: https://...).',
            'link_record_zoom.url' => 'Link Record Zoom harus berupa URL yang valid (misal: https://...).',
        ]);

        $willHaveFileMateri = $request->hasFile('file_materi')
            || ($attendance->file_materi && ! $request->boolean('remove_file_materi'));
        $willHaveLinkMateri = ! empty($validated['link_materi']);

        if (! $willHaveFileMateri && ! $willHaveLinkMateri) {
            return back()
                ->withInput()
                ->withErrors([
                    'file_materi' => 'Minimal salah satu harus tetap terisi: File Materi atau Link Materi.',
                    'link_materi' => 'Minimal salah satu harus tetap terisi: Link Materi atau File Materi.',
                ]);
        }

        $updateData = [
            'link_materi' => $validated['link_materi'] ?? null,
            'link_record_zoom' => $validated['link_record_zoom'] ?? null,
        ];

        if ($request->hasFile('screenshoot_zoom')) {
            $oldZoom = $attendance->screenshoot_zoom;
            $updateData['screenshoot_zoom'] = $request->file('screenshoot_zoom')->store('attendances/zoom', 'public');
            if ($oldZoom) {
                Storage::disk('public')->delete($oldZoom);
            }
        }

        if ($request->hasFile('file_materi')) {
            $oldMateri = $attendance->file_materi;
            $updateData['file_materi'] = $request->file('file_materi')->store('attendances/materi', 'public');
            if ($oldMateri) {
                Storage::disk('public')->delete($oldMateri);
            }
        } elseif ($request->boolean('remove_file_materi') && $attendance->file_materi) {
            Storage::disk('public')->delete($attendance->file_materi);
            $updateData['file_materi'] = null;
        }

        $attendance->update($updateData);

        $redirectUrl = $request->input('redirect_to') === 'today_schedules'
            ? route('admin.classrooms.today-schedules.index')
            : route('admin.classrooms.schedule.edit', $classroom->id);

        return redirect($redirectUrl)
            ->with('success', 'Data absensi pertemuan tanggal '.$attendance->meeting_date->format('d M Y').' berhasil diperbarui.');
    }
}
