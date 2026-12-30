@extends('layouts.admin')

@section('title', 'Detail Classroom - ' . $classroom->name)
@section('header_title', 'Detail Classroom')

@section('content')
<div style="max-width: 1200px; margin: 0 auto;">
    <div style="margin-bottom: 20px;">
        <a href="{{ route('admin-sesi.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
        </a>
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

    <!-- Ringkasan Classroom -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px;">
            <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $classroom->name }}</h2>
            @if($isPriorityMentor)
                <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); padding: 5px 12px; font-weight: 600;">
                    <i class="fas fa-star"></i> Anda adalah Mentor Utama
                </span>
            @endif
        </div>
        <p style="color: var(--text-secondary); font-size: 0.92rem; margin: 0 0 14px;">
            {{ $classroom->description ?: 'Tidak ada deskripsi.' }}
        </p>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <span class="badge" style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; padding: 5px 12px; font-weight: 600;">
                {{ number_format($totalMentorsCount) }} Mentor
            </span>
            <span class="badge" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; padding: 5px 12px; font-weight: 600;">
                {{ number_format($totalStudentsCount) }} Siswa
            </span>
        </div>
    </div>

    <!-- Section Jadwal & Absensi Pertemuan -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">
                    Jadwal & Absensi Pertemuan ({{ number_format($totalAttendancesCount) }})
                </h3>
                <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">Isi absensi untuk pertemuan yang ditugaskan kepada Anda.</p>
            </div>

            <form method="GET" action="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin: 0;">
                @if(request('student_search'))
                    <input type="hidden" name="student_search" value="{{ request('student_search') }}">
                @endif
                @if(request('student_page'))
                    <input type="hidden" name="student_page" value="{{ request('student_page') }}">
                @endif
                @if(request('mentor_page'))
                    <input type="hidden" name="mentor_page" value="{{ request('mentor_page') }}">
                @endif
                <select name="attendance_status" class="form-input" style="width: 150px; padding: 8px 12px; font-size: 0.85rem; margin-bottom: 0;" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="pending" {{ request('attendance_status') === 'pending' ? 'selected' : '' }}>Belum Absen</option>
                    <option value="submitted" {{ request('attendance_status') === 'submitted' ? 'selected' : '' }}>Sudah Absen</option>
                </select>
                <select name="attendance_per_page" class="form-input" style="width: 125px; padding: 8px 12px; font-size: 0.85rem; margin-bottom: 0;" onchange="this.form.submit()">
                    @foreach([5, 10, 15, 25] as $size)
                        <option value="{{ $size }}" {{ (int) $attendancePerPage === $size ? 'selected' : '' }}>{{ $size }} / hal</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 55px;">NO</th>
                        <th>TANGGAL PERTEMUAN</th>
                        <th>MENTOR BERTUGAS</th>
                        <th>STATUS</th>
                        <th>BUKTI & MATERI</th>
                        <th style="width: 150px; text-align: center;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attendances as $attendance)
                    <tr>
                        <td style="color: var(--text-secondary);">{{ $attendances->firstItem() + $loop->index }}</td>
                        <td style="font-weight: 600; white-space: nowrap;">
                            {{ $attendance->meeting_date->translatedFormat('l, d M Y') }}
                        </td>
                        <td>
                            {{ $attendance->mentor->name ?? '-' }}
                            @if((int) $attendance->mentor_id === (int) auth()->id())
                                <span class="badge" style="margin-left: 6px; font-size: 0.72rem;">Anda</span>
                            @endif
                        </td>
                        <td>
                            @if($attendance->isSubmitted())
                                <span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; font-weight: 600;">
                                    <i class="fas fa-check-circle"></i> Sudah Absen
                                </span>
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
                        <td style="text-align: center;">
                            @if(! $attendance->isSubmitted() && (int) $attendance->mentor_id === (int) auth()->id())
                                <a href="{{ route('admin-sesi.classrooms.attendances.form', [$classroom->id, $attendance->id]) }}" class="btn-primary" style="background: #f59e0b; padding: 7px 14px; font-size: 0.82rem; text-decoration: none;">
                                    <i class="fas fa-clipboard-check"></i> Isi Absensi
                                </a>
                            @elseif($attendance->isSubmitted())
                                <span style="color: #059669; font-size: 0.82rem; font-weight: 600;">Selesai</span>
                            @else
                                <span style="color: var(--text-secondary); font-size: 0.82rem;">-</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 28px; color: var(--text-secondary);">
                            {{ request('attendance_status') ? 'Tidak ada data absensi dengan status tersebut.' : 'Belum ada jadwal absensi pada classroom ini.' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($attendances->total() > 0)
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 16px;">
                <span style="font-size: 0.84rem; color: var(--text-secondary);">
                    Menampilkan {{ $attendances->firstItem() }}–{{ $attendances->lastItem() }} dari {{ number_format($attendances->total()) }} pertemuan
                </span>
                <div class="classroom-pagination">
                    {{ $attendances->links() }}
                </div>
            </div>
        @endif
    </div>

    <!-- Daftar Mentor -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 16px;">Daftar Mentor ({{ number_format($totalMentorsCount) }})</h3>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>NAMA MENTOR</th>
                        <th>EMAIL</th>
                        <th>STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($mentors as $mentor)
                    <tr>
                        <td style="font-weight: 600;">
                            {{ $mentor->name }}
                            @if($mentor->id === auth()->id())
                                <span class="badge" style="margin-left: 6px; font-size: 0.72rem;">Anda</span>
                            @endif
                        </td>
                        <td>{{ $mentor->email }}</td>
                        <td>
                            @if($mentor->pivot->is_priority)
                                <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; font-weight: 600;">
                                    <i class="fas fa-star"></i> Mentor Utama
                                </span>
                            @else
                                <span class="badge" style="background: rgba(100, 116, 139, 0.12); color: #475569;">Mentor Pendamping</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 28px; color: var(--text-secondary);">Belum ada mentor.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($mentors->hasPages())
            <div class="classroom-pagination" style="margin-top: 16px; display: flex; justify-content: center;">{{ $mentors->links() }}</div>
        @endif
    </div>

    <!-- Daftar Siswa (Paginated 15/halaman + Debounced Search) -->
    <div class="glass animate-fade-in" style="padding: 28px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Daftar Siswa ({{ number_format($totalStudentsCount) }})</h3>
            <form id="mentorStudentSearchForm" method="GET" action="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <input type="text"
                       id="mentorStudentSearchInput"
                       name="student_search"
                       class="form-input"
                       placeholder="Cari siswa (nama/email/HP)..."
                       value="{{ request('student_search') }}"
                       style="padding: 9px 14px; width: 240px; margin-bottom: 0;">
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('student_search'))
                    <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 14px;">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">NO</th>
                        <th>NAMA SISWA</th>
                        <th>EMAIL</th>
                        <th>WHATSAPP</th>
                        <th>JENJANG</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($students as $student)
                    <tr>
                        <td style="color: var(--text-secondary);">{{ $students->firstItem() + $loop->index }}</td>
                        <td style="font-weight: 600;">{{ $student->name }}</td>
                        <td>{{ $student->email }}</td>
                        <td>{{ $student->phone ?? '-' }}</td>
                        <td>{{ $student->jenjang ? strtoupper($student->jenjang) : '-' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 32px; color: var(--text-secondary);">
                            {{ request('student_search') ? 'Tidak ada siswa yang cocok dengan pencarian.' : 'Belum ada siswa di classroom ini.' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($students->total() > 0)
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 16px;">
                <span style="font-size: 0.84rem; color: var(--text-secondary);">
                    Menampilkan {{ $students->firstItem() }}–{{ $students->lastItem() }} dari {{ number_format($students->total()) }} siswa
                </span>
                <div class="classroom-pagination">{{ $students->links() }}</div>
            </div>
        @endif
    </div>
</div>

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
    (function() {
        let timer = null;
        const input = document.getElementById('mentorStudentSearchInput');
        if (!input) return;
        input.addEventListener('input', function() {
            clearTimeout(timer);
            timer = setTimeout(() => {
                document.getElementById('mentorStudentSearchForm').submit();
            }, 400);
        });
    })();
</script>
@endpush
