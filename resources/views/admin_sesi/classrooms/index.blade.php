@extends('layouts.admin')

@section('title', 'Classroom Saya - Admin Sesi')
@section('header_title', 'Daftar Classroom')

@section('content')
<div style="max-width: 1200px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <a href="{{ route('admin-sesi.dashboard') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        <a href="{{ route('admin.sessions.index') }}" class="btn-primary" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-calendar-alt"></i> Lihat Daftar Ujian
        </a>
    </div>

    <div class="glass animate-fade-in" style="padding: 32px;">
        <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 28px; gap: 16px; flex-wrap: wrap;">
            <div>
                <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Classroom yang Anda Ampu</h3>
                <p style="color: var(--text-secondary); font-size: 0.9rem;">Daftar kelas di mana Anda ditugaskan sebagai Mentor.</p>
            </div>

            <form method="GET" action="{{ route('admin-sesi.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari classroom..." value="{{ request('search') }}" style="padding-left: 36px; margin-bottom: 0;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 10px 14px; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search'))
                    <a href="{{ route('admin-sesi.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">Reset</a>
                @endif
            </form>
        </div>

        <div class="responsive-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
            @forelse($classrooms as $classroom)
            <div class="glass card-hover" style="padding: 24px; border-radius: 16px; display: flex; flex-direction: column; justify-content: space-between; gap: 16px;">
                <div>
                    <div style="display: flex; justify-content: flex-end; align-items: center; gap: 8px; margin-bottom: 12px; flex-wrap: wrap;">
                        @if($classroom->pivot->is_priority)
                            <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); font-size: 0.75rem;">
                                <i class="fas fa-star"></i> Mentor Utama
                            </span>
                        @else
                            <span class="badge" style="background: rgba(100, 116, 139, 0.12); color: #475569; font-size: 0.75rem;">
                                Mentor Pendamping
                            </span>
                        @endif
                    </div>

                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.2rem; margin: 0 0 8px; color: #0f172a;">{{ $classroom->name }}</h4>
                    <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0 0 16px; line-height: 1.5;">
                        {{ \Illuminate\Support\Str::limit($classroom->description ?: 'Tidak ada deskripsi.', 100) }}
                    </p>

                    <div style="display: flex; gap: 12px; font-size: 0.84rem; color: var(--text-secondary);">
                        <span><i class="fas fa-chalkboard-teacher" style="color: #7c3aed; margin-right: 4px;"></i>{{ number_format($classroom->mentors_count) }} Mentor</span>
                        <span><i class="fas fa-user-graduate" style="color: #2563eb; margin-right: 4px;"></i>{{ number_format($classroom->students_count) }} Siswa</span>
                    </div>
                </div>

                <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="width: 100%; height: 42px; text-decoration: none;">
                    Lihat Detail Classroom <i class="fas fa-arrow-right"></i>
                </a>
            </div>
            @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px; color: var(--text-secondary);">
                <i class="fas fa-chalkboard-teacher" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                <p>{{ request('search') ? 'Tidak ada classroom yang cocok dengan pencarian.' : 'Anda belum ditugaskan sebagai mentor di classroom manapun.' }}</p>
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
