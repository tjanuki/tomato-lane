<?php

use App\Http\Controllers\Board\BoardController;
use App\Http\Controllers\Board\CopyTaskController;
use App\Http\Controllers\Board\MoveTaskController;
use App\Http\Controllers\Board\MoveTaskRightController;
use App\Http\Controllers\Board\SubTaskController;
use App\Http\Controllers\Board\TaskController;
use App\Http\Controllers\Timer\TimeEntryController;
use App\Http\Controllers\Timer\TimerController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('board', [BoardController::class, 'show'])->name('board');

    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::put('tasks/{task}/move', MoveTaskController::class)->name('tasks.move');
    Route::post('tasks/{task}/move-right', MoveTaskRightController::class)->name('tasks.move-right');
    Route::post('tasks/{task}/copy', CopyTaskController::class)->name('tasks.copy');

    Route::patch('subtasks/{subTask}', [SubTaskController::class, 'update'])->name('subtasks.update');

    Route::post('timer', [TimerController::class, 'start'])->name('timer.start');
    Route::put('timer/task', [TimerController::class, 'switchTask'])->name('timer.switch-task');
    Route::put('timer/mode', [TimerController::class, 'switchMode'])->name('timer.switch-mode');
    Route::delete('timer', [TimerController::class, 'stop'])->name('timer.stop');
    Route::post('timer/break', [TimerController::class, 'takeBreak'])->name('timer.take-break');
    Route::delete('timer/break', [TimerController::class, 'endBreak'])->name('timer.end-break');

    Route::get('time-entries', [TimeEntryController::class, 'index'])->name('time-entries.index');
    Route::get('time-entries/export', [TimeEntryController::class, 'export'])->name('time-entries.export');
    Route::post('time-entries', [TimeEntryController::class, 'store'])->name('time-entries.store');
    Route::put('time-entries/{timeEntry}', [TimeEntryController::class, 'update'])->name('time-entries.update');
    Route::delete('time-entries/{timeEntry}', [TimeEntryController::class, 'destroy'])->name('time-entries.destroy');
});

require __DIR__.'/settings.php';
