<?php

use App\Http\Controllers\DownloadDatabaseExport;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/admin/database-export/{recipient}', DownloadDatabaseExport::class)
    ->whereNumber('recipient')
    ->middleware(['signed:relative', 'throttle:2,1'])
    ->name('admin.database-export');
