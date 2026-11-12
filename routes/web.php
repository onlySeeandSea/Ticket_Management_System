<?php

use App\Enums\Permission;
use App\Http\Controllers\PrintController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

/*
| Public (no login): account-access requests from people who are locked out,
| and status tracking with transaction number + tracking code.
| Rate limits are enforced inside the components.
*/
Route::livewire('account-help', 'pages::guest.account-help')->name('guest.account-help');
Route::livewire('track', 'pages::guest.track')->name('guest.track');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    /*
    | Requesters: online Transactions Form and their own requests.
    */
    Route::middleware('can:'.Permission::TicketsCreate->value)->group(function () {
        Route::livewire('requests', 'pages::tickets.index')->name('tickets.mine');
        Route::livewire('requests/new', 'pages::tickets.create')->name('tickets.create');
    });

    /*
    | MIS: transaction lists and walk-in encoding.
    */
    Route::livewire('transactions', 'pages::tickets.index')
        ->middleware('can:'.Permission::TicketsViewQueue->value)
        ->name('tickets.index');
    Route::livewire('transactions/walk-in', 'pages::tickets.walk-in')
        ->middleware('can:'.Permission::TicketsClaim->value)
        ->name('tickets.walk-in');

    // Single transaction (TicketPolicy decides who may see it).
    Route::livewire('t/{ticket}', 'pages::tickets.show')->name('tickets.show');
    Route::get('t/{ticket}/print', [PrintController::class, 'transactionForm'])->name('tickets.print');

    /*
    | Clients' Login Sheet.
    */
    Route::middleware('can:'.Permission::LoginSheetView->value)->prefix('reports/login-sheet')->name('reports.login-sheet')->group(function () {
        Route::livewire('/', 'pages::reports.login-sheet');
        Route::get('print', [PrintController::class, 'loginSheet'])->name('.print');
        Route::get('export.csv', [PrintController::class, 'loginSheetCsv'])->name('.csv');
    });

    /*
    | Administration. Authorization is enforced here (route middleware) AND
    | inside every Livewire action, since Livewire actions are separate requests.
    */
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:'.Permission::UsersManage->value)->group(function () {
            Route::livewire('users', 'pages::admin.users.index')->name('users.index');
            Route::livewire('users/create', 'pages::admin.users.form')->name('users.create');
            Route::livewire('users/{user}/edit', 'pages::admin.users.form')->name('users.edit');
        });

        Route::livewire('roles', 'pages::admin.roles')
            ->middleware('can:'.Permission::RolesManage->value)
            ->name('roles');

        Route::livewire('departments', 'pages::admin.departments')
            ->middleware('can:'.Permission::DepartmentsManage->value)
            ->name('departments');
    });
});

require __DIR__.'/settings.php';
