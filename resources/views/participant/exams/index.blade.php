@extends('layouts.app')

@section('title', 'Daftar Ujian Saya')

@section('content')
<div class="container" style="padding: 40px 20px; max-width: 1200px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px;">
        <a href="{{ route('participant.dashboard') }}" class="btn-primary" style="background: #ffffff; color: #0f172a; border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        <a href="{{ route('participant.classrooms.index') }}" class="btn-primary" style="background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-chalkboard-teacher"></i> Lihat Classroom
        </a>
    </div>

    <div class="glass animate-fade-in" style="padding: 32px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
            <div>
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0 0 4px;">Ujian Saya</h2>
                <p style="color: var(--text-secondary); margin: 0; font-size: 0.9rem;">Daftar seluruh sesi ujian yang terdaftar pada akunmu.</p>
            </div>

            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <form method="GET" action="{{ route('participant.exams.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                    <div style="position: relative; width: 220px;">
                        <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                        <input type="text" name="search" class="form-input" placeholder="Cari nama ujian..." value="{{ request('search') }}" style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                    </div>
                    <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                        <i class="fas fa-search"></i> Cari
                    </button>
                    @if(request('search'))
                        <a href="{{ route('participant.exams.index') }}" class="btn-primary" style="background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 9px 14px; font-size: 0.85rem; text-decoration: none;">
                            Reset
                        </a>
                    @endif
                </form>

                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn-primary" onclick="filterExam('all')" id="btn-filter-all" style="padding: 8px 16px; font-size: 0.85rem; border-radius: 99px;">Semua</button>
                    <button type="button" class="btn-primary" onclick="filterExam('pending')" id="btn-filter-pending" style="background: #f1f5f9; color: #475569; padding: 8px 16px; font-size: 0.85rem; border-radius: 99px; border: 1px solid #cbd5e1;">Belum Dikerjakan</button>
                    <button type="button" class="btn-primary" onclick="filterExam('done')" id="btn-filter-done" style="background: #f1f5f9; color: #475569; padding: 8px 16px; font-size: 0.85rem; border-radius: 99px; border: 1px solid #cbd5e1;">Pernah Dikerjakan</button>
                </div>
            </div>
        </div>

        <div class="responsive-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 24px;">
            @forelse($groupedRegistrations as $sessionId => $sessionRegistrations)
            @php
                $session = $sessionRegistrations->first()->examSession;
                $latestReg = $sessionRegistrations->last();

                $now = now();
                $start = \Carbon\Carbon::parse($session->start_date . ' ' . $session->start_time);
                $end = \Carbon\Carbon::parse($session->end_date . ' ' . $session->end_time);
                $isPastEnd = $now->gt($end);
                $isClosed = ! $session->is_active || $isPastEnd;
                $hasFinishedAny = $sessionRegistrations->contains(fn ($reg) => ! is_null($reg->finished_at));
                $statusPengerjaan = $hasFinishedAny ? 'done' : 'pending';
            @endphp
            <div class="glass card-hover exam-card" data-status="{{ $statusPengerjaan }}" style="padding: 24px; border-radius: 16px; display: flex; flex-direction: column; justify-content: space-between; position: relative;">
                <div style="position: absolute; top: 24px; right: 24px;">
                    @if($latestReg->privilege === 'premium')
                        <span class="badge" style="font-size: 0.7rem; background: #fef9c3; color: #854d0e; border: 1px solid #fde047;">
                            <i class="fas fa-star" style="margin-right: 4px;"></i> Premium
                        </span>
                    @else
                        <span class="badge" style="font-size: 0.7rem; background: #eff6ff; color: var(--text-secondary);">
                            General
                        </span>
                    @endif
                </div>
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px; padding-right: 100px;">
                        <span class="badge {{ $session->is_active ? 'active' : '' }}" style="font-size: 0.7rem;">
                            {{ $session->is_active ? 'Sesi Terbuka' : 'Sesi Tertutup' }}
                        </span>
                    </div>
                    <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.2rem; margin-bottom: 12px; color: #0f172a;">{{ $session->name }}</h4>

                    <div style="background: #f8fafc; border-radius: 12px; padding: 16px; margin-bottom: 20px;">
                        <div style="display: flex; flex-direction: column; gap: 10px; font-size: 0.85rem; color: var(--text-secondary);">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-calendar-check" style="width: 16px; color: #10b981;"></i>
                                <span><strong>Mulai:</strong> {{ $start->translatedFormat('d M Y, H:i') }} WIB</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-calendar-times" style="width: 16px; color: #ef4444;"></i>
                                <span><strong>Berakhir:</strong> {{ $end->translatedFormat('d M Y, H:i') }} WIB</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <a href="{{ route('participant.session.show', $session->id) }}" class="btn-primary" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; width: 100%; height: 44px; display: flex; align-items: center; justify-content: center; text-decoration: none; font-size: 0.9rem;">
                        <i class="fas fa-circle-info" style="margin-right: 8px;"></i> Detail Sesi
                    </a>

                    @if($isClosed && $session->discussion_pdf && $latestReg->privilege === 'premium')
                        <a href="{{ asset('storage/' . $session->discussion_pdf) }}" target="_blank" class="btn-primary" style="background: #dcfce7; color: #166534; border: 1px solid #86efac; width: 100%; height: 44px; display: flex; align-items: center; justify-content: center; text-decoration: none;">
                            <i class="fas fa-file-pdf" style="margin-right: 8px;"></i> Download PDF Pembahasan
                        </a>
                    @endif
                </div>
            </div>
            @empty
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px; color: var(--text-secondary);">
                <i class="fas fa-book-open" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                <p>{{ request('search') ? 'Tidak ada sesi ujian yang cocok dengan pencarian.' : 'Anda belum terdaftar di sesi ujian manapun.' }}</p>
            </div>
            @endforelse
        </div>
    </div>
</div>

<script>
function filterExam(status) {
    document.querySelectorAll('.exam-card').forEach(card => {
        card.style.display = (status === 'all' || card.dataset.status === status) ? 'flex' : 'none';
    });

    ['all', 'pending', 'done'].forEach(btn => {
        const el = document.getElementById('btn-filter-' + btn);
        if (!el) return;
        if (btn === status) {
            el.style.background = '#2563eb';
            el.style.color = '#fff';
            el.style.border = 'none';
        } else {
            el.style.background = '#f1f5f9';
            el.style.color = '#475569';
            el.style.border = '1px solid #cbd5e1';
        }
    });
}
</script>
@endsection
