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
            <span class="badge" style="background: #dbeafe; color: #1d4ed8; padding: 6px 12px;">
                <i class="fas fa-user-graduate" style="margin-right: 5px;"></i>{{ number_format($totalStudentsCount) }} Siswa
            </span>
        </div>
    </div>

    <!-- Daftar Mentor -->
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

    <!-- Daftar Teman Sekelas (Paginated 15/halaman + Debounced Search) -->
    <div class="glass animate-fade-in" style="padding: 28px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Daftar Siswa ({{ number_format($totalStudentsCount) }})</h3>
            <form id="participantStudentSearchForm" method="GET" action="{{ route('participant.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; margin: 0;">
                <input type="text"
                       id="participantStudentSearchInput"
                       name="student_search"
                       class="form-input"
                       placeholder="Cari nama siswa..."
                       value="{{ request('student_search') }}"
                       style="padding: 8px 14px; width: 220px; margin-bottom: 0; font-size: 0.88rem;">
                @if(request('student_search'))
                    <a href="{{ route('participant.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 8px 14px; font-size: 0.85rem; text-decoration: none;">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">NO</th>
                        <th>NAMA SISWA</th>
                        <th>JENJANG</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($students as $student)
                    <tr>
                        <td style="color: var(--text-secondary);">{{ $students->firstItem() + $loop->index }}</td>
                        <td style="font-weight: 600;">
                            {{ $student->name }}
                            @if($student->id === auth()->id())
                                <span class="badge" style="margin-left: 6px; font-size: 0.7rem;">Kamu</span>
                            @endif
                        </td>
                        <td>{{ $student->jenjang ? strtoupper($student->jenjang) : '-' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 28px; color: var(--text-secondary);">Tidak ada siswa yang cocok.</td>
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

<script>
(function() {
    let timer = null;
    const input = document.getElementById('participantStudentSearchInput');
    if (!input) return;
    input.addEventListener('input', function() {
        clearTimeout(timer);
        timer = setTimeout(() => {
            document.getElementById('participantStudentSearchForm').submit();
        }, 400);
    });
})();
</script>
@endsection
