@extends('layouts.app')

@section('title', 'Detail Classroom - ' . $classroom->name)

@section('content')
<div class="container" style="padding: 40px 20px; max-width: 1200px; margin: 0 auto;">
    <div style="margin-bottom: 24px;">
        <a href="{{ route('participant.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: #0f172a; border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
        </a>
    </div>

    <!-- Info Classroom -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 8px;">
            <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $classroom->name }}</h2>
        </div>
        <p style="color: var(--text-secondary); margin: 0 0 16px; line-height: 1.6;">
            {{ $classroom->description ?: 'Tidak ada deskripsi kelas.' }}
        </p>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <span class="badge" style="background: #f3e8ff; color: #6d28d9; padding: 6px 12px;">
                <i class="fas fa-chalkboard-teacher" style="margin-right: 5px;"></i>{{ number_format($totalMentorsCount) }} Mentor
            </span>
            <span class="badge" style="background: #dcfce7; color: #166534; padding: 6px 12px;">
                <i class="fas fa-history" style="margin-right: 5px;"></i>{{ number_format($totalActivitiesCount) }} Aktivitas
            </span>
            <span class="badge" style="background: #dbeafe; color: #1d4ed8; padding: 6px 12px;">
                <i class="fas fa-user-graduate" style="margin-right: 5px;"></i>{{ number_format($totalStudentsCount) }} Siswa
            </span>
        </div>
    </div>

    <!-- Daftar Mentor (di atas Aktivitas Kelas) -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin: 0 0 16px;">Mentor Pembimbing ({{ number_format($totalMentorsCount) }})</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px;">
            @forelse($mentors as $mentor)
                <div style="padding: 16px; border-radius: 14px; background: #f8fafc; border: 1px solid {{ $mentor->pivot->is_priority ? '#fde68a' : '#e2e8f0' }};">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px;">
                        <strong style="color: #0f172a;">{{ $mentor->name }}</strong>
                        @if($mentor->pivot->is_priority)
                            <span class="badge" style="background: #fef3c7; color: #92400e; font-size: 0.72rem;">
                                <i class="fas fa-star"></i> Utama
                            </span>
                        @endif
                    </div>
                    <div style="font-size: 0.84rem; color: var(--text-secondary);">{{ $mentor->email }}</div>
                </div>
            @empty
                <p style="color: var(--text-secondary); margin: 0;">Belum ada mentor di classroom ini.</p>
            @endforelse
        </div>
    </div>

    <!-- Aktivitas Kelas (List Activity dari Absensi Mentor yang Sudah Diupload) -->
    <div class="glass animate-fade-in" style="padding: 28px;">
        <div style="margin-bottom: 18px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin: 0 0 4px;">
                Aktivitas Kelas ({{ number_format($totalActivitiesCount) }})
            </h3>
            <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0;">
                Klik pertemuan di bawah ini untuk mengakses materi pembelajaran dan link rekaman Zoom meeting.
            </p>
        </div>

        <div style="display: flex; flex-direction: column; gap: 12px;">
            @forelse($activities as $activity)
                @php
                    $hasMateri = ! empty($activity->file_materi) || ! empty($activity->link_materi);
                    $hasZoomRecord = ! empty($activity->link_record_zoom);
                @endphp
                <a href="{{ route('participant.classrooms.activities.show', [$classroom->id, $activity->id]) }}"
                   class="card-hover"
                   style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; padding: 18px 20px; border-radius: 16px; background: #f8fafc; border: 1px solid #e2e8f0; text-decoration: none; color: inherit; transition: all 0.2s ease;">
                    <div style="display: flex; align-items: center; gap: 14px; min-width: 0; flex: 1;">
                        <div style="width: 46px; height: 46px; border-radius: 12px; background: rgba(37, 99, 235, 0.1); color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; flex-shrink: 0;">
                            <i class="fas fa-book-reader"></i>
                        </div>
                        <div style="min-width: 0;">
                            <div style="font-weight: 700; font-size: 1rem; color: #0f172a; margin-bottom: 4px;">
                                Pertemuan — {{ $activity->meeting_date->translatedFormat('l, d M Y') }}
                            </div>
                            <div style="font-size: 0.85rem; color: var(--text-secondary); display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                <span>
                                    <i class="fas fa-user-tie" style="margin-right: 4px; color: #7c3aed;"></i>
                                    Mentor: <strong>{{ $activity->mentor->name ?? '-' }}</strong>
                                </span>
                                @if($hasMateri)
                                    <span class="badge" style="background: #dcfce7; color: #166534; font-size: 0.72rem; padding: 3px 8px;">
                                        <i class="fas fa-file-alt" style="margin-right: 3px;"></i> Materi
                                    </span>
                                @endif
                                @if($hasZoomRecord)
                                    <span class="badge" style="background: #dbeafe; color: #1d4ed8; font-size: 0.72rem; padding: 3px 8px;">
                                        <i class="fas fa-video" style="margin-right: 3px;"></i> Rekaman Zoom
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <span style="color: #2563eb; font-weight: 600; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;">
                        Buka Aktivitas <i class="fas fa-arrow-right"></i>
                    </span>
                </a>
            @empty
                <div style="padding: 36px 20px; text-align: center; background: #f8fafc; border-radius: 14px; border: 1px dashed #cbd5e1; color: var(--text-secondary);">
                    <i class="fas fa-folder-open" style="font-size: 2.2rem; opacity: 0.35; margin-bottom: 10px; display: block;"></i>
                    <p style="margin: 0; font-size: 0.92rem;">Belum ada aktivitas pertemuan yang tersedia pada classroom ini.</p>
                </div>
            @endforelse
        </div>

        @if($activities->total() > 0)
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 16px;">
                <span style="font-size: 0.84rem; color: var(--text-secondary);">
                    Menampilkan {{ $activities->firstItem() }}–{{ $activities->lastItem() }} dari {{ number_format($activities->total()) }} aktivitas
                </span>
                <div class="classroom-pagination">{{ $activities->links() }}</div>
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
