@extends('layouts.admin')

@section('title', 'Detail Sesi: ' . $session->name)
@section('header_title', 'Detail Sesi Ujian')

@section('content')

<style>
    .session-detail-light-panel {
        background: #ffffff !important;
        border: 1px solid var(--glass-border) !important;
    }
    .session-detail-soft-panel {
        background: #f8fafc !important;
        border: 1px solid var(--glass-border) !important;
    }
    #participantModal .form-input,
    #newUserModal .form-input,
    #bulkDeleteModal .form-input,
    #bulkPrivilegeModal .form-input,
    #participantModal select.form-input,
    #newUserModal select.form-input,
    #bulkDeleteModal select.form-input,
    #bulkPrivilegeModal select.form-input,
    #participantModal input:not([type="checkbox"]):not([type="radio"]),
    #newUserModal input:not([type="checkbox"]):not([type="radio"]),
    #bulkDeleteModal input:not([type="checkbox"]):not([type="radio"]),
    #bulkPrivilegeModal input:not([type="checkbox"]):not([type="radio"]) {
        background: #ffffff !important;
        color: #0f172a !important;
        border: 1px solid var(--glass-border) !important;
    }

    /* ===== Participant List Header & Action Bar ===== */
    .participant-header-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 18px;
    }
    .participant-stat-pills {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 8px;
    }
    .participant-stat-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.76rem;
        font-weight: 600;
        border: 1px solid transparent;
    }
    .participant-stat-pill.total {
        background: #f1f5f9;
        color: #334155;
        border-color: #e2e8f0;
    }
    .participant-stat-pill.premium {
        background: #fffbeb;
        color: #b45309;
        border-color: #fde68a;
    }
    .participant-stat-pill.general {
        background: #eff6ff;
        color: #1d4ed8;
        border-color: #bfdbfe;
    }
    .participant-primary-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .participant-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        padding: 12px 14px;
        margin-bottom: 20px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
    }
    .participant-toolbar-left,
    .participant-toolbar-right {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .participant-toolbar-left {
        flex: 1 1 320px;
    }
    .participant-search-box {
        position: relative;
        flex: 1 1 220px;
        max-width: 300px;
    }
    .participant-search-box i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 0.82rem;
        pointer-events: none;
    }
    .participant-search-box input {
        width: 100%;
        height: 36px;
        padding: 0 12px 0 34px;
        font-size: 0.84rem;
        border-radius: 9px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0f172a;
        outline: none;
        transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }
    .participant-search-box input:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }
    .segmented-filter {
        display: inline-flex;
        align-items: center;
        background: #e2e8f0;
        padding: 3px;
        border-radius: 9px;
        gap: 2px;
    }
    .segmented-filter-btn {
        border: none;
        background: transparent;
        color: #475569;
        font-size: 0.78rem;
        font-weight: 600;
        padding: 5px 11px;
        border-radius: 7px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        transition: all 0.16s ease;
        white-space: nowrap;
    }
    .segmented-filter-btn:hover {
        color: #0f172a;
    }
    .segmented-filter-btn.active {
        background: #ffffff;
        color: #0f172a;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
    }
    .segmented-filter-btn .seg-count {
        font-size: 0.7rem;
        padding: 1px 6px;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.07);
        color: #475569;
    }
    .segmented-filter-btn.active .seg-count {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .bulk-action-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin-right: 2px;
    }

    /* Clean Semantic Action Buttons */
    .action-btn {
        height: 36px;
        padding: 0 14px;
        border-radius: 9px;
        font-size: 0.82rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        cursor: pointer;
        border: 1px solid transparent;
        transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease, box-shadow 0.18s ease, transform 0.15s ease;
        white-space: nowrap;
    }
    .action-btn:focus-visible {
        outline: 2px solid #2563eb;
        outline-offset: 2px;
    }
    .action-btn:disabled {
        opacity: 0.48;
        cursor: not-allowed;
        transform: none !important;
        box-shadow: none !important;
    }
    .action-btn.primary {
        background: #2563eb;
        color: #ffffff;
        border-color: #2563eb;
    }
    .action-btn.primary:hover:not(:disabled) {
        background: #1d4ed8;
        border-color: #1d4ed8;
        box-shadow: 0 6px 14px rgba(37, 99, 235, 0.22);
        transform: translateY(-1px);
    }
    .action-btn.outline {
        background: #ffffff;
        color: #1d4ed8;
        border-color: #bfdbfe;
    }
    .action-btn.outline:hover:not(:disabled) {
        background: #eff6ff;
        border-color: #60a5fa;
        transform: translateY(-1px);
    }
    .action-btn.neutral {
        background: #ffffff;
        color: #334155;
        border-color: #cbd5e1;
    }
    .action-btn.neutral:hover:not(:disabled) {
        background: #f8fafc;
        border-color: #94a3b8;
        color: #0f172a;
    }
    .action-btn.amber-soft {
        background: #fffbeb;
        color: #b45309;
        border-color: #fcd34d;
    }
    .action-btn.amber-soft:hover:not(:disabled) {
        background: #fef3c7;
        border-color: #f59e0b;
        color: #92400e;
        box-shadow: 0 4px 12px rgba(245, 158, 11, 0.18);
        transform: translateY(-1px);
    }
    .action-btn.amber-solid {
        background: #d97706;
        color: #ffffff;
        border-color: #d97706;
    }
    .action-btn.amber-solid:hover:not(:disabled) {
        background: #b45309;
        border-color: #b45309;
        box-shadow: 0 6px 14px rgba(217, 119, 6, 0.25);
        transform: translateY(-1px);
    }
    .action-btn.danger-soft {
        background: #fef2f2;
        color: #dc2626;
        border-color: #fecaca;
    }
    .action-btn.danger-soft:hover:not(:disabled) {
        background: #fee2e2;
        border-color: #f87171;
        color: #b91c1c;
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.16);
        transform: translateY(-1px);
    }
    .action-btn.danger-solid {
        background: #dc2626;
        color: #ffffff;
        border-color: #dc2626;
    }
    .action-btn.danger-solid:hover:not(:disabled) {
        background: #b91c1c;
        border-color: #b91c1c;
        box-shadow: 0 6px 14px rgba(220, 38, 38, 0.24);
        transform: translateY(-1px);
    }

    /* Row Privilege Pill Select & Action Buttons */
    .privilege-select-wrap {
        position: relative;
        display: inline-flex;
        align-items: center;
    }
    .privilege-select-wrap .priv-icon {
        position: absolute;
        left: 10px;
        font-size: 0.72rem;
        pointer-events: none;
        z-index: 1;
    }
    .privilege-select-wrap .priv-chevron {
        position: absolute;
        right: 9px;
        font-size: 0.65rem;
        pointer-events: none;
        opacity: 0.75;
    }
    .privilege-pill-select {
        appearance: none;
        -webkit-appearance: none;
        padding: 6px 26px 6px 28px;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        border: 1px solid transparent;
        outline: none;
        transition: all 0.16s ease;
        min-width: 118px;
    }
    .privilege-pill-select.is-general {
        background-color: #eff6ff !important;
        color: #1d4ed8 !important;
        border-color: #bfdbfe !important;
    }
    .privilege-pill-select.is-general:hover {
        background-color: #dbeafe !important;
        border-color: #93c5fd !important;
    }
    .privilege-pill-select.is-premium {
        background-color: #fffbeb !important;
        color: #b45309 !important;
        border-color: #fcd34d !important;
    }
    .privilege-pill-select.is-premium:hover {
        background-color: #fef3c7 !important;
        border-color: #f59e0b !important;
    }
    .privilege-pill-select:focus-visible {
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18);
    }
    .privilege-select-wrap.is-general .priv-icon,
    .privilege-select-wrap.is-general .priv-chevron {
        color: #2563eb;
    }
    .privilege-select-wrap.is-premium .priv-icon,
    .privilege-select-wrap.is-premium .priv-chevron {
        color: #d97706;
    }
    .privilege-pill-select option {
        background: #ffffff;
        color: #0f172a;
        font-weight: 500;
    }
    .btn-row-delete {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #64748b;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.16s ease;
    }
    .btn-row-delete:hover {
        background: #fef2f2;
        border-color: #fca5a5;
        color: #dc2626;
        transform: translateY(-1px);
    }

    /* ===== Polished Bulk Modal System ===== */
    .modal-overlay.bulk-modal-overlay {
        overscroll-behavior: contain;
        align-items: center;
        padding: 24px 16px;
    }
    .bulk-modal-card {
        max-width: 800px;
        width: 100%;
        padding: 0 !important;
        border-radius: 18px !important;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        max-height: calc(100dvh - 48px);
        margin-bottom: 0 !important;
    }
    .bulk-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        padding: 22px 24px 18px;
        border-bottom: 1px solid #f1f5f9;
        background: #ffffff;
    }
    .bulk-modal-title-group {
        display: flex;
        align-items: flex-start;
        gap: 14px;
    }
    .bulk-modal-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.05rem;
        flex-shrink: 0;
    }
    .bulk-modal-icon.amber {
        background: #fef3c7;
        color: #d97706;
        border: 1px solid #fde68a;
    }
    .bulk-modal-icon.danger {
        background: #fee2e2;
        color: #dc2626;
        border: 1px solid #fecaca;
    }
    .bulk-modal-title {
        margin: 0;
        font-family: 'Outfit', sans-serif;
        font-size: 1.18rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
    }
    .bulk-modal-subtitle {
        margin: 4px 0 0;
        font-size: 0.83rem;
        color: #64748b;
        line-height: 1.45;
    }
    .bulk-modal-close {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        border: 1px solid transparent;
        background: transparent;
        color: #64748b;
        font-size: 1.25rem;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: all 0.15s ease;
    }
    .bulk-modal-close:hover {
        background: #f1f5f9;
        color: #0f172a;
    }
    .bulk-modal-body {
        padding: 18px 24px 20px;
        overflow-y: auto;
        overscroll-behavior: contain;
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    /* Target Privilege Option Cards */
    .privilege-target-section-label {
        font-size: 0.76rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin-bottom: 8px;
        display: block;
    }
    .privilege-target-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    .privilege-target-card {
        position: relative;
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1.5px solid #e2e8f0;
        background: #ffffff;
        cursor: pointer;
        transition: all 0.18s ease;
        user-select: none;
    }
    .privilege-target-card:hover {
        border-color: #cbd5e1;
        background: #f8fafc;
    }
    .privilege-target-card input[type="radio"] {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .privilege-target-card:has(input:focus-visible) {
        outline: 2px solid #2563eb;
        outline-offset: 2px;
    }
    .privilege-target-card.is-selected-premium {
        border-color: #f59e0b;
        background: #fffbeb;
        box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.14);
    }
    .privilege-target-card.is-selected-general {
        border-color: #2563eb;
        background: #eff6ff;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }
    .privilege-target-badge {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.95rem;
        flex-shrink: 0;
    }
    .privilege-target-badge.premium {
        background: #fef3c7;
        color: #d97706;
    }
    .privilege-target-badge.general {
        background: #dbeafe;
        color: #2563eb;
    }
    .privilege-target-info {
        flex: 1;
        min-width: 0;
    }
    .privilege-target-title {
        font-weight: 700;
        font-size: 0.9rem;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .privilege-target-desc {
        font-size: 0.76rem;
        color: #64748b;
        margin-top: 2px;
        line-height: 1.3;
    }
    .privilege-target-check {
        width: 20px;
        height: 20px;
        border-radius: 999px;
        border: 1.5px solid #cbd5e1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.65rem;
        color: transparent;
        flex-shrink: 0;
        transition: all 0.15s ease;
    }
    .privilege-target-card.is-selected-premium .privilege-target-check {
        background: #d97706;
        border-color: #d97706;
        color: #ffffff;
    }
    .privilege-target-card.is-selected-general .privilege-target-check {
        background: #2563eb;
        border-color: #2563eb;
        color: #ffffff;
    }

    /* Filter & Selection Bar inside Modals */
    .bulk-filter-row {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .bulk-search-wrap {
        position: relative;
        flex: 1 1 240px;
    }
    .bulk-search-wrap i {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 0.84rem;
        pointer-events: none;
    }
    .bulk-search-wrap input {
        height: 38px;
        padding: 0 12px 0 36px !important;
        margin-bottom: 0 !important;
        font-size: 0.85rem;
        border-radius: 9px !important;
    }
    .bulk-selection-strip {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        padding: 9px 14px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-bottom: none;
        border-radius: 12px 12px 0 0;
    }
    .bulk-select-all-label {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 0.83rem;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
        margin: 0;
    }
    .bulk-table-wrap {
        max-height: 310px;
        overflow-y: auto;
        overscroll-behavior: contain;
        border: 1px solid #e2e8f0;
        border-radius: 0 0 12px 12px;
        background: #ffffff;
    }
    .bulk-table-wrap .table-responsive {
        margin-bottom: 0;
        border-radius: 0;
    }
    .bulk-modal-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 560px;
    }
    .bulk-modal-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f8fafc;
        padding: 10px 14px;
        font-size: 0.73rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: #64748b;
        text-align: left;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .bulk-modal-table tbody td {
        padding: 10px 14px;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.85rem;
        vertical-align: middle;
    }
    .bulk-modal-table tbody tr {
        cursor: pointer;
        transition: background-color 0.14s ease;
    }
    .bulk-modal-table tbody tr:last-child td {
        border-bottom: none;
    }
    .bulk-modal-table tbody tr:hover {
        background: #f8fafc;
    }
    .bulk-modal-table tbody tr.is-checked-amber {
        background: #fffbeb !important;
    }
    .bulk-modal-table tbody tr.is-checked-blue {
        background: #eff6ff !important;
    }
    .bulk-modal-table tbody tr.is-checked-danger {
        background: #fef2f2 !important;
    }
    .bulk-checkbox-amber {
        width: 16px;
        height: 16px;
        cursor: pointer;
        accent-color: #d97706;
    }
    .bulk-checkbox-blue {
        width: 16px;
        height: 16px;
        cursor: pointer;
        accent-color: #2563eb;
    }
    .bulk-checkbox-danger {
        width: 16px;
        height: 16px;
        cursor: pointer;
        accent-color: #dc2626;
    }
    .bulk-user-cell {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .bulk-avatar {
        width: 32px;
        height: 32px;
        border-radius: 999px;
        background: #eff6ff;
        color: #1d4ed8;
        font-weight: 700;
        font-size: 0.76rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        border: 1px solid #dbeafe;
    }
    .bulk-priv-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 0.73rem;
        font-weight: 600;
        white-space: nowrap;
    }
    .bulk-priv-pill.premium {
        background: #fef3c7;
        color: #b45309;
    }
    .bulk-priv-pill.general {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .bulk-priv-change-hint {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.7rem;
        font-weight: 600;
        margin-top: 4px;
        color: #64748b;
    }
    .bulk-priv-change-hint.will-upgrade {
        color: #b45309;
    }
    .bulk-priv-change-hint.will-downgrade {
        color: #1d4ed8;
    }

    /* Modal Footer */
    .bulk-modal-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        padding: 15px 24px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
    }
    .bulk-footer-status {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .bulk-count-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 700;
    }
    .bulk-count-pill.amber {
        background: #fef3c7;
        color: #b45309;
    }
    .bulk-count-pill.blue {
        background: #dbeafe;
        color: #1d4ed8;
    }
    .bulk-count-pill.danger {
        background: #fee2e2;
        color: #dc2626;
    }
    .bulk-reset-link {
        background: none;
        border: none;
        color: #64748b;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        padding: 2px 4px;
        text-decoration: underline;
        text-underline-offset: 2px;
    }
    .bulk-reset-link:hover {
        color: #0f172a;
    }
    .bulk-footer-actions {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    @media (max-width: 768px) {
        .privilege-target-grid {
            grid-template-columns: 1fr;
        }
        .participant-toolbar-right,
        .participant-primary-actions,
        .bulk-footer-actions {
            width: 100%;
        }
        .participant-toolbar-right .action-btn,
        .participant-primary-actions .action-btn,
        .bulk-footer-actions .action-btn {
            flex: 1;
        }
        .participant-search-box {
            max-width: none;
        }
        .bulk-modal-header,
        .bulk-modal-body,
        .bulk-modal-footer {
            padding-left: 16px;
            padding-right: 16px;
        }
    }
</style>

<div style="margin-bottom: 24px;">
    <a href="{{ route('admin.sessions.index') }}" style="color: var(--text-secondary); text-decoration: none; display: flex; align-items: center; gap: 8px; font-size: 0.9rem;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Sesi
    </a>
</div>

<div class="responsive-grid" style="margin-bottom: 32px;">
    <!-- Main Info -->
    <div class="glass animate-fade-in" style="padding: 32px;">
        <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 32px; gap: 20px;">
            <div>
                <h2 style="font-family: 'Outfit', sans-serif; margin-bottom: 8px;">{{ $session->name }}</h2>
                <div style="display: flex; gap: 12px; align-items: center;">
                    <code style="background: #eff6ff; padding: 4px 8px; border-radius: 4px; color: var(--accent);">{{ $session->code }}</code>
                    <span class="badge {{ $session->is_active ? 'active' : '' }}">
                        {{ $session->is_active ? 'Aktif' : 'Non-Aktif' }}
                    </span>
                </div>
            </div>
            <div style="text-align: right;">
                <div style="color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 4px;">Target Soal</div>
                <div style="font-size: 2rem; font-weight: 700; font-family: 'Outfit', sans-serif; margin-bottom: 12px;">{{ $session->sessionCategories->sum('total_questions') }} <span style="font-size: 1rem; color: var(--text-secondary); font-weight: 400;">butir</span></div>
                <div style="display: flex; gap: 8px; justify-content: flex-end;">
                    <button class="btn-primary" onclick="toggleStatus({{ $session->id }})" style="height: 32px; font-size: 0.75rem; display: inline-flex; align-items: center; gap: 8px; background: {{ $session->is_active ? 'rgba(239, 68, 68, 0.1)' : 'rgba(16, 185, 129, 0.1)' }}; color: {{ $session->is_active ? '#ef4444' : '#10b981' }}; border: 1px solid {{ $session->is_active ? '#ef4444' : '#10b981' }};">
                        <i class="fas {{ $session->is_active ? 'fa-lock' : 'fa-lock-open' }}"></i>
                        {{ $session->is_active ? 'Tutup Sesi' : 'Buka Sesi' }}
                    </button>
                    <a href="{{ route('admin.sessions.preview-questions', $session->id) }}" class="btn-primary" style="height: 32px; font-size: 0.75rem; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; background: rgba(var(--accent-rgb), 0.1); color: var(--accent); border: 1px solid var(--accent);">
                        <i class="fas fa-book-open"></i> Preview Pembahasan
                    </a>
                    <a href="{{ route('admin.sessions.preview-questions-only', $session->id) }}" class="btn-primary" style="height: 32px; font-size: 0.75rem; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; background: rgba(var(--accent-rgb), 0.1); color: var(--accent); border: 1px solid var(--accent);">
                        <i class="fas fa-eye"></i> Preview Soal
                    </a>
                </div>
            </div>
        </div>

        <div class="responsive-grid" style="grid-template-columns: repeat(4, 1fr); gap: 24px;">
            <div class="stat-card glass" style="padding: 16px;">
                <div class="label"><i class="fas fa-calendar"></i> Tanggal</div>
                <div style="font-size: 1rem; margin-top: 8px;">{{ $session->start_date }}</div>
                <div style="font-size: 0.8rem; color: var(--text-secondary);">s/d {{ $session->end_date }}</div>
            </div>
            <div class="stat-card glass" style="padding: 16px;">
                <div class="label"><i class="fas fa-clock"></i> Waktu</div>
                <div style="font-size: 1rem; margin-top: 8px;">{{ substr($session->start_time, 0, 5) }} - {{ substr($session->end_time, 0, 5) }}</div>
                <div style="font-size: 0.8rem; color: var(--text-secondary);">WIB</div>
            </div>
            <div class="stat-card glass" style="padding: 16px;">
                <div class="label"><i class="fas fa-hourglass-half"></i> Total Durasi</div>
                <div style="font-size: 1rem; margin-top: 8px;">{{ $session->sessionCategories->sum('duration') }} Menit</div>
                <div style="font-size: 0.8rem; color: var(--text-secondary);">Pengerjaan</div>
            </div>
            <div class="stat-card glass" style="padding: 16px;">
                <div class="label"><i class="fas fa-trophy"></i> Total Skor Maksimal</div>
                <div style="font-size: 1rem; margin-top: 8px;">Raw: {{ $session->sessionCategories->sum('max_score_raw') }}</div>
                <div style="font-size: 0.8rem; color: var(--text-secondary);">
                    Batas IRT: {{ number_format($session->sessionCategories->sum('min_score_irt'), 2) }}–{{ number_format($session->sessionCategories->sum('max_score_irt'), 2) }}
                </div>
            </div>
        </div>

        <div class="session-detail-soft-panel" style="border-radius: 12px; padding: 20px; margin-top: 24px;">
            <h3 style="font-family: 'Outfit', sans-serif; font-size: 1rem; margin-bottom: 12px;">Ambang Predikat Raw</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px;">
                @foreach([
                    'Kurang' => $session->predicate_raw_kurang_min,
                    'Memadai' => $session->predicate_raw_memadai_min,
                    'Baik' => $session->predicate_raw_baik_min,
                    'Istimewa' => $session->predicate_raw_istimewa_min,
                ] as $predicate => $threshold)
                    <div class="session-detail-light-panel" style="border-radius: 8px; padding: 12px;">
                        <div style="font-size: 0.8rem; color: var(--text-secondary);">{{ $predicate }}</div>
                        <div style="font-weight: 700; margin-top: 4px;">≥ {{ number_format($threshold, 2) }}</div>
                    </div>
                @endforeach
            </div>

            <h3 style="font-family: 'Outfit', sans-serif; font-size: 1rem; margin-bottom: 12px;">Ambang Predikat IRT</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px;">
                @foreach([
                    'Kurang' => $session->predicate_kurang_min,
                    'Memadai' => $session->predicate_memadai_min,
                    'Baik' => $session->predicate_baik_min,
                    'Istimewa' => $session->predicate_istimewa_min,
                ] as $predicate => $threshold)
                    <div class="session-detail-light-panel" style="border-radius: 8px; padding: 12px;">
                        <div style="font-size: 0.8rem; color: var(--text-secondary);">{{ $predicate }}</div>
                        <div style="font-weight: 700; margin-top: 4px;">≥ {{ number_format($threshold, 2) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Category Distribution -->
    <div class="glass animate-fade-in" style="padding: 32px;">
        <h3 style="font-family: 'Outfit', sans-serif; font-size: 1.1rem; margin-bottom: 20px;">Konfigurasi Mata Pelajaran</h3>
        <div style="display: flex; flex-direction: column; gap: 24px;">
            @foreach($session->sessionCategories as $sc)
            <div class="session-detail-light-panel" style="border-radius: 12px; padding: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px;">
                    <div>
                        <h4 style="font-size: 1.1rem; color: var(--accent); margin-bottom: 4px;">{{ data_get($sc->category, 'name') }}</h4>
                        <div style="font-size: 0.85rem; color: var(--text-secondary); display: flex; gap: 16px;">
                            <span><i class="fas fa-hourglass-half"></i> {{ $sc->duration }} Menit</span>
                            <span><i class="fas fa-list-ol"></i> {{ $sc->total_questions }} Soal</span>
                            <span><i class="fas fa-bullseye"></i> Raw: {{ $sc->max_score_raw }} | Batas IRT: {{ number_format($sc->min_score_irt, 2) }}–{{ number_format($sc->max_score_irt, 2) }}</span>
                        </div>
                    </div>
                </div>
                
                @if($sc->subCategories->count() > 0)
                <div class="session-detail-soft-panel" style="border-radius: 8px; padding: 16px;">
                    <h5 style="font-size: 0.9rem; color: var(--text-secondary); margin-bottom: 12px;">Persentase Sub Mata Pelajaran:</h5>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px;">
                        @foreach($sc->subCategories as $subCat)
                        <div>
                            <div style="display: flex; justify-content: space-between; font-size: 0.85rem; margin-bottom: 6px;">
                                <span>{{ data_get($subCat->subCategory, 'name') }}</span>
                                <span style="font-weight: 600; color: #10b981;">{{ $subCat->percentage }}%</span>
                            </div>
                            <div style="height: 4px; background: #eff6ff; border-radius: 2px; overflow: hidden;">
                                <div style="height: 100%; width: {{ $subCat->percentage }}%; background: #10b981;"></div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
            @endforeach
        </div>
    </div>
</div>

<!-- Participant Section -->
<div class="glass animate-fade-in" style="padding: 32px;">
    @php
        $initialUniqueParticipants = $session->participants->sortBy('id')->keyBy(fn ($p) => $p->user_id ?: $p->name)->values();
        $initialPremiumCount = $initialUniqueParticipants->where('privilege', 'premium')->count();
        $initialGeneralCount = $initialUniqueParticipants->count() - $initialPremiumCount;
    @endphp

    <div class="participant-header-top">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin: 0;">Daftar Peserta</h3>
            <div class="participant-stat-pills">
                <span class="participant-stat-pill total">
                    <i class="fas fa-users"></i> Total: <span id="headerTotalParticipantsCount">{{ $initialUniqueParticipants->count() }}</span>
                </span>
                <span class="participant-stat-pill premium">
                    <i class="fas fa-crown"></i> Premium: <span id="headerPremiumParticipantsCount">{{ $initialPremiumCount }}</span>
                </span>
                <span class="participant-stat-pill general">
                    <i class="fas fa-user"></i> General: <span id="headerGeneralParticipantsCount">{{ $initialGeneralCount }}</span>
                </span>
            </div>
        </div>

        @if(auth()->user()->role !== 'admin')
        <div class="participant-primary-actions">
            <button type="button" class="action-btn outline" onclick="openNewUserModal()">
                <i class="fas fa-plus"></i> Buat Peserta Baru
            </button>
            <button type="button" class="action-btn primary" onclick="openParticipantModal()">
                <i class="fas fa-user-plus"></i> Tambah Peserta
            </button>
        </div>
        @endif
    </div>

    <!-- Search, Filter & Bulk Actions Bar -->
    <div class="participant-toolbar">
        <div class="participant-toolbar-left">
            <div class="participant-search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="participantSearch" placeholder="Cari nama atau kode akses...">
            </div>

            <div class="segmented-filter" role="tablist" aria-label="Filter privilege peserta">
                <button type="button" class="segmented-filter-btn active" data-list-priv-filter="all" onclick="setListPrivilegeFilter('all')">
                    Semua
                </button>
                <button type="button" class="segmented-filter-btn" data-list-priv-filter="general" onclick="setListPrivilegeFilter('general')">
                    General
                </button>
                <button type="button" class="segmented-filter-btn" data-list-priv-filter="premium" onclick="setListPrivilegeFilter('premium')">
                    <i class="fas fa-crown" style="color: #d97706; font-size: 0.7rem;"></i> Premium
                </button>
            </div>
        </div>

        @if(auth()->user()->role !== 'admin')
        <div class="participant-toolbar-right">
            <span class="bulk-action-label">Aksi Massal</span>
            <button type="button" class="action-btn amber-soft" onclick="openBulkPrivilegeModal()">
                <i class="fas fa-crown"></i> Ubah Privilege Massal
            </button>
            <button type="button" class="action-btn danger-soft" onclick="openBulkDeleteModal()">
                <i class="fas fa-trash-alt"></i> Hapus Massal
            </button>
        </div>
        @endif
    </div>

    <div class="table-responsive">
        <table class="data-table" id="participantTable">
            <thead>
                <tr>
                    <th style="width: 60px;">NO</th>
                    <th style="width: 150px;">KODE AKSES</th>
                    <th>NAMA PESERTA</th>
                    <th style="width: 150px;">WHATSAPP</th>
                    <th style="width: 165px;">PRIVILEGE</th>
                    <th>SEKOLAH</th>
                    @if(auth()->user()->role !== 'admin')
                    <th style="width: 80px; text-align: center;">AKSI</th>
                    @endif
                </tr>
            </thead>
            <tbody id="participantTableBody">
                @php $participants = $session->participants; @endphp
                @forelse($participants as $index => $participant)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td><code style="background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 4px 8px; border-radius: 4px; font-weight: 700; letter-spacing: 1px;">{{ data_get($participant, 'access_code') }}</code></td>
                    <td>
                        <div style="font-weight: 600;">{{ data_get($participant, 'name') }}</div>
                        @php
                            $roleName = optional($participant->user)->role ?? 'basic';
                            $bgRole = 'rgba(59, 130, 246, 0.1)';
                            $colorRole = '#3b82f6';
                            if($roleName === 'superadmin') { $bgRole = 'rgba(234, 179, 8, 0.1)'; $colorRole = '#eab308'; }
                            elseif($roleName === 'admin_sesi') { $bgRole = 'rgba(139, 92, 246, 0.1)'; $colorRole = '#8b5cf6'; }
                            elseif($roleName === 'admin') { $bgRole = 'rgba(6, 182, 212, 0.1)'; $colorRole = '#06b6d4'; }
                        @endphp
                        <span class="badge" style="font-size: 0.65rem; background: {{ $bgRole }}; color: {{ $colorRole }}; margin-top: 4px;">
                            {{ ucfirst(str_replace('_', ' ', $roleName)) }}
                        </span>
                    </td>
                    <td>{{ data_get($participant, 'whatsapp') }}</td>
                    <td>
                        @php $isPremiumRow = ($participant->privilege ?? 'general') === 'premium'; @endphp
                        @if(auth()->user()->role === 'admin')
                            <span class="bulk-priv-pill {{ $isPremiumRow ? 'premium' : 'general' }}">
                                <i class="fas {{ $isPremiumRow ? 'fa-crown' : 'fa-user' }}" style="font-size: 0.68rem;"></i>
                                {{ ucfirst($participant->privilege ?? 'general') }}
                            </span>
                        @else
                            <div class="privilege-select-wrap {{ $isPremiumRow ? 'is-premium' : 'is-general' }}">
                                <i class="fas {{ $isPremiumRow ? 'fa-crown' : 'fa-user' }} priv-icon"></i>
                                <select onchange="updateParticipantPrivilege({{ $participant->id }}, this.value, this)" class="privilege-pill-select {{ $isPremiumRow ? 'is-premium' : 'is-general' }}" aria-label="Privilege {{ data_get($participant, 'name') }}">
                                    <option value="general" {{ !$isPremiumRow ? 'selected' : '' }}>General</option>
                                    <option value="premium" {{ $isPremiumRow ? 'selected' : '' }}>Premium</option>
                                </select>
                                <i class="fas fa-chevron-down priv-chevron"></i>
                            </div>
                        @endif
                    </td>
                    <td style="color: var(--text-secondary); font-size: 0.85rem;">{{ data_get($participant, 'address') ?? '-' }}</td>
                    @if(auth()->user()->role !== 'admin')
                    <td style="text-align: center;">
                        <button type="button" class="btn-row-delete" onclick="deleteParticipant({{ $participant->id }})" title="Hapus peserta dari sesi" aria-label="Hapus peserta">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </td>
                    @endif
                </tr>
                @empty
                <tr>
                    <td colspan="{{ auth()->user()->role === 'admin' ? 6 : 7 }}" style="text-align: center; padding: 60px; color: var(--text-secondary);">
                        <i class="fas fa-users-slash" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                        <p>Belum ada peserta terdaftar untuk sesi ini.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Pagination Controls -->
    <div style="margin-top: 24px; display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--glass-border); padding-top: 20px;">
        <div style="font-size: 0.85rem; color: var(--text-secondary);">
            Menampilkan <span id="startIdx">0</span> - <span id="endIdx">0</span> dari <span id="totalParticipantsCount">{{ $session->participants->count() }}</span> peserta
        </div>
        <div style="display: flex; gap: 8px;" id="paginationControls"></div>
    </div>
</div>

@if(auth()->user()->role !== 'admin')
<!-- Participant Modal -->
<div class="modal-overlay" id="participantModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 700px; width: 90%;">
        <div class="modal-header">
            <h3>Pilih Peserta dari Database</h3>
            <button class="close-modal" onclick="closeParticipantModal()">&times;</button>
        </div>
        <div style="margin-bottom: 20px;">
            <div style="position: relative; margin-bottom: 16px;">
                <i class="fas fa-search" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" id="userSearchInput" class="form-input" placeholder="Cari nama atau email peserta..." style="padding-left: 44px; margin-bottom: 0;">
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 0 8px;">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 0.9rem; cursor: pointer;">
                    <input type="checkbox" id="selectAllUsers" onchange="toggleSelectAllUsers(this)"> 
                    <span>Pilih Semua yang Tampil</span>
                </label>
                <div id="selectedCount" style="font-size: 0.85rem; color: var(--accent); font-weight: 600;">0 peserta dipilih</div>
            </div>
        </div>

        <form id="participantForm">
            @csrf
            <input type="hidden" name="exam_session_id" value="{{ $session->id }}">
            
            <div style="max-height: 400px; overflow-y: auto; border: 1px solid var(--glass-border); border-radius: 12px; margin-bottom: 24px;">
                <div class="table-responsive">
                <table class="data-table" style="margin-bottom: 0;">
                    <thead>
                        <tr>
                            <th style="width: 50px;">PILIH</th>
                            <th>NAMA</th>
                            <th>EMAIL</th>
                            <th style="width: 100px;">ROLE</th>
                        </tr>
                    </thead>
                    <tbody id="userListBody">
                        @php 
                            $existingUserIds = $session->participants->pluck('user_id')->toArray();
                        @endphp
                        @foreach($availableParticipants as $user)
                        @if(!in_array($user->id, $existingUserIds))
                        <tr class="user-row" data-search="{{ strtolower($user->name . ' ' . $user->email) }}">
                            <td style="text-align: center;">
                                <input type="checkbox" name="user_ids[]" value="{{ $user->id }}" onchange="updateSelectedCount()">
                            </td>
                            <td><div style="font-weight: 600;">{{ $user->name }}</div></td>
                            <td>{{ $user->email }}</td>
                            <td>
                                @php
                                    $bgRole = 'rgba(59, 130, 246, 0.1)';
                                    $colorRole = '#3b82f6';
                                    if($user->role === 'premium') { $bgRole = 'rgba(234, 179, 8, 0.1)'; $colorRole = '#eab308'; }
                                    elseif($user->role === 'admin_sesi') { $bgRole = 'rgba(139, 92, 246, 0.1)'; $colorRole = '#8b5cf6'; }
                                    elseif($user->role === 'admin') { $bgRole = 'rgba(6, 182, 212, 0.1)'; $colorRole = '#06b6d4'; }
                                @endphp
                                <span class="badge" style="font-size: 0.7rem; background: {{ $bgRole }}; color: {{ $colorRole }};">
                                    {{ ucfirst(str_replace('_', ' ', $user->role)) }}
                                </span>
                            </td>
                        </tr>
                        @endif
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>

            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-primary);" onclick="closeParticipantModal()">Batal</button>
                <button type="submit" class="btn-primary" id="submitBtn" disabled>Tambahkan Terpilih</button>
            </div>
        </form>
    </div>
</div>

<!-- New User Modal -->
<div class="modal-overlay" id="newUserModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 500px; width: 90%;">
        <div class="modal-header">
            <h3>Buat Peserta Baru</h3>
            <button class="close-modal" onclick="closeNewUserModal()">&times;</button>
        </div>
        <form id="newUserForm" onsubmit="submitNewParticipant(event)">
            @csrf
            <input type="hidden" name="exam_session_id" value="{{ $session->id }}">
            
            <div class="form-group">
                <label>Nama Lengkap</label>
                <input type="text" name="name" class="form-input" required placeholder="Masukkan nama peserta">
            </div>
            
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" class="form-input" required placeholder="email@contoh.com">
            </div>
            
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" class="form-input" required minlength="6" placeholder="Minimal 6 karakter">
            </div>
            
            <div class="form-group">
                <label>No. WhatsApp</label>
                <input type="text" name="whatsapp" class="form-input" placeholder="Misal: 08123456789">
            </div>
            
            <div class="form-group">
                <label>Sekolah</label>
                <textarea name="address" class="form-input" rows="2" placeholder="Masukkan asal sekolah (opsional)"></textarea>
            </div>

            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-primary);" onclick="closeNewUserModal()">Batal</button>
                <button type="submit" class="btn-primary" id="submitNewUserBtn">Buat & Tambahkan</button>
            </div>
        </form>
    </div>
</div>

<!-- Bulk Delete Participants Modal -->
<div class="modal-overlay bulk-modal-overlay" id="bulkDeleteModal" role="dialog" aria-modal="true" aria-labelledby="bulkDeleteModalTitle">
    <div class="modal-content glass animate-fade-in bulk-modal-card">
        <div class="bulk-modal-header">
            <div class="bulk-modal-title-group">
                <div class="bulk-modal-icon danger">
                    <i class="fas fa-trash-alt"></i>
                </div>
                <div>
                    <h3 class="bulk-modal-title" id="bulkDeleteModalTitle">Hapus Peserta Massal</h3>
                    <p class="bulk-modal-subtitle">
                        Pilih peserta yang ingin dihapus dari sesi <strong>{{ $session->name }}</strong>. Akun user tidak akan terhapus.
                    </p>
                </div>
            </div>
            <button type="button" class="bulk-modal-close" onclick="closeBulkDeleteModal()" aria-label="Tutup modal">&times;</button>
        </div>

        <form id="bulkDeleteForm" onsubmit="submitBulkDeleteParticipants(event)" style="display: flex; flex-direction: column; min-height: 0; flex: 1;">
            <div class="bulk-modal-body">
                <div class="bulk-filter-row">
                    <div class="bulk-search-wrap">
                        <i class="fas fa-search"></i>
                        <input type="text"
                               id="bulkDeleteSearchInput"
                               class="form-input"
                               placeholder="Cari nama, kode akses, email, atau WhatsApp peserta...">
                    </div>
                </div>

                <div>
                    <div class="bulk-selection-strip">
                        <label class="bulk-select-all-label">
                            <input type="checkbox" id="selectAllBulkDelete" class="bulk-checkbox-danger" onchange="toggleSelectAllBulkDelete(this)">
                            <span>Pilih Semua yang Tampil</span>
                        </label>
                        <span id="bulkDeleteVisibleMeta" style="font-size: 0.76rem; color: #64748b;">Menampilkan 0 peserta</span>
                    </div>

                    <div class="bulk-table-wrap">
                        <div class="table-responsive">
                            <table class="bulk-modal-table">
                                <thead>
                                    <tr>
                                        <th style="width: 48px; text-align: center;">PILIH</th>
                                        <th style="width: 118px;">KODE AKSES</th>
                                        <th>NAMA PESERTA</th>
                                        <th style="width: 135px;">WHATSAPP</th>
                                        <th style="width: 110px;">PRIVILEGE</th>
                                    </tr>
                                </thead>
                                <tbody id="bulkDeleteListBody">
                                    <!-- Rendered dynamically by JS from allParticipants -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bulk-modal-footer">
                <div class="bulk-footer-status">
                    <span id="bulkDeleteSelectedCount" class="bulk-count-pill danger">0 peserta dipilih</span>
                    <button type="button" id="bulkDeleteResetBtn" class="bulk-reset-link" onclick="clearBulkDeleteSelection()" style="display: none;">
                        Reset Pilihan
                    </button>
                </div>
                <div class="bulk-footer-actions">
                    <button type="button" class="action-btn neutral" onclick="closeBulkDeleteModal()">Batal</button>
                    <button type="submit" class="action-btn danger-solid" id="submitBulkDeleteBtn" disabled>
                        <i class="fas fa-trash-alt"></i> Hapus Terpilih
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Bulk Update Privilege Participants Modal -->
<div class="modal-overlay bulk-modal-overlay" id="bulkPrivilegeModal" role="dialog" aria-modal="true" aria-labelledby="bulkPrivilegeModalTitle">
    <div class="modal-content glass animate-fade-in bulk-modal-card">
        <div class="bulk-modal-header">
            <div class="bulk-modal-title-group">
                <div class="bulk-modal-icon amber">
                    <i class="fas fa-crown"></i>
                </div>
                <div>
                    <h3 class="bulk-modal-title" id="bulkPrivilegeModalTitle">Ubah Privilege Peserta Massal</h3>
                    <p class="bulk-modal-subtitle">
                        Tentukan target privilege lalu pilih peserta pada sesi <strong>{{ $session->name }}</strong>.
                    </p>
                </div>
            </div>
            <button type="button" class="bulk-modal-close" onclick="closeBulkPrivilegeModal()" aria-label="Tutup modal">&times;</button>
        </div>

        <form id="bulkPrivilegeForm" onsubmit="submitBulkPrivilegeParticipants(event)" style="display: flex; flex-direction: column; min-height: 0; flex: 1;">
            <div class="bulk-modal-body">
                <!-- Pilihan Target Privilege (Option Cards) -->
                <div>
                    <span class="privilege-target-section-label">1. Pilih Target Privilege</span>
                    <div class="privilege-target-grid">
                        <label class="privilege-target-card is-selected-premium" id="targetCardPremium">
                            <input type="radio" name="bulk_privilege_target" value="premium" checked onchange="setBulkPrivilegeTarget('premium')">
                            <span class="privilege-target-badge premium">
                                <i class="fas fa-crown"></i>
                            </span>
                            <span class="privilege-target-info">
                                <span class="privilege-target-title">Premium</span>
                                <span class="privilege-target-desc">Pembahasan PDF, Analisa AI &amp; Retake</span>
                            </span>
                            <span class="privilege-target-check" aria-hidden="true">
                                <i class="fas fa-check"></i>
                            </span>
                        </label>

                        <label class="privilege-target-card" id="targetCardGeneral">
                            <input type="radio" name="bulk_privilege_target" value="general" onchange="setBulkPrivilegeTarget('general')">
                            <span class="privilege-target-badge general">
                                <i class="fas fa-user"></i>
                            </span>
                            <span class="privilege-target-info">
                                <span class="privilege-target-title">General</span>
                                <span class="privilege-target-desc">Akses pengerjaan ujian standar</span>
                            </span>
                            <span class="privilege-target-check" aria-hidden="true">
                                <i class="fas fa-check"></i>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- Pencarian & Segmented Filter Privilege Saat Ini -->
                <div>
                    <span class="privilege-target-section-label">2. Pilih Peserta</span>
                    <div class="bulk-filter-row">
                        <div class="bulk-search-wrap">
                            <i class="fas fa-search"></i>
                            <input type="text"
                                   id="bulkPrivilegeSearchInput"
                                   class="form-input"
                                   placeholder="Cari nama, kode akses, email, atau WhatsApp...">
                        </div>

                        <div class="segmented-filter" role="tablist" aria-label="Filter privilege saat ini">
                            <button type="button" class="segmented-filter-btn active" data-modal-priv-filter="all" onclick="setBulkPrivilegeFilter('all')">
                                Semua <span class="seg-count" id="modalFilterCountAll">0</span>
                            </button>
                            <button type="button" class="segmented-filter-btn" data-modal-priv-filter="general" onclick="setBulkPrivilegeFilter('general')">
                                General <span class="seg-count" id="modalFilterCountGeneral">0</span>
                            </button>
                            <button type="button" class="segmented-filter-btn" data-modal-priv-filter="premium" onclick="setBulkPrivilegeFilter('premium')">
                                Premium <span class="seg-count" id="modalFilterCountPremium">0</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Daftar Peserta -->
                <div>
                    <div class="bulk-selection-strip">
                        <label class="bulk-select-all-label">
                            <input type="checkbox" id="selectAllBulkPrivilege" class="bulk-checkbox-amber" onchange="toggleSelectAllBulkPrivilege(this)">
                            <span>Pilih Semua yang Tampil</span>
                        </label>
                        <span id="bulkPrivilegeVisibleMeta" style="font-size: 0.76rem; color: #64748b;">Menampilkan 0 peserta</span>
                    </div>

                    <div class="bulk-table-wrap">
                        <div class="table-responsive">
                            <table class="bulk-modal-table">
                                <thead>
                                    <tr>
                                        <th style="width: 48px; text-align: center;">PILIH</th>
                                        <th style="width: 118px;">KODE AKSES</th>
                                        <th>NAMA PESERTA</th>
                                        <th style="width: 135px;">WHATSAPP</th>
                                        <th style="width: 145px;">PRIVILEGE</th>
                                    </tr>
                                </thead>
                                <tbody id="bulkPrivilegeListBody">
                                    <!-- Rendered dynamically by JS from allParticipants -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bulk-modal-footer">
                <div class="bulk-footer-status">
                    <span id="bulkPrivilegeSelectedCount" class="bulk-count-pill amber">0 peserta dipilih</span>
                    <span id="bulkPrivilegeChangeSummary" style="font-size: 0.76rem; color: #64748b;"></span>
                    <button type="button" id="bulkPrivilegeResetBtn" class="bulk-reset-link" onclick="clearBulkPrivilegeSelection()" style="display: none;">
                        Reset Pilihan
                    </button>
                </div>
                <div class="bulk-footer-actions">
                    <button type="button" class="action-btn neutral" onclick="closeBulkPrivilegeModal()">Batal</button>
                    <button type="submit" class="action-btn amber-solid" id="submitBulkPrivilegeBtn" disabled>
                        <i class="fas fa-crown"></i> Ubah ke Premium
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif

<!-- IRT Results Section -->
<div class="glass animate-fade-in" style="padding: 32px; margin-top: 32px; border-top: 4px solid var(--accent);">
    <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px; gap: 20px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif;">Hasil Penilaian IRT</h3>
            <p style="color: var(--text-secondary); font-size: 0.85rem; margin-top: 4px;">Peringkat peserta berdasarkan pembobotan tingkat kesulitan soal.</p>
        </div>
        <div class="flex-stack-mobile" style="display: flex; gap: 12px; align-items: center;">
            <div style="position: relative; width: 250px;">
                <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.8rem;"></i>
                <input type="text" id="irtSearch" class="form-input" placeholder="Cari nama peserta..." style="padding-left: 36px; margin-bottom: 0; font-size: 0.85rem; height: 38px;">
            </div>
            <a href="{{ route('admin.sessions.export', $session->id) }}" class="btn-primary" style="background: transparent; border: 1px solid #10b981; color: #10b981; height: 38px; font-size: 0.85rem; text-decoration: none; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-file-csv"></i> Export CSV
            </a>
            <button class="btn-primary" style="background: var(--accent); height: 38px; font-size: 0.85rem;" onclick="generateIRT()">
                <i class="fas fa-magic"></i> Generate Hasil IRT
            </button>
        </div>
    </div>

    <!-- Upload Discussion PDF -->
    <div class="session-detail-soft-panel" style="border-style: dashed !important; border-radius: 16px; padding: 24px; margin-bottom: 32px; display: flex; align-items: center; justify-content: space-between; gap: 24px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 48px; height: 48px; background: rgba(239, 68, 68, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #ef4444; font-size: 1.5rem;">
                <i class="fas fa-file-pdf"></i>
            </div>
            <div>
                <h4 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">File Pembahasan (PDF)</h4>
                <p style="font-size: 0.8rem; color: var(--text-secondary);">
                    @if($session->discussion_pdf)
                        <span style="color: #10b981;"><i class="fas fa-check-circle"></i> File terunggah: {{ basename($session->discussion_pdf) }}</span>
                    @else
                        Belum ada file pembahasan yang diunggah untuk sesi ini.
                    @endif
                </p>
            </div>
        </div>
        <form id="uploadDiscussionForm" style="display: flex; gap: 12px; align-items: center;">
            @csrf
            <input type="file" name="discussion_pdf" id="discussion_pdf" accept=".pdf" style="display: none;" onchange="submitDiscussionPdf()">
            <button type="button" class="btn-primary" onclick="document.getElementById('discussion_pdf').click()" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-primary); height: 40px; font-size: 0.85rem;">
                <i class="fas fa-upload"></i> {{ $session->discussion_pdf ? 'Ganti File' : 'Pilih PDF' }}
            </button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table" id="irtResultsTable">
            <thead>
                <tr>
                    <th style="width: 60px;">RANK</th>
                    <th>PESERTA</th>
                    <th style="text-align: center;">B</th>
                    <th style="text-align: center;">S</th>
                    <th style="text-align: center;">K</th>
                    <th style="text-align: center;">SKOR RAW</th>
                    <th style="text-align: center;">PREDIKAT RAW</th>
                    <th style="text-align: center;">SKOR IRT</th>
                    <th style="text-align: center;">PREDIKAT IRT</th>
                </tr>
            </thead>
            <tbody id="irtResultsTableBody">
                @php $results = $session->results->sortByDesc(fn($r) => [$r->irt_score, $r->total_correct]); @endphp
                @forelse($results as $index => $result)
                <tr>
                    <td>
                        @if($loop->index == 0)
                            <div style="width: 38px; height: 38px; border-radius: 10px; background: linear-gradient(135deg, #fbbf24, #d97706); display: flex; align-items: center; justify-content: center; font-weight: 800; color: #451a03; box-shadow: 0 4px 12px rgba(217, 119, 6, 0.3); position: relative;">
                                <i class="fas fa-crown" style="position: absolute; top: -10px; font-size: 0.7rem;"></i>
                                1
                            </div>
                        @elseif($loop->index == 1)
                            <div style="width: 34px; height: 34px; border-radius: 50%; background: linear-gradient(135deg, #94a3b8, #475569); display: flex; align-items: center; justify-content: center; font-weight: 700; color: #0f172a; box-shadow: 0 4px 10px rgba(71, 85, 105, 0.2);">
                                2
                            </div>
                        @elseif($loop->index == 2)
                            <div style="width: 34px; height: 34px; border-radius: 50%; background: linear-gradient(135deg, #92400e, #451a03); display: flex; align-items: center; justify-content: center; font-weight: 700; color: #0f172a; box-shadow: 0 4px 10px rgba(69, 26, 3, 0.2);">
                                3
                            </div>
                        @else
                            <div style="width: 32px; height: 32px; border-radius: 50%; background: #eff6ff; border: 1px solid var(--glass-border); display: flex; align-items: center; justify-content: center; font-weight: 600; color: var(--text-secondary); font-size: 0.85rem;">
                                {{ $loop->iteration }}
                            </div>
                        @endif
                    </td>
                    <td>
                        <div style="font-weight: 600;">{{ data_get($result->participant, 'name') }}</div>
                        <div style="font-size: 0.75rem; color: var(--text-secondary);">{{ data_get($result->participant, 'access_code') }}</div>
                    </td>
                    <td style="text-align: center; color: #10b981; font-weight: 600;">{{ $result->total_correct }}</td>
                    <td style="text-align: center; color: #ef4444;">{{ $result->total_incorrect }}</td>
                    <td style="text-align: center; color: var(--text-secondary);">{{ $result->total_blank }}</td>
                    <td style="text-align: center;">{{ number_format($result->score, 1) }}</td>
                    <td style="text-align: center;">{{ $session->predicateForRawScore((float) $result->score) }}</td>
                    <td style="text-align: center;">
                        <div style="font-size: 1.1rem; font-weight: 700; color: var(--accent); font-family: 'Outfit', sans-serif;">
                            {{ number_format($result->irt_score, 0) }}
                        </div>
                    </td>
                    <td style="text-align: center;">{{ $session->predicateForIrtScore((float) $result->irt_score) }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" style="text-align: center; padding: 60px; color: var(--text-secondary);">
                        <i class="fas fa-calculator" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                        <p>Hasil belum digenerate. Klik button di atas untuk mulai menghitung skor IRT.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- IRT Pagination Controls -->
    <div style="margin-top: 24px; display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--glass-border); padding-top: 20px;">
        <div style="font-size: 0.85rem; color: var(--text-secondary);">
            Menampilkan <span id="irtStartIdx">0</span> - <span id="irtEndIdx">0</span> dari <span id="totalIRTCount">{{ $session->results->count() }}</span> hasil
        </div>
        <div style="display: flex; gap: 8px;" id="irtPaginationControls">
            <!-- Buttons rendered by JS -->
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    const isReadOnlyAdmin = @json(auth()->user()->role === 'admin');
    const pModal = document.getElementById('participantModal');
    const pForm = document.getElementById('participantForm');
    
    // Participants Pagination & Search Logic
    let rawParticipants = @json($session->participants->load('user'));
    
    // Filter to keep only the latest participant registration per user
    let latestParticipantsMap = new Map();
    rawParticipants.forEach(p => {
        let userId = p.user_id;
        let key = userId || p.name; // fallback to name
        if (!latestParticipantsMap.has(key) || latestParticipantsMap.get(key).id < p.id) {
            latestParticipantsMap.set(key, p);
        }
    });
    
    let allParticipants = Array.from(latestParticipantsMap.values());
    let filteredParticipants = [...allParticipants];
    let listPrivilegeFilter = 'all';
    let itemsPerPage = 10;
    let currentPage = 1;

    function updateParticipantHeaderStats() {
        const total = allParticipants.length;
        const premiumCount = allParticipants.filter(p => (p.privilege || 'general') === 'premium').length;
        const generalCount = total - premiumCount;

        const totalEl = document.getElementById('headerTotalParticipantsCount');
        const premiumEl = document.getElementById('headerPremiumParticipantsCount');
        const generalEl = document.getElementById('headerGeneralParticipantsCount');

        if (totalEl) totalEl.innerText = total;
        if (premiumEl) premiumEl.innerText = premiumCount;
        if (generalEl) generalEl.innerText = generalCount;
    }

    function setListPrivilegeFilter(filterVal) {
        listPrivilegeFilter = filterVal;
        document.querySelectorAll('[data-list-priv-filter]').forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-list-priv-filter') === filterVal);
        });
        currentPage = 1;
        renderParticipants();
    }

    function renderParticipants() {
        const body = document.getElementById('participantTableBody');
        const searchVal = (document.getElementById('participantSearch')?.value || '').trim().toLowerCase();

        updateParticipantHeaderStats();

        filteredParticipants = allParticipants.filter(p => {
            const currentPriv = (p.privilege || 'general').toLowerCase();
            if (listPrivilegeFilter !== 'all' && currentPriv !== listPrivilegeFilter) {
                return false;
            }
            if (!searchVal) return true;

            return (p.name || '').toLowerCase().includes(searchVal) ||
                (p.access_code || '').toLowerCase().includes(searchVal) ||
                (p.whatsapp || '').toLowerCase().includes(searchVal);
        });

        const total = filteredParticipants.length;
        const totalPages = Math.ceil(total / itemsPerPage);
        if (currentPage > totalPages && totalPages > 0) currentPage = totalPages;

        const start = (currentPage - 1) * itemsPerPage;
        const end = Math.min(start + itemsPerPage, total);
        const pageItems = filteredParticipants.slice(start, end);

        body.innerHTML = pageItems.length ? pageItems.map((p, i) => {
            let badgeBg = 'rgba(59, 130, 246, 0.1)';
            let badgeColor = '#3b82f6';
            let roleName = p.user?.role || 'basic';
            if(roleName === 'superadmin') { badgeBg = 'rgba(234, 179, 8, 0.1)'; badgeColor = '#eab308'; }
            else if(roleName === 'admin_sesi') { badgeBg = 'rgba(139, 92, 246, 0.1)'; badgeColor = '#8b5cf6'; }
            else if(roleName === 'admin') { badgeBg = 'rgba(6, 182, 212, 0.1)'; badgeColor = '#06b6d4'; }

            const currentPriv = p.privilege === 'premium' ? 'premium' : 'general';
            const isPremium = currentPriv === 'premium';

            const privilegeHtml = isReadOnlyAdmin
                ? `<span class="bulk-priv-pill ${isPremium ? 'premium' : 'general'}">
                    <i class="fas ${isPremium ? 'fa-crown' : 'fa-user'}" style="font-size: 0.68rem;"></i>
                    ${isPremium ? 'Premium' : 'General'}
                </span>`
                : `<div class="privilege-select-wrap ${isPremium ? 'is-premium' : 'is-general'}">
                    <i class="fas ${isPremium ? 'fa-crown' : 'fa-user'} priv-icon"></i>
                    <select onchange="updateParticipantPrivilege(${p.id}, this.value, this)" class="privilege-pill-select ${isPremium ? 'is-premium' : 'is-general'}" aria-label="Privilege ${escapeHtmlSafe(p.name)}">
                        <option value="general" ${!isPremium ? 'selected' : ''}>General</option>
                        <option value="premium" ${isPremium ? 'selected' : ''}>Premium</option>
                    </select>
                    <i class="fas fa-chevron-down priv-chevron"></i>
                </div>`;

            const actionHtml = isReadOnlyAdmin
                ? ''
                : `<td style="text-align: center;">
                    <button type="button" class="btn-row-delete" onclick="deleteParticipant(${p.id})" title="Hapus peserta dari sesi" aria-label="Hapus peserta">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                </td>`;

            return `
            <tr>
                <td>${start + i + 1}</td>
                <td><code style="background: rgba(16, 185, 129, 0.1); color: #10b981; padding: 4px 8px; border-radius: 4px; font-weight: 700; letter-spacing: 1px;">${escapeHtmlSafe(p.access_code)}</code></td>
                <td>
                    <div style="font-weight: 600;">${escapeHtmlSafe(p.name)}</div>
                    <span class="badge" style="font-size: 0.65rem; background: ${badgeBg}; color: ${badgeColor}; margin-top: 4px;">
                        ${escapeHtmlSafe(roleName.charAt(0).toUpperCase() + roleName.slice(1).replace('_', ' '))}
                    </span>
                </td>
                <td>${escapeHtmlSafe(p.whatsapp || '-')}</td>
                <td>${privilegeHtml}</td>
                <td style="color: var(--text-secondary); font-size: 0.85rem;">${escapeHtmlSafe(p.address || '-')}</td>
                ${actionHtml}
            </tr>
        `;
        }).join('') : `
            <tr>
                <td colspan="${isReadOnlyAdmin ? 6 : 7}" style="text-align: center; padding: 60px; color: var(--text-secondary);">
                    <i class="fas fa-users-slash" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                    <p>${(searchVal || listPrivilegeFilter !== 'all') ? 'Tidak ada peserta yang cocok dengan pencarian/filter.' : 'Belum ada peserta terdaftar.'}</p>
                </td>
            </tr>
        `;

        // Update Counter
        document.getElementById('startIdx').innerText = total > 0 ? start + 1 : 0;
        document.getElementById('endIdx').innerText = end;
        document.getElementById('totalParticipantsCount').innerText = total;

        // Render Pagination Buttons
        renderPagination(totalPages);
    }

    function renderPagination(totalPages) {
        const container = document.getElementById('paginationControls');
        container.innerHTML = '';

        if (totalPages <= 1) return;

        const prevBtn = document.createElement('button');
        prevBtn.className = `btn-icon ${currentPage === 1 ? 'disabled' : ''}`;
        prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
        prevBtn.disabled = currentPage === 1;
        prevBtn.onclick = () => { if(currentPage > 1) { currentPage--; renderParticipants(); } };
        container.appendChild(prevBtn);

        for (let i = 1; i <= totalPages; i++) {
            const btn = document.createElement('button');
            btn.className = `btn-icon ${currentPage === i ? 'active' : ''}`;
            btn.innerText = i;
            btn.style.width = '34px';
            btn.style.height = '34px';
            btn.style.borderRadius = '8px';
            if (currentPage === i) {
                btn.style.setProperty('background', 'var(--accent)', 'important');
                btn.style.setProperty('color', 'white', 'important');
            } else {
                btn.style.setProperty('background', '#ffffff', 'important');
                btn.style.setProperty('color', 'var(--text-secondary)', 'important');
            }
            btn.onclick = () => { currentPage = i; renderParticipants(); };
            container.appendChild(btn);
        }

        const nextBtn = document.createElement('button');
        nextBtn.className = `btn-icon ${currentPage === totalPages ? 'disabled' : ''}`;
        nextBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
        nextBtn.disabled = currentPage === totalPages;
        nextBtn.onclick = () => { if(currentPage < totalPages) { currentPage++; renderParticipants(); } };
        container.appendChild(nextBtn);
    }

    document.getElementById('participantSearch').oninput = () => {
        currentPage = 1;
        renderParticipants();
    };

    // IRT Results Pagination & Search Logic
    let rawIRTResults = @json($session->results->load('participant')->map(function ($result) use ($session) {
        $result->setAttribute('raw_predicate', $session->predicateForRawScore((float) $result->score));
        $result->setAttribute('irt_predicate', $session->predicateForIrtScore((float) $result->irt_score));
        return $result;
    }));
    
    // Filter to keep only the latest result per user (based on highest participant id)
    let latestResultsMap = new Map();
    rawIRTResults.forEach(r => {
        if (!r.participant) return;
        let userId = r.participant.user_id;
        let key = userId || r.participant.name; // fallback to name if user_id is somehow null
        
        if (!latestResultsMap.has(key) || latestResultsMap.get(key).participant.id < r.participant.id) {
            latestResultsMap.set(key, r);
        }
    });
    
    let allIRTResults = Array.from(latestResultsMap.values());
    
    // Sort results by IRT score desc, then total correct desc
    allIRTResults.sort((a, b) => b.irt_score - a.irt_score || b.total_correct - a.total_correct);
    
    let filteredIRTResults = [...allIRTResults];
    let irtItemsPerPage = 10;
    let irtCurrentPage = 1;

    function renderIRTResults() {
        const body = document.getElementById('irtResultsTableBody');
        if (!body) return; // Only if results section exists

        const searchVal = (document.getElementById('irtSearch')?.value || '').toLowerCase();
        
        filteredIRTResults = allIRTResults.filter(r => 
            (r.participant?.name || '').toLowerCase().includes(searchVal) || 
            (r.participant?.access_code || '').toLowerCase().includes(searchVal)
        );

        const total = filteredIRTResults.length;
        const totalPages = Math.ceil(total / irtItemsPerPage);
        if (irtCurrentPage > totalPages && totalPages > 0) irtCurrentPage = totalPages;

        const start = (irtCurrentPage - 1) * irtItemsPerPage;
        const end = Math.min(start + irtItemsPerPage, total);
        const pageItems = filteredIRTResults.slice(start, end);

        body.innerHTML = pageItems.length ? pageItems.map((r, i) => {
            const rankIdx = allIRTResults.findIndex(x => x.id === r.id);
            let rankHtml = '';
            
            if (rankIdx === 0) {
                rankHtml = `<div style="width: 38px; height: 38px; border-radius: 10px; background: linear-gradient(135deg, #fbbf24, #d97706); display: flex; align-items: center; justify-content: center; font-weight: 800; color: #451a03; box-shadow: 0 4px 12px rgba(217, 119, 6, 0.3); position: relative;"><i class="fas fa-crown" style="position: absolute; top: -10px; font-size: 0.7rem;"></i>1</div>`;
            } else if (rankIdx === 1) {
                rankHtml = `<div style="width: 34px; height: 34px; border-radius: 50%; background: linear-gradient(135deg, #94a3b8, #475569); display: flex; align-items: center; justify-content: center; font-weight: 700; color: #0f172a; box-shadow: 0 4px 10px rgba(71, 85, 105, 0.2);">2</div>`;
            } else if (rankIdx === 2) {
                rankHtml = `<div style="width: 34px; height: 34px; border-radius: 50%; background: linear-gradient(135deg, #92400e, #451a03); display: flex; align-items: center; justify-content: center; font-weight: 700; color: #0f172a; box-shadow: 0 4px 10px rgba(69, 26, 3, 0.2);">3</div>`;
            } else {
                rankHtml = `<div style="width: 32px; height: 32px; border-radius: 50%; background: #eff6ff; border: 1px solid var(--glass-border); display: flex; align-items: center; justify-content: center; font-weight: 600; color: var(--text-secondary); font-size: 0.85rem;">${rankIdx + 1}</div>`;
            }

            return `
                <tr>
                    <td>${rankHtml}</td>
                    <td>
                        <div style="font-weight: 600;">${r.participant?.name || '-'}</div>
                        <div style="font-size: 0.75rem; color: var(--text-secondary);">${r.participant?.access_code || '-'}</div>
                    </td>
                    <td style="text-align: center; color: #10b981; font-weight: 600;">${r.total_correct}</td>
                    <td style="text-align: center; color: #ef4444;">${r.total_incorrect}</td>
                    <td style="text-align: center; color: var(--text-secondary);">${r.total_blank}</td>
                    <td style="text-align: center;">${parseFloat(r.score).toFixed(1)}</td>
                    <td style="text-align: center;">${r.raw_predicate}</td>
                    <td style="text-align: center;">
                        <div style="font-size: 1.1rem; font-weight: 700; color: var(--accent); font-family: 'Outfit', sans-serif;">
                            ${Math.round(r.irt_score)}
                        </div>
                    </td>
                    <td style="text-align: center;">${r.irt_predicate}</td>
                </tr>
            `;
        }).join('') : `
            <tr>
                <td colspan="9" style="text-align: center; padding: 60px; color: var(--text-secondary);">
                    <i class="fas fa-calculator" style="font-size: 3rem; margin-bottom: 16px; opacity: 0.2;"></i>
                    <p>${searchVal ? 'Tidak ada hasil yang cocok dengan pencarian.' : 'Hasil belum digenerate.'}</p>
                </td>
            </tr>
        `;

        document.getElementById('irtStartIdx').innerText = total > 0 ? start + 1 : 0;
        document.getElementById('irtEndIdx').innerText = end;
        document.getElementById('totalIRTCount').innerText = total;

        renderIRTPagination(totalPages);
    }

    function renderIRTPagination(totalPages) {
        const container = document.getElementById('irtPaginationControls');
        if (!container) return;
        container.innerHTML = '';

        if (totalPages <= 1) return;

        const prevBtn = document.createElement('button');
        prevBtn.className = `btn-icon ${irtCurrentPage === 1 ? 'disabled' : ''}`;
        prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
        prevBtn.disabled = irtCurrentPage === 1;
        prevBtn.onclick = () => { if(irtCurrentPage > 1) { irtCurrentPage--; renderIRTResults(); } };
        container.appendChild(prevBtn);

        for (let i = 1; i <= totalPages; i++) {
            const btn = document.createElement('button');
            btn.className = `btn-icon ${irtCurrentPage === i ? 'active' : ''}`;
            btn.innerText = i;
            btn.style.width = '34px'; btn.style.height = '34px'; btn.style.borderRadius = '8px';
            if (irtCurrentPage === i) {
                btn.style.setProperty('background', 'var(--accent)', 'important');
                btn.style.setProperty('color', 'white', 'important');
            } else {
                btn.style.setProperty('background', '#ffffff', 'important');
                btn.style.setProperty('color', 'var(--text-secondary)', 'important');
            }
            btn.onclick = () => { irtCurrentPage = i; renderIRTResults(); };
            container.appendChild(btn);
        }

        const nextBtn = document.createElement('button');
        nextBtn.className = `btn-icon ${irtCurrentPage === totalPages ? 'disabled' : ''}`;
        nextBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
        nextBtn.disabled = irtCurrentPage === totalPages;
        nextBtn.onclick = () => { if(irtCurrentPage < totalPages) { irtCurrentPage++; renderIRTResults(); } };
        container.appendChild(nextBtn);
    }

    if (document.getElementById('irtSearch')) {
        document.getElementById('irtSearch').oninput = () => {
            irtCurrentPage = 1;
            renderIRTResults();
        };
    }

    // Initial render
    renderParticipants();
    renderIRTResults();

    // User Modal Search & Selection
    document.getElementById('userSearchInput').oninput = function(e) {
        const term = e.target.value.toLowerCase();
        const rows = document.querySelectorAll('#userListBody .user-row');
        rows.forEach(row => {
            const text = row.getAttribute('data-search');
            row.style.display = text.includes(term) ? '' : 'none';
        });
    };

    function toggleSelectAllUsers(checkbox) {
        const rows = document.querySelectorAll('#userListBody .user-row');
        rows.forEach(row => {
            if (row.style.display !== 'none') {
                const cb = row.querySelector('input[type="checkbox"]');
                cb.checked = checkbox.checked;
            }
        });
        updateSelectedCount();
    }

    function updateSelectedCount() {
        const count = document.querySelectorAll('#userListBody input[name="user_ids[]"]:checked').length;
        document.getElementById('selectedCount').innerText = `${count} peserta dipilih`;
        document.getElementById('submitBtn').disabled = count === 0;
    }

    function openParticipantModal() {
        pForm.reset();
        updateSelectedCount();
        pModal.classList.add('active');
    }

    function closeParticipantModal() {
        pModal.classList.remove('active');
    }



    pForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        
        fetch("{{ route('admin.session-participants.store') }}", {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(data.message || 'Gagal menambahkan peserta', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            showToast('Terjadi kesalahan sistem', 'error');
        });
    });

    // New User Modal Logic
    const nuModal = document.getElementById('newUserModal');
    
    function openNewUserModal() {
        document.getElementById('newUserForm').reset();
        nuModal.classList.add('active');
    }

    function closeNewUserModal() {
        nuModal.classList.remove('active');
    }

    function submitNewParticipant(e) {
        e.preventDefault();
        const form = document.getElementById('newUserForm');
        const formData = new FormData(form);
        const btn = document.getElementById('submitNewUserBtn');
        const originalText = btn.innerHTML;
        
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
        
        fetch("{{ route('admin.session-participants.store-new') }}", {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            
            if (data.status === 'success') {
                showToast(data.message);
                
                // Add the new participant directly to allParticipants array
                allParticipants.unshift(data.data);
                filteredParticipants = [...allParticipants];
                currentPage = 1;
                renderParticipants();
                
                // Update total count
                const totalCountEl = document.getElementById('totalParticipantsCount');
                if(totalCountEl) totalCountEl.innerText = allParticipants.length;
                
                closeNewUserModal();
            } else {
                showToast(data.message || 'Gagal membuat peserta baru', 'error');
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            console.error(err);
            showToast('Terjadi kesalahan sistem', 'error');
        });
    }

    function deleteParticipant(id) {
        customConfirm('Hapus peserta ini dari sesi?', function() {
            fetch(`/admin/session-participants/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                    'Accept': 'application/json'
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast('Peserta berhasil dihapus');
                    setTimeout(() => location.reload(), 500);
                }
            });
        });
    }

    function toggleStatus(id) {
        fetch(`/admin/sessions/${id}/toggle-status`, {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 500);
            }
        });
    }

    function generateIRT() {
        showToast('Sedang menghitung skor IRT...', 'info');
        fetch("{{ route('admin.sessions.generate-irt', $session->id) }}", {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(data.message, 'error');
            }
        })
        .catch(err => {
            console.error(err);
            showToast('Gagal generate IRT', 'error');
        });
    }

    function submitDiscussionPdf() {
        const fileInput = document.getElementById('discussion_pdf');
        if (!fileInput.files.length) return;

        const formData = new FormData();
        formData.append('discussion_pdf', fileInput.files[0]);
        formData.append('_token', '{{ csrf_token() }}');

        showToast('Sedang mengunggah file...', 'info');

        fetch("{{ route('admin.sessions.upload-discussion', $session->id) }}", {
            method: 'POST',
            body: formData,
            headers: {
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 1000);
            } else {
                showToast(data.message || 'Gagal mengunggah file', 'error');
            }
        })
        .catch(err => {
            console.error(err);
        });
    }

    function updateParticipantPrivilege(participantId, privilege, selectEl) {
        const prevItem = allParticipants.find(p => Number(p.id) === Number(participantId));
        const previousPrivilege = prevItem ? (prevItem.privilege || 'general') : 'general';

        fetch(`/admin/session-participants/${participantId}/privilege`, {
            method: 'PATCH',
            body: JSON.stringify({ privilege: privilege }),
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);

                // Sinkronkan state allParticipants agar modal bulk, filter & header stats selalu akurat
                if (prevItem) {
                    prevItem.privilege = privilege;
                }
                renderParticipants();
            } else {
                if (selectEl) selectEl.value = previousPrivilege;
                showToast(data.message || 'Gagal mengupdate privilege', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            if (selectEl) selectEl.value = previousPrivilege;
            showToast('Terjadi kesalahan sistem', 'error');
        });
    }

    // ======================== BULK DELETE PARTICIPANTS MODAL ========================
    const bulkDeleteModal = document.getElementById('bulkDeleteModal');
    const bulkDeleteSearchInput = document.getElementById('bulkDeleteSearchInput');
    const selectedBulkDeleteIds = new Set();

    function escapeHtmlSafe(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getParticipantInitials(name) {
        const parts = String(name || '?').trim().split(/\s+/).filter(Boolean);
        if (!parts.length) return '?';
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function getFilteredBulkDeleteParticipants() {
        const term = (bulkDeleteSearchInput?.value || '').trim().toLowerCase();
        if (!term) return allParticipants;

        return allParticipants.filter(p => {
            const haystack = [
                p.name || '',
                p.access_code || '',
                p.whatsapp || '',
                p.user?.email || ''
            ].join(' ').toLowerCase();
            return haystack.includes(term);
        });
    }

    function renderBulkDeleteList() {
        const tbody = document.getElementById('bulkDeleteListBody');
        const selectAllCheckbox = document.getElementById('selectAllBulkDelete');
        const visibleMeta = document.getElementById('bulkDeleteVisibleMeta');
        if (!tbody) return;

        const visibleItems = getFilteredBulkDeleteParticipants();
        if (visibleMeta) {
            visibleMeta.innerText = `Menampilkan ${visibleItems.length} dari ${allParticipants.length} peserta`;
        }

        if (!visibleItems.length) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" style="text-align: center; padding: 40px 16px; color: #64748b;">
                        <i class="fas fa-users-slash" style="font-size: 1.6rem; opacity: 0.35; display: block; margin-bottom: 8px;"></i>
                        ${allParticipants.length === 0 ? 'Belum ada peserta terdaftar pada sesi ini.' : 'Tidak ada peserta yang cocok dengan pencarian.'}
                    </td>
                </tr>
            `;
            if (selectAllCheckbox) selectAllCheckbox.checked = false;
            updateBulkDeleteSelectedCount();
            return;
        }

        tbody.innerHTML = visibleItems.map(p => {
            const id = Number(p.id);
            const checked = selectedBulkDeleteIds.has(id);
            const roleName = p.user?.role || 'basic';
            const isPremium = (p.privilege || 'general') === 'premium';
            const emailHtml = p.user?.email
                ? `<div style="font-size: 0.74rem; color: #64748b;">${escapeHtmlSafe(p.user.email)}</div>`
                : '';

            return `
                <tr class="${checked ? 'is-checked-danger' : ''}" onclick="if (event.target.type !== 'checkbox') toggleBulkDeleteParticipant(${id}, !selectedBulkDeleteIds.has(${id}))">
                    <td style="text-align: center;">
                        <input type="checkbox"
                               class="bulk-checkbox-danger"
                               value="${id}"
                               ${checked ? 'checked' : ''}
                               onchange="toggleBulkDeleteParticipant(${id}, this.checked)">
                    </td>
                    <td>
                        <code style="background: rgba(16, 185, 129, 0.1); color: #059669; padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 0.78rem;">
                            ${escapeHtmlSafe(p.access_code)}
                        </code>
                    </td>
                    <td>
                        <div class="bulk-user-cell">
                            <span class="bulk-avatar">${escapeHtmlSafe(getParticipantInitials(p.name))}</span>
                            <div>
                                <div style="font-weight: 600; color: #0f172a; line-height: 1.25;">${escapeHtmlSafe(p.name)}</div>
                                ${emailHtml}
                                <span class="badge" style="font-size: 0.63rem; background: #f1f5f9; color: #475569; margin-top: 3px; display: inline-block;">
                                    ${escapeHtmlSafe(roleName.charAt(0).toUpperCase() + roleName.slice(1).replace('_', ' '))}
                                </span>
                            </div>
                        </div>
                    </td>
                    <td style="font-size: 0.82rem; color: #475569;">${escapeHtmlSafe(p.whatsapp || '-')}</td>
                    <td>
                        <span class="bulk-priv-pill ${isPremium ? 'premium' : 'general'}">
                            <i class="fas ${isPremium ? 'fa-crown' : 'fa-user'}" style="font-size: 0.66rem;"></i>
                            ${isPremium ? 'Premium' : 'General'}
                        </span>
                    </td>
                </tr>
            `;
        }).join('');

        if (selectAllCheckbox) {
            selectAllCheckbox.checked = visibleItems.length > 0 && visibleItems.every(p => selectedBulkDeleteIds.has(Number(p.id)));
        }

        updateBulkDeleteSelectedCount();
    }

    function toggleBulkDeleteParticipant(id, isChecked) {
        const numId = Number(id);
        if (isChecked) {
            selectedBulkDeleteIds.add(numId);
        } else {
            selectedBulkDeleteIds.delete(numId);
        }
        renderBulkDeleteList();
    }

    function toggleSelectAllBulkDelete(masterCheckbox) {
        const visibleItems = getFilteredBulkDeleteParticipants();
        visibleItems.forEach(p => {
            const id = Number(p.id);
            if (masterCheckbox.checked) {
                selectedBulkDeleteIds.add(id);
            } else {
                selectedBulkDeleteIds.delete(id);
            }
        });
        renderBulkDeleteList();
    }

    function clearBulkDeleteSelection() {
        selectedBulkDeleteIds.clear();
        renderBulkDeleteList();
    }

    function updateBulkDeleteSelectedCount() {
        const count = selectedBulkDeleteIds.size;
        const countEl = document.getElementById('bulkDeleteSelectedCount');
        const resetBtn = document.getElementById('bulkDeleteResetBtn');
        const submitBtn = document.getElementById('submitBulkDeleteBtn');

        if (countEl) {
            countEl.innerText = `${count} peserta dipilih`;
        }
        if (resetBtn) {
            resetBtn.style.display = count > 0 ? 'inline-block' : 'none';
        }
        if (submitBtn) {
            submitBtn.disabled = count === 0;
            submitBtn.innerHTML = count > 0
                ? `<i class="fas fa-trash-alt"></i> Hapus Terpilih (${count})`
                : `<i class="fas fa-trash-alt"></i> Hapus Terpilih`;
        }
    }

    function openBulkDeleteModal() {
        if (!bulkDeleteModal) return;
        selectedBulkDeleteIds.clear();
        if (bulkDeleteSearchInput) bulkDeleteSearchInput.value = '';
        renderBulkDeleteList();
        bulkDeleteModal.classList.add('active');
        if (bulkDeleteSearchInput) setTimeout(() => bulkDeleteSearchInput.focus(), 50);
    }

    function closeBulkDeleteModal() {
        if (!bulkDeleteModal) return;
        bulkDeleteModal.classList.remove('active');
    }

    if (bulkDeleteSearchInput) {
        bulkDeleteSearchInput.addEventListener('input', renderBulkDeleteList);
    }

    if (bulkDeleteModal) {
        bulkDeleteModal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeBulkDeleteModal();
            }
        });
    }

    function submitBulkDeleteParticipants(e) {
        e.preventDefault();
        const ids = Array.from(selectedBulkDeleteIds);
        if (ids.length === 0) {
            showToast('Pilih minimal 1 peserta untuk dihapus.', 'error');
            return;
        }

        const confirmMsg = `Yakin ingin menghapus ${ids.length} peserta terpilih dari sesi ujian ini? Data pengerjaan dan hasil ujian peserta tersebut pada sesi ini juga akan terhapus.`;

        customConfirm(confirmMsg, function() {
            const btn = document.getElementById('submitBulkDeleteBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menghapus...';
            }

            fetch("{{ route('admin.session-participants.bulk-destroy') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    exam_session_id: {{ (int) $session->id }},
                    participant_ids: ids
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    closeBulkDeleteModal();
                    showToast(data.message || `${ids.length} peserta berhasil dihapus dari sesi`);
                    setTimeout(() => location.reload(), 600);
                } else {
                    updateBulkDeleteSelectedCount();
                    showToast(data.message || 'Gagal menghapus peserta terpilih', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                updateBulkDeleteSelectedCount();
                showToast('Terjadi kesalahan sistem saat menghapus peserta', 'error');
            });
        });
    }

    // ======================== BULK UPDATE PRIVILEGE MODAL ========================
    const bulkPrivilegeModal = document.getElementById('bulkPrivilegeModal');
    const bulkPrivilegeSearchInput = document.getElementById('bulkPrivilegeSearchInput');
    const selectedBulkPrivilegeIds = new Set();
    let bulkPrivilegeTargetValue = 'premium';
    let bulkPrivilegeFilterValue = 'all';

    function getSelectedBulkPrivilegeTarget() {
        return bulkPrivilegeTargetValue === 'general' ? 'general' : 'premium';
    }

    function setBulkPrivilegeTarget(value) {
        bulkPrivilegeTargetValue = value === 'general' ? 'general' : 'premium';

        const cardPremium = document.getElementById('targetCardPremium');
        const cardGeneral = document.getElementById('targetCardGeneral');
        const radioPremium = cardPremium?.querySelector('input[type="radio"]');
        const radioGeneral = cardGeneral?.querySelector('input[type="radio"]');
        const selectAllCb = document.getElementById('selectAllBulkPrivilege');

        if (cardPremium) cardPremium.classList.toggle('is-selected-premium', bulkPrivilegeTargetValue === 'premium');
        if (cardGeneral) cardGeneral.classList.toggle('is-selected-general', bulkPrivilegeTargetValue === 'general');
        if (radioPremium) radioPremium.checked = bulkPrivilegeTargetValue === 'premium';
        if (radioGeneral) radioGeneral.checked = bulkPrivilegeTargetValue === 'general';
        if (selectAllCb) {
            selectAllCb.className = bulkPrivilegeTargetValue === 'premium' ? 'bulk-checkbox-amber' : 'bulk-checkbox-blue';
        }

        renderBulkPrivilegeList();
    }

    function setBulkPrivilegeFilter(filterVal) {
        bulkPrivilegeFilterValue = filterVal;
        document.querySelectorAll('[data-modal-priv-filter]').forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-modal-priv-filter') === filterVal);
        });
        renderBulkPrivilegeList();
    }

    function updateModalFilterCounts() {
        const total = allParticipants.length;
        const premium = allParticipants.filter(p => (p.privilege || 'general') === 'premium').length;
        const general = total - premium;

        const allEl = document.getElementById('modalFilterCountAll');
        const genEl = document.getElementById('modalFilterCountGeneral');
        const premEl = document.getElementById('modalFilterCountPremium');

        if (allEl) allEl.innerText = total;
        if (genEl) genEl.innerText = general;
        if (premEl) premEl.innerText = premium;
    }

    function getFilteredBulkPrivilegeParticipants() {
        const term = (bulkPrivilegeSearchInput?.value || '').trim().toLowerCase();
        const privFilter = bulkPrivilegeFilterValue || 'all';

        return allParticipants.filter(p => {
            const currentPrivilege = (p.privilege || 'general').toLowerCase();
            if (privFilter !== 'all' && currentPrivilege !== privFilter) {
                return false;
            }

            if (!term) return true;

            const haystack = [
                p.name || '',
                p.access_code || '',
                p.whatsapp || '',
                p.user?.email || ''
            ].join(' ').toLowerCase();

            return haystack.includes(term);
        });
    }

    function renderBulkPrivilegeList() {
        const tbody = document.getElementById('bulkPrivilegeListBody');
        const selectAllCheckbox = document.getElementById('selectAllBulkPrivilege');
        const visibleMeta = document.getElementById('bulkPrivilegeVisibleMeta');
        if (!tbody) return;

        updateModalFilterCounts();

        const target = getSelectedBulkPrivilegeTarget();
        const checkboxClass = target === 'premium' ? 'bulk-checkbox-amber' : 'bulk-checkbox-blue';
        const checkedRowClass = target === 'premium' ? 'is-checked-amber' : 'is-checked-blue';
        const visibleItems = getFilteredBulkPrivilegeParticipants();

        if (visibleMeta) {
            visibleMeta.innerText = `Menampilkan ${visibleItems.length} dari ${allParticipants.length} peserta`;
        }

        if (!visibleItems.length) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" style="text-align: center; padding: 40px 16px; color: #64748b;">
                        <i class="fas fa-users-slash" style="font-size: 1.6rem; opacity: 0.35; display: block; margin-bottom: 8px;"></i>
                        ${allParticipants.length === 0 ? 'Belum ada peserta terdaftar pada sesi ini.' : 'Tidak ada peserta yang cocok dengan pencarian/filter.'}
                    </td>
                </tr>
            `;
            if (selectAllCheckbox) selectAllCheckbox.checked = false;
            updateBulkPrivilegeSelectedCount();
            return;
        }

        tbody.innerHTML = visibleItems.map(p => {
            const id = Number(p.id);
            const checked = selectedBulkPrivilegeIds.has(id);
            const roleName = p.user?.role || 'basic';
            const currentPriv = (p.privilege || 'general') === 'premium' ? 'premium' : 'general';
            const isPremium = currentPriv === 'premium';
            const emailHtml = p.user?.email
                ? `<div style="font-size: 0.74rem; color: #64748b;">${escapeHtmlSafe(p.user.email)}</div>`
                : '';

            let changeHintHtml = '';
            if (checked) {
                if (currentPriv !== target) {
                    const arrowClass = target === 'premium' ? 'will-upgrade' : 'will-downgrade';
                    const targetText = target === 'premium' ? 'Premium' : 'General';
                    changeHintHtml = `<div class="bulk-priv-change-hint ${arrowClass}"><i class="fas fa-arrow-right" style="font-size: 0.62rem;"></i> Menjadi ${targetText}</div>`;
                } else {
                    changeHintHtml = `<div class="bulk-priv-change-hint">Sudah ${isPremium ? 'Premium' : 'General'}</div>`;
                }
            }

            return `
                <tr class="${checked ? checkedRowClass : ''}" onclick="if (event.target.type !== 'checkbox') toggleBulkPrivilegeParticipant(${id}, !selectedBulkPrivilegeIds.has(${id}))">
                    <td style="text-align: center;">
                        <input type="checkbox"
                               class="${checkboxClass}"
                               value="${id}"
                               ${checked ? 'checked' : ''}
                               onchange="toggleBulkPrivilegeParticipant(${id}, this.checked)">
                    </td>
                    <td>
                        <code style="background: rgba(16, 185, 129, 0.1); color: #059669; padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 0.78rem;">
                            ${escapeHtmlSafe(p.access_code)}
                        </code>
                    </td>
                    <td>
                        <div class="bulk-user-cell">
                            <span class="bulk-avatar">${escapeHtmlSafe(getParticipantInitials(p.name))}</span>
                            <div>
                                <div style="font-weight: 600; color: #0f172a; line-height: 1.25;">${escapeHtmlSafe(p.name)}</div>
                                ${emailHtml}
                                <span class="badge" style="font-size: 0.63rem; background: #f1f5f9; color: #475569; margin-top: 3px; display: inline-block;">
                                    ${escapeHtmlSafe(roleName.charAt(0).toUpperCase() + roleName.slice(1).replace('_', ' '))}
                                </span>
                            </div>
                        </div>
                    </td>
                    <td style="font-size: 0.82rem; color: #475569;">${escapeHtmlSafe(p.whatsapp || '-')}</td>
                    <td>
                        <div>
                            <span class="bulk-priv-pill ${isPremium ? 'premium' : 'general'}">
                                <i class="fas ${isPremium ? 'fa-crown' : 'fa-user'}" style="font-size: 0.66rem;"></i>
                                ${isPremium ? 'Premium' : 'General'}
                            </span>
                            ${changeHintHtml}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        if (selectAllCheckbox) {
            selectAllCheckbox.checked = visibleItems.length > 0 && visibleItems.every(p => selectedBulkPrivilegeIds.has(Number(p.id)));
        }

        updateBulkPrivilegeSelectedCount();
    }

    function toggleBulkPrivilegeParticipant(id, isChecked) {
        const numId = Number(id);
        if (isChecked) {
            selectedBulkPrivilegeIds.add(numId);
        } else {
            selectedBulkPrivilegeIds.delete(numId);
        }
        renderBulkPrivilegeList();
    }

    function toggleSelectAllBulkPrivilege(masterCheckbox) {
        const visibleItems = getFilteredBulkPrivilegeParticipants();
        visibleItems.forEach(p => {
            const id = Number(p.id);
            if (masterCheckbox.checked) {
                selectedBulkPrivilegeIds.add(id);
            } else {
                selectedBulkPrivilegeIds.delete(id);
            }
        });
        renderBulkPrivilegeList();
    }

    function clearBulkPrivilegeSelection() {
        selectedBulkPrivilegeIds.clear();
        renderBulkPrivilegeList();
    }

    function updateBulkPrivilegeSelectedCount() {
        const count = selectedBulkPrivilegeIds.size;
        const target = getSelectedBulkPrivilegeTarget();
        const targetLabel = target === 'premium' ? 'Premium' : 'General';
        const btnIcon = target === 'premium' ? 'fa-crown' : 'fa-user';

        const countEl = document.getElementById('bulkPrivilegeSelectedCount');
        const changeSummaryEl = document.getElementById('bulkPrivilegeChangeSummary');
        const resetBtn = document.getElementById('bulkPrivilegeResetBtn');
        const submitBtn = document.getElementById('submitBulkPrivilegeBtn');

        if (countEl) {
            countEl.innerText = `${count} peserta dipilih`;
            countEl.className = `bulk-count-pill ${target === 'premium' ? 'amber' : 'blue'}`;
        }
        if (changeSummaryEl) {
            if (count > 0) {
                const changingCount = allParticipants.filter(p =>
                    selectedBulkPrivilegeIds.has(Number(p.id)) && (p.privilege || 'general') !== target
                ).length;
                changeSummaryEl.innerText = changingCount === count
                    ? ''
                    : `(${changingCount} berubah, ${count - changingCount} sudah ${targetLabel})`;
            } else {
                changeSummaryEl.innerText = '';
            }
        }
        if (resetBtn) {
            resetBtn.style.display = count > 0 ? 'inline-block' : 'none';
        }
        if (submitBtn) {
            submitBtn.disabled = count === 0;
            submitBtn.className = `action-btn ${target === 'premium' ? 'amber-solid' : 'primary'}`;
            submitBtn.innerHTML = count > 0
                ? `<i class="fas ${btnIcon}"></i> Ubah ke ${targetLabel} (${count})`
                : `<i class="fas ${btnIcon}"></i> Ubah ke ${targetLabel}`;
        }
    }

    function openBulkPrivilegeModal() {
        if (!bulkPrivilegeModal) return;
        selectedBulkPrivilegeIds.clear();
        if (bulkPrivilegeSearchInput) bulkPrivilegeSearchInput.value = '';
        bulkPrivilegeFilterValue = 'all';
        document.querySelectorAll('[data-modal-priv-filter]').forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-modal-priv-filter') === 'all');
        });
        setBulkPrivilegeTarget('premium');
        bulkPrivilegeModal.classList.add('active');
        if (bulkPrivilegeSearchInput) setTimeout(() => bulkPrivilegeSearchInput.focus(), 50);
    }

    function closeBulkPrivilegeModal() {
        if (!bulkPrivilegeModal) return;
        bulkPrivilegeModal.classList.remove('active');
    }

    if (bulkPrivilegeSearchInput) {
        bulkPrivilegeSearchInput.addEventListener('input', renderBulkPrivilegeList);
    }

    if (bulkPrivilegeModal) {
        bulkPrivilegeModal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeBulkPrivilegeModal();
            }
        });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Escape') return;
        const confirmEl = document.getElementById('confirmModal');
        if (confirmEl && confirmEl.classList.contains('active')) {
            if (typeof closeConfirm === 'function') closeConfirm(false);
            return;
        }
        if (bulkPrivilegeModal && bulkPrivilegeModal.classList.contains('active')) {
            closeBulkPrivilegeModal();
        } else if (bulkDeleteModal && bulkDeleteModal.classList.contains('active')) {
            closeBulkDeleteModal();
        }
    });

    function submitBulkPrivilegeParticipants(e) {
        e.preventDefault();
        const ids = Array.from(selectedBulkPrivilegeIds);
        if (ids.length === 0) {
            showToast('Pilih minimal 1 peserta untuk diubah privilege-nya.', 'error');
            return;
        }

        const targetPrivilege = getSelectedBulkPrivilegeTarget();
        const targetLabel = targetPrivilege === 'premium' ? 'Premium' : 'General';
        const confirmBtnText = `Ya, Ubah ke ${targetLabel}`;
        const confirmBtnColor = targetPrivilege === 'premium' ? '#d97706' : '#2563eb';
        const confirmMsg = `Yakin ingin mengubah privilege ${ids.length} peserta terpilih menjadi ${targetLabel} pada sesi ujian ini?`;

        customConfirm(confirmMsg, function() {
            const btn = document.getElementById('submitBulkPrivilegeBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';
            }

            fetch("{{ route('admin.session-participants.bulk-privilege') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    exam_session_id: {{ (int) $session->id }},
                    privilege: targetPrivilege,
                    participant_ids: ids
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    const updatedIdSet = new Set(ids.map(Number));
                    allParticipants.forEach(p => {
                        if (updatedIdSet.has(Number(p.id))) {
                            p.privilege = targetPrivilege;
                        }
                    });
                    renderParticipants();
                    closeBulkPrivilegeModal();
                    showToast(data.message || `Privilege ${ids.length} peserta berhasil diubah menjadi ${targetLabel}`);
                } else {
                    updateBulkPrivilegeSelectedCount();
                    showToast(data.message || 'Gagal mengubah privilege peserta terpilih', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                updateBulkPrivilegeSelectedCount();
                showToast('Terjadi kesalahan sistem saat mengubah privilege peserta', 'error');
            });
        }, confirmBtnText, confirmBtnColor);
    }
</script>
@endpush
