<?php

use App\Http\Controllers\Api\AppConfigController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ExamController;
use App\Http\Controllers\Api\ForumController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\TutorController;
use Illuminate\Support\Facades\Route;

// Tampilan app (nama, logo, warna, kontak) dari Pengaturan Website, tanpa login
Route::get('/app-config', AppConfigController::class)->middleware('throttle:240,1');

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// File kiriman tugas untuk dibuka tutor di browser HP: link bertanda tangan dari daftar kiriman.
Route::get('/tutor/submissions/{submission}/file', [TutorController::class, 'submissionFile'])
    ->middleware('signed:relative')->name('api.submission.file');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/password', [AuthController::class, 'changePassword']);

    Route::controller(StudentController::class)->group(function () {
        Route::get('/me', 'me');
        Route::put('/me', 'updateProfile');
        Route::get('/courses', 'courses');
        Route::get('/courses/{course}/materials', 'materials');
        Route::post('/materials/{material}/complete', 'completeMaterial');
        Route::get('/materials/{material}/quiz', 'quiz');
        Route::post('/materials/{material}/quiz', 'submitQuiz');
        Route::post('/materials/{material}/h5p-result', 'submitH5pResult');
        Route::get('/assignments', 'assignments');
        Route::post('/assignments/{assignment}/submit', 'submitAssignment');
        Route::get('/grades', 'grades');
        Route::get('/schedules', 'schedules');
        Route::post('/schedules/{schedule}/attendance', 'attend')->middleware('throttle:20,1');
        Route::post('/face', 'enrollFace')->middleware('throttle:10,1');
        Route::get('/attendance-recap', 'attendanceRecap');
        Route::get('/report-card', 'reportCard');
        Route::get('/announcements', 'announcements');
        Route::get('/timeline', 'timeline');
        Route::get('/notifications', 'notifications');
        Route::post('/notifications/read', 'readNotifications');
    });

    // Ujian berwaktu (CBT) warga belajar
    Route::controller(ExamController::class)->group(function () {
        Route::get('/exams', 'index');
        Route::post('/exams/{exam}/start', 'start')->middleware('throttle:20,1');
        Route::get('/exam-attempts/{attempt}', 'show');
        Route::post('/exam-attempts/{attempt}/answers', 'save')->middleware('throttle:120,1');
        Route::post('/exam-attempts/{attempt}/submit', 'submit');
        Route::get('/exam-attempts/{attempt}/review', 'review');
    });

    // Mode tutor (akun tutor/admin)
    // Forum diskusi per mapel (warga belajar + tutor/admin)
    Route::controller(ForumController::class)->group(function () {
        Route::get('/forum/courses', 'forumCourses');
        Route::get('/courses/{course}/topics', 'index');
        Route::post('/courses/{course}/topics', 'store')->middleware('throttle:20,1');
        Route::get('/topics/{topic}', 'show');
        Route::delete('/topics/{topic}', 'destroy');
        Route::post('/topics/{topic}/replies', 'reply')->middleware('throttle:30,1');
        Route::post('/topics/{topic}/moderate', 'moderate');
        Route::delete('/replies/{reply}', 'destroyReply');
        Route::post('/replies/{reply}/answer', 'markAnswer');
    });

    Route::prefix('tutor')->controller(TutorController::class)->group(function () {
        Route::get('/me', 'me');
        Route::get('/courses', 'courses');
        Route::get('/courses/{course}/students', 'students');
        Route::get('/courses/{course}/materials', 'materials');
        Route::post('/courses/{course}/materials', 'storeMaterial');
        Route::post('/materials/{material}', 'updateMaterial');
        Route::delete('/materials/{material}', 'destroyMaterial');
        Route::get('/courses/{course}/assignments', 'assignments');
        Route::post('/courses/{course}/assignments', 'storeAssignment');
        Route::post('/assignments/{assignment}', 'updateAssignment');
        Route::delete('/assignments/{assignment}', 'destroyAssignment');
        Route::get('/assignments/{assignment}/submissions', 'submissions');
        Route::post('/submissions/{submission}/grade', 'grade');
        Route::get('/schedules', 'schedules');
        Route::get('/schedules/{schedule}/attendance', 'attendance');
        Route::post('/schedules/{schedule}/attendance', 'saveAttendance');
        Route::get('/courses/{course}/attendance-recap', 'attendanceRecap');
        Route::get('/announcements', 'announcements');
        Route::post('/announcements', 'storeAnnouncement');
        Route::delete('/announcements/{announcement}', 'destroyAnnouncement');
    });
});
