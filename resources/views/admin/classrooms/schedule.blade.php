@extends('layouts.admin')

@section('title', 'Setting Jadwal - ' . $classroom->name)
@section('header_title', 'Setting Jadwal & Absensi Mentor')

@section('content')
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Detail Classroom
    </a>

    @if($schedule)
        <form action="{{ route('admin.classrooms.schedule.generate-today', $classroom->id) }}" method="POST" style="margin: 0;">
            @csrf
            <button type="submit" class="btn-primary" style="background: #10b981; padding: 10px 16px;">
                <i class="fas fa-bolt"></i> Generate Absensi Hari Ini
            </button>
        </form>
    @endif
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

@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <ul style="margin: 0; padding-left: 18px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<!-- Card 1: Form Master Jadwal -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 4px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Master Jadwal — {{ $classroom->name }}</h3>
        @if($classroom->total_meetings !== null)
            <span class="badge" style="padding: 6px 12px; font-weight: 600; {{ $classroom->total_meetings > 0 ? 'background: rgba(13, 148, 136, 0.12); color: #0f766e;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                <i class="fas fa-calendar-alt" style="margin-right: 5px;"></i>Sisa Kuota: {{ number_format($classroom->total_meetings) }} Pertemuan
            </span>
        @endif
    </div>
    <p style="color: var(--text-secondary); font-size: 0.9rem; margin-bottom: 24px;">
        Sistem akan men-generate transaksi absensi otomatis setiap hari pukul <strong>00:00 WIB</strong> hanya untuk hari yang dicentang aktif, dengan mentor bertugas sesuai pilihan pada masing-masing hari.
    </p>

    <form action="{{ route('admin.classrooms.schedule.update', $classroom->id) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label style="margin-bottom: 8px; display: block;">
                Jam Pertemuan (WIB) <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span>
            </label>
            <div class="schedule-time-grid" style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px;">
                <div>
                    <label for="scheduleStartTime" style="font-size: 0.84rem; color: var(--text-secondary); margin-bottom: 4px;">Jam Mulai</label>
                    <input type="time"
                           id="scheduleStartTime"
                           name="start_time"
                           class="form-input"
                           value="{{ old('start_time', $schedule?->formattedStartTime() ?? '') }}"
                           style="margin-bottom: 0;">
                    @error('start_time')
                        <small style="color: #ef4444; display: block; margin-top: 4px;">{{ $message }}</small>
                    @enderror
                </div>
                <div>
                    <label for="scheduleEndTime" style="font-size: 0.84rem; color: var(--text-secondary); margin-bottom: 4px;">Jam Selesai</label>
                    <input type="time"
                           id="scheduleEndTime"
                           name="end_time"
                           class="form-input"
                           value="{{ old('end_time', $schedule?->formattedEndTime() ?? '') }}"
                           style="margin-bottom: 0;">
                    @error('end_time')
                        <small style="color: #ef4444; display: block; margin-top: 4px;">{{ $message }}</small>
                    @enderror
                </div>
            </div>
            <small style="color: var(--text-secondary); display: block; margin-top: 6px; font-size: 0.8rem;">
                <i class="fas fa-clock" style="margin-right: 4px;"></i>
                Perubahan jam di halaman ini otomatis tersinkronisasi dengan form Edit Classroom.
            </small>
        </div>

        <div class="form-group">
            <label style="margin-bottom: 4px; display: block;">Hari Pertemuan Aktif &amp; Mentor Bertugas</label>
            <small style="color: var(--text-secondary); display: block; margin-bottom: 12px; font-size: 0.82rem;">
                Centang hari pertemuan yang aktif. Dropdown pemilihan mentor hanya muncul pada hari yang dicentang.
            </small>

            @if($classroom->mentors->isEmpty())
                <div style="padding: 12px 14px; border-radius: 10px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3); color: #b45309; font-size: 0.85rem; margin-bottom: 14px;">
                    <i class="fas fa-info-circle" style="margin-right: 6px;"></i>
                    Belum ada mentor yang terdaftar pada classroom ini. Tambahkan mentor terlebih dahulu di halaman <strong>Detail Classroom</strong>.
                </div>
            @endif

            @php
                $dayColumnMap = \App\Models\ClassroomSchedule::DAY_COLUMN_MAP;
                $dayLabels = \App\Models\ClassroomSchedule::DAY_LABELS;
            @endphp

            <div class="schedule-days-list">
                @foreach($dayColumnMap as $dayOfWeek => $column)
                    @php
                        $label = $dayLabels[$column];
                        $isChecked = filter_var(old($column, $schedule?->{$column} ?? false), FILTER_VALIDATE_BOOLEAN);
                        $savedDayMentorId = $dayMentorsMap[$dayOfWeek] ?? null;
                        $fallbackDayMentorId = $isChecked ? ($savedDayMentorId ?? $defaultMentorId) : null;
                        $selectedMentorId = old("day_mentors.{$dayOfWeek}", $fallbackDayMentorId);
                    @endphp

                    <div class="schedule-day-item">
                        <div class="schedule-day-row {{ $isChecked ? 'is-active' : '' }}" data-day-row="{{ $dayOfWeek }}">
                            <label class="schedule-day-toggle" for="day-checkbox-{{ $dayOfWeek }}">
                                <input type="hidden" name="{{ $column }}" value="0">
                                <input type="checkbox"
                                       id="day-checkbox-{{ $dayOfWeek }}"
                                       class="schedule-day-checkbox"
                                       name="{{ $column }}"
                                       value="1"
                                       data-day="{{ $dayOfWeek }}"
                                       {{ $isChecked ? 'checked' : '' }}>
                                <span class="schedule-day-label">{{ $label }}</span>
                            </label>

                            <div id="day-mentor-wrap-{{ $dayOfWeek }}"
                                 class="schedule-day-mentor-wrap"
                                 style="display: {{ $isChecked ? 'flex' : 'none' }};">
                                @if($classroom->mentors->isNotEmpty())
                                    <label for="day-mentor-select-{{ $dayOfWeek }}" class="schedule-day-mentor-label">
                                        Mentor:
                                    </label>
                                    <select id="day-mentor-select-{{ $dayOfWeek }}"
                                            name="day_mentors[{{ $dayOfWeek }}]"
                                            class="form-input schedule-day-mentor-select"
                                            {{ $isChecked ? '' : 'disabled' }}>
                                        <option value="">-- Otomatis (Mentor Utama) --</option>
                                        @foreach($classroom->mentors as $mentor)
                                            <option value="{{ $mentor->id }}" {{ (string) $selectedMentorId === (string) $mentor->id ? 'selected' : '' }}>
                                                {{ $mentor->name }} ({{ $mentor->email }}){{ $mentor->pivot->is_priority ? ' ★ Mentor Utama' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <span style="font-size: 0.82rem; color: #b45309;">
                                        <i class="fas fa-user-slash" style="margin-right: 4px;"></i>Belum ada mentor terdaftar
                                    </span>
                                @endif
                            </div>
                        </div>

                        @error("day_mentors.{$dayOfWeek}")
                            <small style="color: #ef4444; display: block; margin-top: 4px; padding-left: 4px;">{{ $message }}</small>
                        @enderror
                    </div>
                @endforeach
            </div>

            @error('day_mentors')
                <small style="color: #ef4444; display: block; margin-top: 6px;">{{ $message }}</small>
            @enderror
        </div>

        <div style="display: flex; justify-content: flex-end; margin-top: 24px;">
            <button type="submit" class="btn-primary">
                <i class="fas fa-save"></i> Simpan Jadwal
            </button>
        </div>
    </form>
</div>

<!-- Card 2: Daftar Transaksi Absensi Pertemuan & Ganti Mentor -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Riwayat Transaksi Absensi</h3>
            <p style="color: var(--text-secondary); font-size: 0.88rem;">
                Mentor dapat diganti oleh Superadmin selama status masih <strong>Belum Absen</strong>. Setelah mentor submit absensi, mentor otomatis terkunci.
            </p>
        </div>

        <form method="GET" action="{{ route('admin.classrooms.schedule.edit', $classroom->id) }}" style="margin: 0;">
            <select name="status" class="form-input" style="width: 170px; margin-bottom: 0;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Belum Absen</option>
                <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Sudah Absen</option>
            </select>
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>TANGGAL PERTEMUAN</th>
                    <th>MENTOR BERTUGAS</th>
                    <th>STATUS</th>
                    <th>BUKTI & MATERI</th>
                    <th style="width: 260px;">AKSI / GANTI MENTOR</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendances as $attendance)
                <tr>
                    <td style="font-weight: 600; white-space: nowrap;">
                        {{ $attendance->meeting_date->translatedFormat('l, d M Y') }}
                        @if($attendance->effectiveTimeRange())
                            <div style="font-size: 0.78rem; color: #0f766e; font-weight: 600; margin-top: 3px;">
                                <i class="fas fa-clock" style="margin-right: 4px;"></i>{{ $attendance->effectiveTimeRange() }}
                            </div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ $attendance->mentor->name ?? '-' }}</div>
                        @if($attendance->mentor)
                            <div style="font-size: 0.78rem; color: var(--text-secondary);">{{ $attendance->mentor->email }}</div>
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
                                    <a href="{{ asset('storage/' . $attendance->screenshoot_zoom) }}" target="_blank" class="badge" style="background: #eff6ff; color: #1d4ed8; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-image"></i> Screenshot Zoom
                                    </a>
                                @endif
                                @if($attendance->file_materi)
                                    <a href="{{ asset('storage/' . $attendance->file_materi) }}" target="_blank" class="badge" style="background: #f0fdf4; color: #15803d; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-file-download"></i> File Materi
                                    </a>
                                @endif
                                @if($attendance->link_materi)
                                    <a href="{{ $attendance->link_materi }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #f5f3ff; color: #6d28d9; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-link"></i> Link Materi
                                    </a>
                                @endif
                                @if($attendance->link_record_zoom)
                                    <a href="{{ $attendance->link_record_zoom }}" target="_blank" rel="noopener noreferrer" class="badge" style="background: #fef2f2; color: #b91c1c; text-decoration: none; padding: 5px 10px;">
                                        <i class="fas fa-video"></i> Record Zoom
                                    </a>
                                @endif
                            </div>
                        @else
                            <span style="color: var(--text-secondary); font-size: 0.84rem;">-</span>
                        @endif
                    </td>
                    <td>
                        @if($attendance->isSubmitted())
                            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <span class="badge" style="background: #f1f5f9; color: #64748b; padding: 6px 10px;" title="Mentor tidak dapat diganti setelah absensi disubmit">
                                    <i class="fas fa-lock"></i> Mentor Terkunci
                                </span>
                                <a href="{{ route('admin.classrooms.attendances.edit', [$classroom->id, $attendance->id]) }}" class="btn-primary" style="padding: 6px 12px; font-size: 0.8rem; text-decoration: none;">
                                    <i class="fas fa-edit"></i> Edit Absensi
                                </a>
                            </div>
                        @elseif($classroom->mentors->isEmpty())
                            <span style="font-size: 0.82rem; color: var(--text-secondary);">Belum ada mentor di kelas</span>
                        @else
                            <div style="display: flex; gap: 6px; align-items: center;">
                                <select id="mentor-select-{{ $attendance->id }}" class="form-input" style="padding: 6px 10px; font-size: 0.82rem; margin-bottom: 0;">
                                    @foreach($classroom->mentors as $mentor)
                                        <option value="{{ $mentor->id }}" {{ (int) $attendance->mentor_id === (int) $mentor->id ? 'selected' : '' }}>
                                            {{ $mentor->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <button type="button" onclick="updateAttendanceMentor({{ $attendance->id }})" class="btn-primary" style="padding: 7px 12px; font-size: 0.8rem; flex-shrink: 0;">
                                    Simpan
                                </button>
                            </div>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                        Belum ada data transaksi absensi pada classroom ini.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($attendances->hasPages())
        <div class="classroom-pagination" style="margin-top: 20px; display: flex; justify-content: center;">
            {{ $attendances->links() }}
        </div>
    @endif
</div>

<style>
    .schedule-days-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .schedule-day-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        padding: 12px 16px;
        border-radius: 10px;
        border: 1px solid var(--glass-border);
        background: #f8fafc;
        min-height: 58px;
        transition: border-color 0.2s ease, background-color 0.2s ease;
    }
    .schedule-day-row.is-active {
        border-color: rgba(37, 99, 235, 0.35);
        background: #eff6ff;
    }
    .schedule-day-toggle {
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        margin-bottom: 0;
        flex-shrink: 0;
        min-width: 130px;
    }
    .schedule-day-checkbox {
        width: 18px;
        height: 18px;
        cursor: pointer;
        flex-shrink: 0;
    }
    .schedule-day-label {
        font-weight: 600;
        color: var(--text-primary);
    }
    .schedule-day-mentor-wrap {
        align-items: center;
        gap: 10px;
        flex: 1;
        max-width: 460px;
        justify-content: flex-end;
    }
    .schedule-day-mentor-label {
        font-size: 0.84rem;
        font-weight: 600;
        color: var(--text-secondary);
        margin-bottom: 0;
        white-space: nowrap;
    }
    .schedule-day-mentor-select {
        margin-bottom: 0;
        padding: 8px 12px;
        font-size: 0.88rem;
        background: #ffffff;
    }
    .classroom-pagination .pagination { display: flex !important; gap: 6px !important; list-style: none !important; padding: 0 !important; margin: 0 !important; align-items: center !important; justify-content: center !important; flex-wrap: wrap !important; }
    .classroom-pagination .page-item .page-link { min-width: 36px !important; height: 36px !important; padding: 0 10px !important; display: flex !important; align-items: center !important; justify-content: center !important; background: #f8fafc !important; border: 1px solid var(--glass-border) !important; border-radius: 10px !important; color: var(--text-secondary) !important; text-decoration: none !important; font-weight: 600 !important; font-size: 0.85rem !important; }
    .classroom-pagination .page-item.active .page-link { background: var(--accent) !important; border-color: var(--accent) !important; color: #ffffff !important; }
    .classroom-pagination .page-item.disabled .page-link { opacity: 0.4 !important; cursor: not-allowed !important; }
    .classroom-pagination nav > div:first-child { display: none !important; }
    .classroom-pagination nav > div:last-child { display: flex !important; justify-content: center !important; width: 100% !important; }
    @media (max-width: 640px) {
        .schedule-time-grid {
            grid-template-columns: 1fr !important;
        }
        .schedule-day-row {
            flex-direction: column;
            align-items: stretch;
            gap: 10px;
        }
        .schedule-day-mentor-wrap {
            max-width: 100%;
            justify-content: flex-start;
        }
    }
</style>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const classroomId = {{ $classroom->id }};
    const defaultMentorId = @json($defaultMentorId ? (string) $defaultMentorId : '');

    function syncDayMentorRow(checkbox, isUserInteraction = false) {
        const day = checkbox.dataset.day;
        const row = checkbox.closest('.schedule-day-row');
        const wrap = document.getElementById(`day-mentor-wrap-${day}`);
        const select = document.getElementById(`day-mentor-select-${day}`);
        const isChecked = checkbox.checked;

        if (row) {
            row.classList.toggle('is-active', isChecked);
        }

        if (wrap) {
            wrap.style.display = isChecked ? 'flex' : 'none';
        }

        if (select) {
            select.disabled = !isChecked;

            // Saat user baru mencentang hari dan dropdown belum punya nilai, otomatis pilih default/Mentor Utama jika ada
            if (isChecked && isUserInteraction && !select.value && defaultMentorId) {
                const hasDefaultOption = Array.from(select.options).some(opt => opt.value === defaultMentorId);
                if (hasDefaultOption) {
                    select.value = defaultMentorId;
                }
            }
        }
    }

    document.querySelectorAll('.schedule-day-checkbox').forEach(checkbox => {
        syncDayMentorRow(checkbox, false);
        checkbox.addEventListener('change', () => syncDayMentorRow(checkbox, true));
    });

    function updateAttendanceMentor(attendanceId) {
        const selectEl = document.getElementById(`mentor-select-${attendanceId}`);
        if (!selectEl) return;

        fetch(`/admin/classrooms/${classroomId}/attendances/${attendanceId}/mentor`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ mentor_id: Number(selectEl.value) })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message || 'Mentor berhasil diganti.');
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal mengganti mentor.', 'error');
            }
        })
        .catch(() => showToast('Terjadi kesalahan saat mengganti mentor.', 'error'));
    }
</script>
@endpush
