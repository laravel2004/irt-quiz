@extends('layouts.app')

@section('title', 'Aktivitas Pertemuan - ' . $classroom->name)

@section('content')
<div class="container" style="padding: 40px 20px; max-width: 1000px; margin: 0 auto;">
    <div style="margin-bottom: 24px;">
        <a href="{{ route('participant.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #ffffff; color: #0f172a; border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Detail Classroom
        </a>
    </div>

    <!-- Header Info Pertemuan -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
            <span class="badge" style="background: #f3e8ff; color: #6d28d9; padding: 5px 12px;">
                <i class="fas fa-chalkboard-teacher" style="margin-right: 5px;"></i>{{ $classroom->name }}
            </span>
        </div>
        <h2 style="font-family: 'Outfit', sans-serif; margin: 0 0 8px; color: #0f172a;">
            Aktivitas Pertemuan — {{ $activity->meeting_date->translatedFormat('l, d M Y') }}
        </h2>
        <p style="color: var(--text-secondary); margin: 0; font-size: 0.92rem;">
            <i class="fas fa-user-tie" style="margin-right: 6px; color: #7c3aed;"></i>
            Mentor Pengajar: <strong>{{ $activity->mentor->name ?? '-' }}</strong>
        </p>
    </div>

    <!-- 2 Kartu Akses Utama: Materi & Link Rekaman Zoom Meeting -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 20px;">
        <!-- Kartu 1: Materi Pembelajaran -->
        <div class="glass animate-fade-in" style="padding: 28px; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #dcfce7; background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%);">
            <div>
                <div style="width: 52px; height: 52px; border-radius: 14px; background: rgba(16, 185, 129, 0.14); color: #059669; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; margin-bottom: 16px;">
                    <i class="fas fa-file-alt"></i>
                </div>
                <h3 style="font-family: 'Outfit', sans-serif; font-size: 1.25rem; margin: 0 0 6px; color: #0f172a;">
                    Materi Pembelajaran
                </h3>
                <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                    Akses file materi atau tautan materi yang dibagikan mentor pada pertemuan ini.
                </p>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                @if($activity->file_materi)
                    <a href="{{ asset('storage/' . $activity->file_materi) }}"
                       target="_blank"
                       class="btn-primary"
                       style="background: #059669; width: 100%; text-decoration: none;">
                        <i class="fas fa-file-download"></i> Buka / Download File Materi
                    </a>
                @endif

                @if($activity->link_materi)
                    <a href="{{ $activity->link_materi }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn-primary"
                       style="background: #10b981; width: 100%; text-decoration: none;">
                        <i class="fas fa-external-link-alt"></i> Buka Link Materi
                    </a>
                @endif

                @if(! $activity->file_materi && ! $activity->link_materi)
                    <div style="padding: 12px 14px; border-radius: 10px; background: #f1f5f9; color: var(--text-secondary); font-size: 0.86rem; text-align: center;">
                        Materi belum tersedia untuk pertemuan ini.
                    </div>
                @endif
            </div>
        </div>

        <!-- Kartu 2: Link Rekaman Zoom Meeting -->
        <div class="glass animate-fade-in" style="padding: 28px; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #dbeafe; background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%);">
            <div>
                <div style="width: 52px; height: 52px; border-radius: 14px; background: rgba(37, 99, 235, 0.14); color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; margin-bottom: 16px;">
                    <i class="fas fa-video"></i>
                </div>
                <h3 style="font-family: 'Outfit', sans-serif; font-size: 1.25rem; margin: 0 0 6px; color: #0f172a;">
                    Rekaman Zoom Pertemuan
                </h3>
                <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                    Tonton kembali rekaman Zoom meeting pada pertemuan ini kapan saja.
                </p>
            </div>

            <div>
                @if($activity->link_record_zoom)
                    <a href="{{ $activity->link_record_zoom }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn-primary"
                       style="background: #2563eb; width: 100%; text-decoration: none;">
                        <i class="fas fa-play-circle"></i> Tonton Rekaman Pertemuan
                    </a>
                @else
                    <div style="padding: 12px 14px; border-radius: 10px; background: #f1f5f9; color: var(--text-secondary); font-size: 0.86rem; text-align: center;">
                        Rekaman Zoom belum tersedia untuk pertemuan ini.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
