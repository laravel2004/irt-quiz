@extends('layouts.admin')

@section('title', 'Dashboard Admin Sesi')
@section('header_title', 'Dashboard Admin Sesi')

@section('content')
<div class="glass animate-fade-in" style="padding: 32px; max-width: 1100px; margin: 0 auto;">
    <div style="margin-bottom: 28px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 6px;">Menu Utama Admin Sesi</h3>
        <p style="color: var(--text-secondary); font-size: 0.92rem;">
            Pilih menu di bawah untuk mengelola sesi ujian yang ditugaskan atau melihat classroom yang Anda ampu sebagai mentor.
        </p>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 24px;">
        <!-- Menu 1: Ujian -->
        <a href="{{ route('admin.sessions.index') }}" class="glass card-hover" style="padding: 28px; border-radius: 18px; text-decoration: none; color: inherit; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #dbeafe; background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(37, 99, 235, 0.12); color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <span class="badge" style="background: #dbeafe; color: #1d4ed8; padding: 6px 12px; border-radius: 99px; font-weight: 600;">
                    {{ number_format($assignedSessionsCount) }} Sesi Ujian
                </span>
            </div>
            <div>
                <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.35rem; margin: 0 0 6px; color: #0f172a;">Ujian</h4>
                <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                    Kelola sesi ujian yang ditugaskan kepada Anda, pantau peserta, dan lihat hasil ujian.
                </p>
            </div>
            <div style="color: #2563eb; font-weight: 600; font-size: 0.92rem; display: flex; align-items: center; gap: 8px;">
                <span>Buka Daftar Ujian</span>
                <i class="fas fa-arrow-right"></i>
            </div>
        </a>

        <!-- Menu 2: Classroom -->
        <a href="{{ route('admin-sesi.classrooms.index') }}" class="glass card-hover" style="padding: 28px; border-radius: 18px; text-decoration: none; color: inherit; display: flex; flex-direction: column; justify-content: space-between; gap: 20px; border: 1px solid #ede9fe; background: linear-gradient(135deg, #ffffff 0%, #f5f3ff 100%);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                <div style="width: 56px; height: 56px; border-radius: 14px; background: rgba(124, 58, 237, 0.12); color: #7c3aed; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <span class="badge" style="background: #ede9fe; color: #6d28d9; padding: 6px 12px; border-radius: 99px; font-weight: 600;">
                    {{ number_format($mentoredClassroomsCount) }} Classroom
                </span>
            </div>
            <div>
                <h4 style="font-family: 'Outfit', sans-serif; font-size: 1.35rem; margin: 0 0 6px; color: #0f172a;">Classroom</h4>
                <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0; line-height: 1.5;">
                    Lihat seluruh kelas yang Anda ampu sebagai mentor beserta daftar mentor dan peserta siswa di dalamnya.
                </p>
            </div>
            <div style="color: #7c3aed; font-weight: 600; font-size: 0.92rem; display: flex; align-items: center; gap: 8px;">
                <span>Buka Daftar Classroom</span>
                <i class="fas fa-arrow-right"></i>
            </div>
        </a>
    </div>
</div>
@endsection
