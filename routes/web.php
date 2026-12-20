<?php

use App\Http\Controllers\AttendanceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AttendanceController::class,'index'])->name('home');
Route::post('/', [AttendanceController::class,'action'])->name('actions');
Route::get('/headcount/modelo', [AttendanceController::class,'template'])
    ->middleware(['auth','can:manage-headcount'])->name('headcount.template');

Route::get('/relatorios/chamada/{format}', [AttendanceController::class,'exportAttendance'])
    ->whereIn('format',['excel','pdf'])->middleware(['auth','can:view-attendance'])->name('attendance.export');
