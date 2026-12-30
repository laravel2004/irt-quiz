<?php
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Middleware\AdminMiddleware;
Route::get('/', function() {
    if (auth()->check()) {
        $role = auth()->user()->role;
        if ($role === 'superadmin') return redirect()->route('admin.dashboard');
        if ($role === 'admin_sesi') return redirect()->route('admin-sesi.dashboard');
        if ($role === 'admin') return redirect()->route('admin.sessions.index');
        return redirect()->route('participant.dashboard');
    }
    return view('participant.auth.login');
})->name('login');
Route::post('/login', [\App\Http\Controllers\AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name('logout');
Route::middleware(['auth'])->group(function() {
    Route::post('/keep-alive', function () {
        session()->put('last_activity', now()->timestamp);
        return response()->json(['status' => 'ok', 'user' => auth()->id()]);
    })->name('keep-alive');

    Route::patch('/user/jenjang', [\App\Http\Controllers\Participant\DashboardController::class, 'updateJenjang'])->name('user.jenjang.update');

    Route::get('/dashboard', [\App\Http\Controllers\Participant\DashboardController::class, 'index'])->name('participant.dashboard');
    Route::post('/dashboard', function () { return redirect()->route('participant.dashboard'); });
    Route::get('/dashboard/exams', [\App\Http\Controllers\Participant\DashboardController::class, 'exams'])->name('participant.exams.index');
    Route::get('/dashboard/classrooms', [\App\Http\Controllers\Participant\ClassroomController::class, 'index'])->name('participant.classrooms.index');
    Route::get('/dashboard/classrooms/{id}', [\App\Http\Controllers\Participant\ClassroomController::class, 'show'])->name('participant.classrooms.show');
    Route::get('/dashboard/classrooms/{classroomId}/activities/{attendanceId}', [\App\Http\Controllers\Participant\ClassroomController::class, 'showActivity'])->name('participant.classrooms.activities.show');
    Route::get('/quiz', [\App\Http\Controllers\Participant\QuizController::class, 'show'])->name('participant.quiz');
    Route::post('/quiz/{attempt}/answer', [\App\Http\Controllers\Participant\QuizController::class, 'answer'])->name('participant.quiz.answer');
    Route::post('/dashboard/join-session', [\App\Http\Controllers\Participant\DashboardController::class, 'joinSession'])->name('participant.join-session');
    Route::get('/dashboard/session/{sessionId}', [\App\Http\Controllers\Participant\DashboardController::class, 'showSession'])->name('participant.session.show');
    Route::get('/dashboard/result/{registrationId}', [\App\Http\Controllers\Participant\DashboardController::class, 'showResult'])->name('participant.result');
    Route::get('/dashboard/review/{registrationId}', [\App\Http\Controllers\Participant\DashboardController::class, 'showReview'])->name('participant.review');
    Route::get('/dashboard/review/{registrationId}/category/{categoryId}', [\App\Http\Controllers\Participant\DashboardController::class, 'showReviewCategory'])->name('participant.review.category');
    Route::post('/dashboard/analyze/{registrationId}', [\App\Http\Controllers\Participant\DashboardController::class, 'generateAIAnalysis'])->name('participant.analyze');
    Route::post('/dashboard/retake/{sessionId}', [\App\Http\Controllers\Participant\DashboardController::class, 'retakeSession'])->name('participant.retake');
    Route::get('/dashboard/aggregate-analysis/{sessionId}', [\App\Http\Controllers\Participant\DashboardController::class, 'generateAggregateAnalysis'])->name('participant.aggregate-analysis');
    Route::get('/dashboard/statistics/{sessionId}', [\App\Http\Controllers\Participant\DashboardController::class, 'showStatistics'])->name('participant.statistics');
    Route::get('/exam/check-capacity', [\App\Http\Controllers\ExamController::class, 'checkCapacity'])->name('exam.check-capacity');
    // Exam Execution
    Route::get('/exam/{code}/terms', [\App\Http\Controllers\ExamController::class, 'terms'])->name('exam.terms');
    Route::post('/exam/{code}/agree', [\App\Http\Controllers\ExamController::class, 'agreeTerms'])->name('exam.agree');
    Route::get('/exam/{code}/categories', [\App\Http\Controllers\ExamController::class, 'categories'])->name('exam.categories');
    Route::post('/exam/{code}/category/{id}/start', [\App\Http\Controllers\ExamController::class, 'startCategory'])->name('exam.start_category');
    Route::get('/exam/{code}/category/{id}', [\App\Http\Controllers\ExamController::class, 'main'])->name('exam.main');
    Route::post('/exam/{code}/category/{id}/submit', [\App\Http\Controllers\ExamController::class, 'submitCategory'])->name('exam.submit_category');
    Route::post('/exam/{code}/finish', [\App\Http\Controllers\ExamController::class, 'finishSession'])->name('exam.finish');
    Route::get('/exam/{code}/success', [\App\Http\Controllers\ExamController::class, 'success'])->name('exam.success');
    Route::get('/exam/{code}/check-status', [\App\Http\Controllers\ExamController::class, 'checkStatus'])->name('exam.check_status');
});
// Dashboard & Modul Classroom khusus Admin Sesi
Route::middleware(\App\Http\Middleware\AdminMiddleware::class)->group(function () {
    Route::get('/admin-sesi', [\App\Http\Controllers\AdminSesi\DashboardController::class, 'index'])->name('admin-sesi.dashboard');
    Route::get('/admin-sesi/classrooms', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'index'])->name('admin-sesi.classrooms.index');
    Route::get('/admin-sesi/classrooms/{id}', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'show'])->name('admin-sesi.classrooms.show');
    Route::get('/admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'attendanceForm'])->name('admin-sesi.classrooms.attendances.form');
    Route::post('/admin-sesi/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\AdminSesi\ClassroomController::class, 'submitAttendance'])->name('admin-sesi.classrooms.attendances.submit');
});
// Public Session Registration (Can be used by anyone to register for a session)
Route::get('/register-session/{code}', [\App\Http\Controllers\PublicSessionController::class, 'registration'])->name('public.session.registration');
Route::post('/register-session/{code}', [\App\Http\Controllers\PublicSessionController::class, 'register'])->name('public.session.register');
Route::get('/register-session/{code}/success', [\App\Http\Controllers\PublicSessionController::class, 'success'])->name('public.session.success');
Route::middleware(AdminMiddleware::class)->group(function () {
    Route::get('/admin', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('admin.dashboard');
    Route::post('/admin', function () { return redirect()->route('admin.dashboard'); });
    // Routes available to both Superadmin and Admin Sesi
    Route::resource('/admin/sessions', \App\Http\Controllers\Admin\ExamSessionController::class)->names('admin.sessions');
    Route::get('/admin/sessions/{id}/preview-questions', [\App\Http\Controllers\Admin\ExamSessionController::class, 'previewQuestions'])->name('admin.sessions.preview-questions');
    Route::get('/admin/sessions/{id}/preview-questions-only', [\App\Http\Controllers\Admin\ExamSessionController::class, 'previewQuestionsOnly'])->name('admin.sessions.preview-questions-only');
    Route::patch('/admin/sessions/{id}/toggle-status', [\App\Http\Controllers\Admin\ExamSessionController::class, 'toggleStatus'])->name('admin.sessions.toggle-status');
    Route::post('/admin/sessions/{id}/generate-irt', [\App\Http\Controllers\Admin\ExamSessionController::class, 'generateIRTResults'])->name('admin.sessions.generate-irt');
    Route::post('/admin/sessions/{id}/upload-discussion', [\App\Http\Controllers\Admin\ExamSessionController::class, 'uploadDiscussionPdf'])->name('admin.sessions.upload-discussion');
    Route::get('/admin/sessions/{id}/export', [\App\Http\Controllers\Admin\ExamSessionController::class, 'exportResults'])->name('admin.sessions.export');
    Route::post('/admin/session-participants', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'store'])->name('admin.session-participants.store');
    Route::post('/admin/session-participants/new', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'storeNewUser'])->name('admin.session-participants.store-new');
    Route::post('/admin/session-participants/bulk-delete', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'bulkDestroy'])->name('admin.session-participants.bulk-destroy');
    Route::post('/admin/session-participants/bulk-privilege', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'bulkUpdatePrivilege'])->name('admin.session-participants.bulk-privilege');
    Route::patch('/admin/session-participants/{id}/privilege', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'updatePrivilege'])->name('admin.session-participants.update-privilege');
    Route::delete('/admin/session-participants/{id}', [\App\Http\Controllers\Admin\ExamSessionParticipantController::class, 'destroy'])->name('admin.session-participants.destroy');
    // Routes exclusively for Superadmin
    Route::middleware(\App\Http\Middleware\SuperAdminMiddleware::class)->group(function () {
        Route::resource('/admin/categories', CategoryController::class)->names('admin.categories');
        Route::resource('/admin/sub-categories', \App\Http\Controllers\Admin\SubCategoryController::class)->names('admin.sub-categories');
        Route::get('/admin/questions/kode-soal', [\App\Http\Controllers\Admin\QuestionBankController::class, 'kodeSoalOptions'])->name('admin.questions.kode-soal');
        Route::post('/admin/questions/upload-image', [\App\Http\Controllers\Admin\QuestionBankController::class, 'uploadImage'])->name('admin.questions.upload-image');
        Route::resource('/admin/questions', \App\Http\Controllers\Admin\QuestionBankController::class)->names('admin.questions');

        // Modul Quiz
        Route::get('/admin/quizzes/import/bank-soal', [\App\Http\Controllers\Admin\QuizController::class, 'importBankSoalView'])->name('admin.quizzes.import-view');
        Route::post('/admin/quizzes/import/bank-soal', [\App\Http\Controllers\Admin\QuizController::class, 'processImportBankSoal'])->name('admin.quizzes.import-process');
        Route::resource('/admin/quizzes', \App\Http\Controllers\Admin\QuizController::class)->names('admin.quizzes');
        Route::get('/admin/quiz-settings', [\App\Http\Controllers\Admin\QuizSettingController::class, 'index'])->name('admin.quiz-settings.index');
        Route::put('/admin/quiz-settings', [\App\Http\Controllers\Admin\QuizSettingController::class, 'update'])->name('admin.quiz-settings.update');
        Route::get('/admin/quiz-logs', [\App\Http\Controllers\Admin\QuizLogController::class, 'index'])->name('admin.quiz-logs.index');
        Route::get('/admin/quiz-logs/{id}', [\App\Http\Controllers\Admin\QuizLogController::class, 'show'])->name('admin.quiz-logs.show');
        
        // Admin Management of Participants (Users)
        Route::get('/admin/participants/all-basic', [\App\Http\Controllers\Admin\ParticipantController::class, 'allBasicParticipants'])->name('admin.participants.all-basic');
        Route::get('/admin/participants/bulk-report/sessions', [\App\Http\Controllers\Admin\ParticipantController::class, 'getBulkReportSessions'])->name('admin.participants.bulk-report-sessions');
        Route::post('/admin/participants/bulk-report/generate', [\App\Http\Controllers\Admin\ParticipantController::class, 'bulkGenerateReport'])->name('admin.participants.bulk-generate-report');
        Route::resource('/admin/participants', \App\Http\Controllers\Admin\ParticipantController::class)->names('admin.participants');
        
        // Presensi Mentor (khusus role admin_sesi)
        Route::get('/admin/participants/{id}/attendances', [\App\Http\Controllers\Admin\ParticipantController::class, 'attendances'])->name('admin.participants.attendances');
        Route::get('/admin/participants/{id}/attendances/export', [\App\Http\Controllers\Admin\ParticipantController::class, 'exportAttendances'])->name('admin.participants.attendances.export');

        // Cetak Raport
        Route::get('/admin/participants/{id}/report-sessions', [\App\Http\Controllers\Admin\ParticipantController::class, 'getReportSessions'])->name('admin.participants.report-sessions');
        Route::get('/admin/participants/{id}/report-history', [\App\Http\Controllers\Admin\ParticipantController::class, 'reportHistory'])->name('admin.participants.report-history');
        Route::post('/admin/participants/{id}/generate-report', [\App\Http\Controllers\Admin\ParticipantController::class, 'generateReport'])->name('admin.participants.generate-report');
        Route::get('/admin/report-cards/{id}/status', [\App\Http\Controllers\Admin\ParticipantController::class, 'reportStatus'])->name('admin.report-cards.status');
        Route::get('/admin/report-cards/{id}/view', [\App\Http\Controllers\Admin\ParticipantController::class, 'viewReport'])->name('admin.report-cards.view');
        Route::get('/admin/report-cards/{id}/print', [\App\Http\Controllers\Admin\ParticipantController::class, 'printReport'])->name('admin.report-cards.print');
        Route::post('/admin/report-cards/{id}/generate-ai-analysis', [\App\Http\Controllers\Admin\ParticipantController::class, 'generateAiAnalysis'])->name('admin.report-cards.generate-ai-analysis');
        Route::get('/admin/report-cards/{id}/ai-analysis-status', [\App\Http\Controllers\Admin\ParticipantController::class, 'aiAnalysisStatus'])->name('admin.report-cards.ai-analysis-status');

        // Modul Classroom
        Route::get('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'index'])->name('admin.classrooms.index');
        Route::get('/admin/classrooms/create', [\App\Http\Controllers\Admin\ClassroomController::class, 'create'])->name('admin.classrooms.create');
        Route::get('/admin/classrooms/users/search', [\App\Http\Controllers\Admin\ClassroomController::class, 'searchUsers'])->name('admin.classrooms.users.search');
        Route::get('/admin/classrooms/today-schedules', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'todaySchedules'])->name('admin.classrooms.today-schedules.index');
        Route::get('/admin/classrooms/attendances/export', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'exportRecap'])->name('admin.classrooms.attendances.export');
        Route::get('/admin/classrooms/attendances/preview', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'previewRecap'])->name('admin.classrooms.attendances.preview');
        Route::post('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'store'])->name('admin.classrooms.store');
        Route::get('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'show'])->name('admin.classrooms.show');
        Route::get('/admin/classrooms/{id}/edit', [\App\Http\Controllers\Admin\ClassroomController::class, 'edit'])->name('admin.classrooms.edit');
        Route::put('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'update'])->name('admin.classrooms.update');
        Route::delete('/admin/classrooms/{id}', [\App\Http\Controllers\Admin\ClassroomController::class, 'destroy'])->name('admin.classrooms.destroy');
        Route::patch('/admin/classrooms/{id}/toggle-status', [\App\Http\Controllers\Admin\ClassroomController::class, 'toggleStatus'])->name('admin.classrooms.toggle-status');

        // Manajemen Mentor & Siswa di dalam Classroom
        Route::post('/admin/classrooms/{id}/mentors', [\App\Http\Controllers\Admin\ClassroomController::class, 'addMentors'])->name('admin.classrooms.mentors.store');
        Route::patch('/admin/classrooms/{id}/mentors/{userId}/priority', [\App\Http\Controllers\Admin\ClassroomController::class, 'setPriorityMentor'])->name('admin.classrooms.mentors.priority');
        Route::delete('/admin/classrooms/{id}/mentors/{userId}', [\App\Http\Controllers\Admin\ClassroomController::class, 'removeMentor'])->name('admin.classrooms.mentors.destroy');
        Route::post('/admin/classrooms/{id}/students', [\App\Http\Controllers\Admin\ClassroomController::class, 'addStudents'])->name('admin.classrooms.students.store');
        Route::delete('/admin/classrooms/{id}/students/{userId}', [\App\Http\Controllers\Admin\ClassroomController::class, 'removeStudent'])->name('admin.classrooms.students.destroy');

        // Jadwal & Absensi Mentor Classroom (Superadmin)
        Route::get('/admin/classrooms/{id}/schedule', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'edit'])->name('admin.classrooms.schedule.edit');
        Route::put('/admin/classrooms/{id}/schedule', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'update'])->name('admin.classrooms.schedule.update');
        Route::post('/admin/classrooms/{id}/schedule/generate-today', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'generateToday'])->name('admin.classrooms.schedule.generate-today');
        Route::patch('/admin/classrooms/{classroomId}/attendances/{attendanceId}/mentor', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'updateAttendanceMentor'])->name('admin.classrooms.attendances.update-mentor');
        Route::get('/admin/classrooms/{classroomId}/attendances/{attendanceId}/edit', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'editAttendance'])->name('admin.classrooms.attendances.edit');
        Route::put('/admin/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'updateAttendance'])->name('admin.classrooms.attendances.update');
        Route::patch('/admin/classrooms/{classroomId}/attendances/{attendanceId}/pending', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'updatePendingAttendance'])->name('admin.classrooms.attendances.update-pending');
        Route::delete('/admin/classrooms/{classroomId}/attendances/{attendanceId}', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'destroyAttendance'])->name('admin.classrooms.attendances.destroy');
    });
});

