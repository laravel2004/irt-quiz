@extends('layouts.admin')

@section('title', 'Jadwal Absensi Hari Ini')
@section('header_title', 'Jadwal Absensi Hari Ini')

@section('content')
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>

    <span class="badge" style="background: rgba(13, 148, 136, 0.12); color: #0f766e; padding: 8px 14px; font-size: 0.88rem; font-weight: 600;">
        <i class="fas fa-calendar-day" style="margin-right: 6px;"></i>
        {{ $today->translatedFormat('l, d M Y') }} (WIB)
    </span>
</div>

@if(session('success'))
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(16, 185, 129, 0.1); border-left: 4px solid #10b981; color: #065f46;">
        <i class="fas fa-check-circle" style="margin-right: 8px;"></i> {{ session('success') }}
    </div>
@endif

@if(session('error'))
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i> {{ session('error') }}
    </div>
@endif

<!-- Kartu Ringkasan Hari Ini -->
<div class="glass animate-fade-in" style="padding: 24px; margin-bottom: 24px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px;">
        <div style="padding: 16px 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
            <div style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 4px;">Total Jadwal Hari Ini</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: var(--text-primary);">{{ number_format($totalCount) }}</div>
        </div>
        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.25);">
            <div style="font-size: 0.8rem; color: #047857; margin-bottom: 4px;">Sudah Absen</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #059669;">{{ number_format($submittedCount) }}</div>
        </div>
        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.25);">
            <div style="font-size: 0.8rem; color: #b45309; margin-bottom: 4px;">Belum Absen</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #d97706;">{{ number_format($pendingCount) }}</div>
        </div>
    </div>
</div>

