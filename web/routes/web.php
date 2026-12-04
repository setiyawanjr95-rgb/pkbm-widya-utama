<?php

use App\Http\Controllers\FacePhotoController;
use App\Http\Controllers\H5pPlayerController;
use App\Http\Controllers\ReportCardPrintController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SubmissionDownloadController;
use Illuminate\Support\Facades\Route;

Route::controller(SiteController::class)->name('site.')->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/profil', 'profile')->name('profile');
    Route::get('/program', 'programs')->name('programs');
    Route::get('/program/{program}', 'program')->name('program');
    Route::get('/berita', 'posts')->name('posts');
    Route::get('/berita/{post}', 'post')->name('post');
    Route::get('/galeri', 'gallery')->name('gallery');
    Route::get('/kontak', 'contact')->name('contact');
    Route::get('/pendaftaran', 'registerForm')->name('register');
    Route::post('/pendaftaran', 'register')->middleware('throttle:5,1')->name('register.store');
    Route::get('/pendaftaran/berhasil', 'registerDone')->name('register.done');
});

Route::get('/admin/submissions/{submission}/download', SubmissionDownloadController::class)
    ->middleware('auth')
    ->name('submissions.download');

// Foto wajah warga belajar (acuan & selfie absen), khusus admin/tutor
Route::get('/admin/rapor/cetak', ReportCardPrintController::class)->middleware('auth')->name('report-cards.print');

Route::middleware('auth')->controller(FacePhotoController::class)->group(function () {
    Route::get('/admin/faces/{student}', 'reference')->name('faces.reference');
    Route::get('/admin/attendance-selfies/{attendance}', 'selfie')->name('faces.selfie');
});

// Pemutar materi H5P untuk app (WebView / iframe)
Route::get('/h5p/{material}', H5pPlayerController::class)->name('h5p.player');
