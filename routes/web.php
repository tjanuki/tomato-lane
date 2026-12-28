<?php

use App\Http\Controllers\Board\BoardController;
use App\Http\Controllers\Board\ColumnController;
use App\Http\Controllers\Board\CopyTaskController;
use App\Http\Controllers\Board\MoveTaskController;
use App\Http\Controllers\Board\MoveTaskRightController;
use App\Http\Controllers\Board\ProjectController;
use App\Http\Controllers\Board\SubTaskController;
use App\Http\Controllers\Board\TaskController;
use App\Http\Controllers\Reports\DashboardController;
use App\Http\Controllers\Reports\EstimateController;
use App\Http\Controllers\Reports\MonthPlanController;
use App\Http\Controllers\Reports\PomodoroStatsController;
use App\Http\Controllers\Reports\TaskListController;
use App\Http\Controllers\Timer\TimeEntryController;
use App\Http\Controllers\Timer\TimerController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', ['canRegister' => Features::enabled(Features::registration())])->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('estimates', [EstimateController::class, 'index'])->name('estimates.index');
    Route::put('estimates', [EstimateController::class, 'update'])->name('estimates.update');
    Route::get('estimates/plan', [MonthPlanController::class, 'show'])->name('estimates.plan.show');
    Route::post('estimates/plan', [MonthPlanController::class, 'store'])->name('estimates.plan.store');
    Route::get('pomodoro-stats', PomodoroStatsController::class)->name('pomodoro-stats');

    Route::get('board', [BoardController::class, 'show'])->name('board');

    Route::get('tasks', TaskListController::class)->name('tasks.index');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::put('tasks/{task}/move', MoveTaskController::class)->name('tasks.move');
    Route::post('tasks/{task}/move-right', MoveTaskRightController::class)->name('tasks.move-right');
    Route::post('tasks/{task}/copy', CopyTaskController::class)->name('tasks.copy');

    Route::post('tasks/{task}/subtasks', [SubTaskController::class, 'store'])->name('subtasks.store');
    Route::patch('subtasks/{subTask}', [SubTaskController::class, 'update'])->name('subtasks.update');
    Route::delete('subtasks/{subTask}', [SubTaskController::class, 'destroy'])->name('subtasks.destroy');

    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::post('columns', [ColumnController::class, 'store'])->name('columns.store');
    Route::put('columns/order', [ColumnController::class, 'reorder'])->name('columns.reorder');
    Route::put('columns/{column}', [ColumnController::class, 'update'])->name('columns.update');
    Route::delete('columns/{column}', [ColumnController::class, 'destroy'])->name('columns.destroy');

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