<!-- Daftar Jadwal Absensi Hari Ini di Semua Classroom -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; gap: 16px; flex-wrap: wrap;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Semua Jadwal Absensi Hari Ini</h3>
            <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">
                Menampilkan seluruh jadwal absensi lintas classroom untuk tanggal <strong>{{ $today->format('d M Y') }}</strong>. Superadmin dapat mengedit atau menghapus jadwal.
            </p>
        </div>

        <form method="GET" action="{{ route('admin.classrooms.today-schedules.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
            <div style="position: relative; width: 230px;">
                <i class="fas fa-search" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" name="search" class="form-input" placeholder="Cari classroom / mentor..." value="{{ request('search') }}" style="padding-left: 40px; margin-bottom: 0;">
            </div>
            <select name="status" class="form-input" style="width: 160px; margin-bottom: 0;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Belum Absen</option>
                <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Sudah Absen</option>
            </select>
            <button type="submit" class="btn-primary" style="padding: 10px 14px;">
                <i class="fas fa-filter"></i> Filter
            </button>
            @if(request()->hasAny(['search', 'status']) && (request('search') || request('status')))
                <a href="{{ route('admin.classrooms.today-schedules.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 55px;">NO</th>
                    <th>CLASSROOM</th>
                    <th>MENTOR BERTUGAS</th>
                    <th>STATUS</th>
                    <th>BUKTI & MATERI</th>
                    <th style="width: 130px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendances as $attendance)
                <tr id="attendance-row-{{ $attendance->id }}">
                    <td style="color: var(--text-secondary);">{{ $attendances->firstItem() + $loop->index }}</td>
                    <td>
                        @if($attendance->classroom)
                            <a href="{{ route('admin.classrooms.schedule.edit', $attendance->classroom->id) }}" style="font-weight: 600; color: var(--accent); text-decoration: none;">
                                {{ $attendance->classroom->name }}
                            </a>
                            @if(! $attendance->classroom->is_active)
                                <span class="badge" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; font-size: 0.72rem; margin-left: 6px;">Nonaktif</span>
                            @endif
                            @if($attendance->effectiveTimeRange())
                                <div style="font-size: 0.78rem; color: #0f766e; font-weight: 600; margin-top: 4px;">
                                    <i class="fas fa-clock" style="margin-right: 4px;"></i>{{ $attendance->effectiveTimeRange() }}
                                </div>
                            @endif
                        @else
                            <span style="color: var(--text-secondary);">-</span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->mentor)
                            <div style="font-weight: 600;">{{ $attendance->mentor->name }}</div>
                            <div style="font-size: 0.78rem; color: var(--text-secondary);">{{ $attendance->mentor->email }}</div>
                        @else
                            <span style="color: #b45309; font-size: 0.84rem; font-style: italic;">Belum ditentukan</span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->isSubmitted())
                            <span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; font-weight: 600;">
                                <i class="fas fa-check-circle"></i> Sudah Absen
                            </span>
                            <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 4px;">
                                {{ $attendance->submitted_at->format('d M Y, H:i') }} WIB
                            </div>
                        @else
                            <span class="badge" style="background: rgba(245, 158, 11, 0.14); color: #b45309; font-weight: 600;">
                                <i class="fas fa-clock"></i> Belum Absen
                            </span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->isSubmitted())
                            <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                                @if($attendance->screenshoot_zoom)
                                    <a href="{{ asset('storage/' . $attendance->screenshoot_zoom) }}" target="_blank" class="badge" style="background: #eff6ff; color: #1d4ed8; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-image"></i> Zoom
                                    </a>
                                @endif
                                @if($attendance->file_materi)
                                    <a href="{{ asset('storage/' . $attendance->file_materi) }}" target="_blank" class="badge" style="background: #f0fdf4; color: #15803d; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-file-download"></i> File Materi
                                    </a>
                                @endif
                                @if($attendance->link_materi)
                                    <a href="{{ $attendance->link_materi }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #f5f3ff; color: #6d28d9; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-link"></i> Link Materi
                                    </a>
                                @endif
                                @if($attendance->link_record_zoom)
                                    <a href="{{ $attendance->link_record_zoom }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #fef2f2; color: #b91c1c; text-decoration: none; padding: 4px 9px;">
                                        <i class="fas fa-video"></i> Record
                                    </a>
                                @endif
                            </div>
                        @else
                            <span style="color: var(--text-secondary); font-size: 0.84rem;">-</span>
                        @endif
                    </td>
                    <td style="text-align: center; white-space: nowrap;">
                        @if($attendance->isSubmitted())
                            <a href="{{ route('admin.classrooms.attendances.edit', [$attendance->classroom_id, $attendance->id, 'redirect_to' => 'today_schedules']) }}"
                               class="btn-icon"
                               title="Edit Bukti & Materi Absensi"
                               style="color: #2563eb;">
                                <i class="fas fa-edit"></i>
                            </a>
                        @else
                            <button type="button"
                                    class="btn-icon"
                                    onclick="openEditAttendanceModal({{ $attendance->id }})"
                                    title="Edit Mentor / Tanggal Jadwal"
                                    style="color: #2563eb;">
                                <i class="fas fa-edit"></i>
                            </button>
                        @endif

                        <button type="button"
                                class="btn-icon delete"
                                onclick="deleteAttendance({{ $attendance->id }})"
                                title="Hapus Jadwal Absensi">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-secondary);">
                        Tidak ada jadwal absensi untuk hari ini ({{ $today->format('d M Y') }}).
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($attendances->total() > 0)
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 20px;">
            <span style="font-size: 0.84rem; color: var(--text-secondary);">
                Menampilkan {{ $attendances->firstItem() }}–{{ $attendances->lastItem() }} dari {{ number_format($attendances->total()) }} jadwal hari ini
            </span>
            <div class="classroom-pagination">
                {{ $attendances->links() }}
            </div>
        </div>
    @endif
</div>

