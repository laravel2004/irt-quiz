@extends('layouts.app')

@section('title', 'Classroom Saya')

@section('content')
<div class="container" style="padding: 40px 20px; max-width: 1200px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px;">
        <a href="{{ route('participant.dashboard') }}" class="btn-primary" style="background: #ffffff; color: #0f172a; border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        <a href="{{ route('participant.exams.index') }}" class="btn-primary" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-file-alt"></i> Lihat Daftar Ujian
        </a>
    </div>

    <div class="glass animate-fade-in" style="padding: 32px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
            <div>
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0 0 4px;">Classroom Saya</h2>
                <p style="color: var(--text-secondary); margin: 0; font-size: 0.9rem;">Daftar kelas yang kamu ikuti.</p>
            </div>

            <form method="GET" action="{{ route('participant.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari nama classroom..." value="{{ request('search') }}" style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search'))
                    <a href="{{ route('participant.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 9px 14px; font-size: 0.85rem; text-decoration: none;">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="responsive-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
            @forelse($classrooms as $classroom)
            @php
                $visibleMentors = $classroom->mentors->take(3);
                $extraMentors = max(0, $classroom->mentors_count - $visibleMentors->count());
            @endphp
            <div class="glass card-hover" style="padding: 24px; border-radius: 16px; display: flex; flex-direction: column; justify-content: space-between; gap: 16px;">
                <div>
                    <div style="display: flex; justify-content: flex-end; align-items: center; margin-bottom: 12px;">
                        <span class="badge" style="background: #eff6ff; color: #1d4ed8; font-size: 0.75rem;">
                            <i class="fas fa-users" style="margin-right: 4px;"></i>{{ number_format($classroom->students_count) }} Siswa
                        </span>
                    </div>

                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.2rem; margin: 0 0 8px; color: #0f172a;">{{ $classroom->name }}</h4>
                    <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0 0 16px; line-height: 1.5;">
                        {{ \Illuminate\Support\Str::limit($classroom->description ?: 'Tidak ada deskripsi kelas.', 100) }}
                    </p>

                    <div style="background: #f8fafc; border-radius: 12px; padding: 12px;">
                        <div style="font-size: 0.76rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 8px; text-transform: uppercase;">Mentor Pembimbing</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                            @forelse($visibleMentors as $mentor)
                                @if($mentor->pivot->is_priority)
                                    <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.75rem;">
                                        <i class="fas fa-star" style="margin-right: 3px;"></i>{{ $mentor->name }} (Utama)
                                    </span>
                                @else
                                    <span class="badge" style="background: #f3e8ff; color: #6d28d9; font-size: 0.75rem;">
                                        {{ $mentor->name }}
                                    </span>
                                @endif
                            @empty
                                <span style="font-size: 0.82rem; color: var(--text-secondary);">Belum ada mentor</span>
                            @endforelse
                            @if($extraMentors > 0)
                                <span class="badge" style="background: #e2e8f0; color: #475569; font-size: 0.72rem;">+{{ $extraMentors }} lainnya</span>
                            @endif
                        </div>
                    </div>
                </div>

                <a href="{{ route('participant.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe; width: 100%; height: 42px; text-decoration: none; font-size: 0.9rem;">
                    Detail Classroom <i class="fas fa-arrow-right"></i>
                </a>
            </div>
            @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px; color: var(--text-secondary);">
                <i class="fas fa-chalkboard-teacher" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                <p>{{ request('search') ? 'Tidak ada classroom yang cocok dengan pencarian.' : 'Kamu belum terdaftar di classroom aktif manapun.' }}</p>
            </div>
            @endforelse
        </div>

        @if($classrooms->hasPages())
            <div class="classroom-pagination" style="margin-top: 24px; display: flex; justify-content: center;">
                {{ $classrooms->links() }}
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
