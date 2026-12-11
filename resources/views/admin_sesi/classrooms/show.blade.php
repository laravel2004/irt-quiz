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
            <form id="mentorStudentSearchForm" method="GET" action="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; margin: 0;">
                <input type="text"
                       id="mentorStudentSearchInput"
                       name="student_search"
                       class="form-input"
                       placeholder="Cari siswa (nama/email/HP)..."
                       value="{{ request('student_search') }}"
                       style="padding: 9px 14px; width: 240px; margin-bottom: 0;">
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