<!-- Modal Edit Jadwal Absensi (untuk status Belum Absen) -->
<div class="modal-overlay" id="editAttendanceModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 520px; width: 92%; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <div>
                <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Edit Jadwal Absensi</h3>
                <p id="editModalClassroomName" style="color: var(--text-secondary); font-size: 0.86rem; margin: 4px 0 0 0;"></p>
            </div>
            <button type="button" class="btn-icon" onclick="closeEditAttendanceModal()" title="Tutup">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="editAttendanceForm" onsubmit="submitEditAttendance(event)">
            <input type="hidden" id="editAttendanceId">

            <div class="form-group">
                <label for="editMeetingDate">Tanggal Pertemuan</label>
                <input type="date" id="editMeetingDate" name="meeting_date" class="form-input" required>
                <small style="color: var(--text-secondary); display: block; margin-top: 4px;">
                    Jika tanggal diubah ke selain hari ini, jadwal akan berpindah dari daftar hari ini ke tanggal tujuan.
                </small>
            </div>

            <div class="form-group">
                <label style="margin-bottom: 8px; display: block;">
                    Jam Pertemuan (WIB) <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span>
                </label>
                <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;">
                    <div>
                        <label for="editStartTime" style="font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 4px;">Jam Mulai</label>
                        <input type="time" id="editStartTime" name="start_time" class="form-input" style="margin-bottom: 0;">
                    </div>
                    <div>
                        <label for="editEndTime" style="font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 4px;">Jam Selesai</label>
                        <input type="time" id="editEndTime" name="end_time" class="form-input" style="margin-bottom: 0;">
                    </div>
                </div>
                <small style="color: var(--text-secondary); display: block; margin-top: 4px;">
                    Default mengikuti jam classroom. Perubahan jam di sini hanya berlaku untuk transaksi pertemuan ini (tidak mengubah master jadwal classroom).
                </small>
            </div>

            <div class="form-group">
                <label for="editMentorId">Mentor Bertugas</label>
                <select id="editMentorId" name="mentor_id" class="form-input">
                    <option value="">-- Belum ditentukan --</option>
                </select>
                <small id="editMentorEmptyHint" style="color: #b45309; display: none; margin-top: 4px;">
                    <i class="fas fa-info-circle"></i> Belum ada mentor yang terdaftar pada classroom ini.
                </small>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 24px;">
                <button type="button" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border);" onclick="closeEditAttendanceModal()">
                    Batal
                </button>
                <button type="submit" id="saveEditAttendanceBtn" class="btn-primary">
                    <i class="fas fa-save"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

@php
    $attendanceMap = [];
    foreach ($attendances as $item) {
        $mentors = $item->classroom
            ? $item->classroom->mentors->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
                'is_priority' => (bool) ($m->pivot->is_priority ?? false),
            ])->values()->all()
            : [];

        $attendanceMap[$item->id] = [
            'id' => $item->id,
            'classroom_id' => $item->classroom_id,
            'classroom_name' => $item->classroom->name ?? '-',
            'mentor_id' => $item->mentor_id,
            'meeting_date' => $item->meeting_date->format('Y-m-d'),
            'start_time' => $item->effectiveStartTime(),
            'end_time' => $item->effectiveEndTime(),
            'is_submitted' => $item->isSubmitted(),
            'mentors' => $mentors,
            'update_url' => route('admin.classrooms.attendances.update-pending', [$item->classroom_id, $item->id]),
            'delete_url' => route('admin.classrooms.attendances.destroy', [$item->classroom_id, $item->id]),
        ];
    }
@endphp

