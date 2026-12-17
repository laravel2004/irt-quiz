@extends('layouts.admin')

@section('title', 'Presensi Mentor - ' . $mentor->name)
@section('header_title', 'Riwayat Presensi Mentor')

@section('content')
<div style="margin-bottom: 20px;">
    <a href="{{ route('admin.participants.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Manajemen Peserta
    </a>
</div>

@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <ul style="margin: 0; padding-left: 18px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<!-- Info Profil Mentor & Ringkasan Statistik -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 6px;">
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $mentor->name }}</h2>
                <span class="badge" style="background: rgba(139, 92, 246, 0.12); color: #7c3aed; font-weight: 600;">
                    Admin Sesi
                </span>
            </div>
            <div style="color: var(--text-secondary); font-size: 0.9rem; display: flex; gap: 16px; flex-wrap: wrap;">
                <span><i class="fas fa-envelope" style="margin-right: 5px;"></i>{{ $mentor->email }}</span>
                @if($mentor->phone)
                    <span><i class="fas fa-phone" style="margin-right: 5px;"></i>{{ $mentor->phone }}</span>
                @endif
            </div>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px;">
        <div style="padding: 16px 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
            <div style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 4px;">Total Pertemuan</div>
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

<!-- Filter & Daftar Presensi di Semua Classroom -->
@php
    $activeExportFilters = array_filter(
        request()->only(['start_date', 'end_date', 'classroom_id', 'status']),
        fn ($value) => filled($value)
    );
@endphp
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 20px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Daftar Presensi di Semua Classroom</h3>
            <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">
                Diurutkan mulai dari tanggal pertemuan terbaru. Gunakan filter tanggal untuk menyaring periode tertentu.
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('admin.participants.attendances.export', array_merge(['id' => $mentor->id, 'format' => 'xlsx'], $activeExportFilters)) }}"
               class="btn-primary"
               style="background: #059669; color: #ffffff; text-decoration: none; padding: 9px 14px; font-size: 0.85rem;">
                <i class="fas fa-file-excel"></i> Export Excel
            </a>
            <a href="{{ route('admin.participants.attendances.export', array_merge(['id' => $mentor->id, 'format' => 'csv'], $activeExportFilters)) }}"
               class="btn-primary"
               style="background: #ffffff; color: #0f766e; border: 1px solid #0f766e; text-decoration: none; padding: 9px 14px; font-size: 0.85rem;">
                <i class="fas fa-file-csv"></i> Export CSV
            </a>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.participants.attendances', $mentor->id) }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; align-items: end; padding: 16px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 24px;">
        <div>
            <label for="start_date" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Tanggal Mulai (Start Date)</label>
            <input type="date" id="start_date" name="start_date" class="form-input" value="{{ request('start_date') }}" style="margin-bottom: 0; padding: 9px 12px;">
        </div>
        <div>
            <label for="end_date" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Tanggal Akhir (End Date)</label>
            <input type="date" id="end_date" name="end_date" class="form-input" value="{{ request('end_date') }}" style="margin-bottom: 0; padding: 9px 12px;">
        </div>
        <div>
            <label for="classroom_id" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Classroom</label>
            <select id="classroom_id" name="classroom_id" class="form-input" style="margin-bottom: 0; padding: 9px 12px;">
                <option value="">Semua Classroom</option>
                @foreach($classrooms as $cls)
                    <option value="{{ $cls->id }}" {{ (string) request('classroom_id') === (string) $cls->id ? 'selected' : '' }}>
                        {{ $cls->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status" style="display: block; font-size: 0.8rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px;">Status</label>
            <select id="status" name="status" class="form-input" style="margin-bottom: 0; padding: 9px 12px;">
                <option value="">Semua Status</option>
                <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Sudah Absen</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Belum Absen</option>
            </select>
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn-primary" style="padding: 10px 18px; flex: 1;">
                <i class="fas fa-filter"></i> Filter
            </button>
            @if(request()->hasAny(['start_date', 'end_date', 'classroom_id', 'status']))
                <a href="{{ route('admin.participants.attendances', $mentor->id) }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">
                    Reset
                </a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 55px;">NO</th>
                    <th>TANGGAL PERTEMUAN</th>
                    <th>CLASSROOM</th>
                    <th>STATUS</th>
                    <th>BUKTI & MATERI</th>
                    <th style="width: 140px; text-align: center;">AKSI</th>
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
                        @if($attendance->classroom)
                            <a href="{{ route('admin.classrooms.schedule.edit', $attendance->classroom->id) }}" style="font-weight: 600; color: var(--accent); text-decoration: none;">
                                {{ $attendance->classroom->name }}
                            </a>
                        @else
                            <span style="color: var(--text-secondary);">-</span>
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
                    <td style="text-align: center;">
                        @if($attendance->classroom)
                            @if($attendance->isSubmitted())
                                <a href="{{ route('admin.classrooms.attendances.edit', [$attendance->classroom_id, $attendance->id]) }}" class="btn-primary" style="padding: 6px 12px; font-size: 0.8rem; text-decoration: none;">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                            @else
                                <a href="{{ route('admin.classrooms.schedule.edit', $attendance->classroom_id) }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 6px 12px; font-size: 0.8rem; text-decoration: none;">
                                    <i class="fas fa-calendar-alt"></i> Jadwal
                                </a>
                            @endif
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                        Tidak ada data presensi yang ditemukan untuk mentor ini.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($attendances->total() > 0)
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 20px;">
            <span style="font-size: 0.84rem; color: var(--text-secondary);">
                Menampilkan {{ $attendances->firstItem() }}–{{ $attendances->lastItem() }} dari {{ number_format($attendances->total()) }} presensi
            </span>
            <div class="classroom-pagination">
                {{ $attendances->links() }}
            </div>
        </div>
    @endif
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
