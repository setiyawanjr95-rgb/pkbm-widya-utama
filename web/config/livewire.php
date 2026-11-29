<?php

// Hanya bagian yang diubah dari bawaan Livewire; sisanya tetap default paket.
return [

    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        // Bawaan Livewire 12 MB. Disamakan dengan batas server (PHP 64M, nginx 70M)
        // supaya materi PDF / paket H5P sampai 64 MB bisa diunggah.
        'rules' => ['required', 'file', 'max:65536'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 10,
        'cleanup' => true,
    ],

];