<style>
    .classroom-pagination .pagination { display: flex !important; gap: 6px !important; list-style: none !important; padding: 0 !important; margin: 0 !important; align-items: center !important; justify-content: center !important; flex-wrap: wrap !important; }
    .classroom-pagination .page-item .page-link { min-width: 36px !important; height: 36px !important; padding: 0 10px !important; display: flex !important; align-items: center !important; justify-content: center !important; background: #f8fafc !important; border: 1px solid var(--glass-border) !important; border-radius: 10px !important; color: var(--text-secondary) !important; text-decoration: none !important; font-weight: 600 !important; font-size: 0.85rem !important; }
    .classroom-pagination .page-item.active .page-link { background: var(--accent) !important; border-color: var(--accent) !important; color: #ffffff !important; }
    .classroom-pagination .page-item.disabled .page-link { opacity: 0.4 !important; cursor: not-allowed !important; }
    .classroom-pagination nav > div:first-child { display: none !important; }
    .classroom-pagination nav > div:last-child { display: flex !important; justify-content: center !important; width: 100% !important; }
</style>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const attendanceMap = @json($attendanceMap);

    function extractErrorMessage(data, fallback) {
        if (data && data.data && typeof data.data === 'object') {
            const firstFieldErrors = Object.values(data.data)[0];
            if (Array.isArray(firstFieldErrors) && firstFieldErrors.length > 0) {
                return firstFieldErrors[0];
            }
        }
        return (data && data.message) ? data.message : fallback;
    }

    function openEditAttendanceModal(attendanceId) {
        const item = attendanceMap[attendanceId];
        if (!item || item.is_submitted) return;

        document.getElementById('editAttendanceId').value = item.id;
        document.getElementById('editModalClassroomName').innerText = item.classroom_name;
        document.getElementById('editMeetingDate').value = item.meeting_date;
        document.getElementById('editStartTime').value = item.start_time || '';
        document.getElementById('editEndTime').value = item.end_time || '';

        const mentorSelect = document.getElementById('editMentorId');
        mentorSelect.innerHTML = '<option value="">-- Belum ditentukan --</option>';

        item.mentors.forEach(mentor => {
            const opt = document.createElement('option');
            opt.value = mentor.id;
            opt.textContent = `${mentor.name} (${mentor.email})${mentor.is_priority ? ' ★ Utama' : ''}`;
            if (Number(item.mentor_id) === Number(mentor.id)) {
                opt.selected = true;
            }
            mentorSelect.appendChild(opt);
        });

        const emptyHint = document.getElementById('editMentorEmptyHint');
        emptyHint.style.display = item.mentors.length === 0 ? 'block' : 'none';

        document.getElementById('editAttendanceModal').classList.add('active');
    }

    function closeEditAttendanceModal() {
        document.getElementById('editAttendanceModal').classList.remove('active');
    }

    function submitEditAttendance(event) {
        event.preventDefault();

        const attendanceId = document.getElementById('editAttendanceId').value;
        const item = attendanceMap[attendanceId];
        if (!item) return;

        const saveBtn = document.getElementById('saveEditAttendanceBtn');
        saveBtn.disabled = true;

        const mentorVal = document.getElementById('editMentorId').value;
        const payload = {
            mentor_id: mentorVal === '' ? null : Number(mentorVal),
            meeting_date: document.getElementById('editMeetingDate').value,
            start_time: document.getElementById('editStartTime').value || null,
            end_time: document.getElementById('editEndTime').value || null
        };

        fetch(item.update_url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            saveBtn.disabled = false;
            if (data.status === 'success') {
                closeEditAttendanceModal();
                showToast(data.message || 'Jadwal absensi berhasil diperbarui.');
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(extractErrorMessage(data, 'Gagal memperbarui jadwal absensi.'), 'error');
            }
        })
        .catch(() => {
            saveBtn.disabled = false;
            showToast('Terjadi kesalahan saat memperbarui jadwal absensi.', 'error');
        });
    }

    function deleteAttendance(attendanceId) {
        const item = attendanceMap[attendanceId];
        if (!item) return;

        const confirmText = item.is_submitted
            ? `Hapus jadwal absensi untuk "${item.classroom_name}"? Data absensi beserta file screenshot/materi yang sudah diupload akan ikut terhapus permanen.`
            : `Hapus jadwal absensi hari ini untuk "${item.classroom_name}"?`;

        customConfirm(confirmText, function() {
            fetch(item.delete_url, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message || 'Jadwal absensi berhasil dihapus.');
                    setTimeout(() => location.reload(), 400);
                } else {
                    showToast(extractErrorMessage(data, 'Gagal menghapus jadwal absensi.'), 'error');
                }
            })
            .catch(() => showToast('Terjadi kesalahan saat menghapus jadwal absensi.', 'error'));
        });
    }

    // Tutup modal jika klik di luar kotak modal
    document.getElementById('editAttendanceModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeEditAttendanceModal();
        }
    });
</script>
@endpush
