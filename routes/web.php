<?php

use App\Http\Controllers\Projects\ProjectAppController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'spa')->name('home');
Route::view('setup', 'spa')->name('setup');
Route::view('account', 'spa')->name('account');
Route::view('auth/forgot-password', 'spa')->name('spa.password.request');
Route::view('auth/reset-password', 'spa')->name('spa.password.reset');
Route::view('workspaces/{workspace}/settings', 'spa')->name('workspaces.settings');
Route::view('workspaces/{workspace}/worklogs', 'spa')->name('workspaces.worklogs');

Route::get('projects/{project}/board', ProjectAppController::class)
    ->name('projects.board');

Route::get('projects/{project}/backlog', ProjectAppController::class)
    ->name('projects.backlog');

Route::get('projects/{project}/list', ProjectAppController::class)
    ->name('projects.list');

Route::get('projects/{project}/epics', ProjectAppController::class)
    ->name('projects.epics');

Route::get('projects/{project}/reports', ProjectAppController::class)
    ->name('projects.reports');

Route::get('projects/{project}/issues/{issue}', ProjectAppController::class)
    ->name('spa.projects.issues.show');

Route::get('projects/{project}/settings', ProjectAppController::class)
    ->name('projects.settings');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
