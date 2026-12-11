<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoansController;
use App\Http\Controllers\UsersController;

Route::get('/', [AuthController::class, 'home'])->name('home');

// AUTH (protegido contra fuerza bruta con throttle en POST /login)
Route::get('/login',          [AuthController::class, 'showLogin'])->name('login');
Route::post('/login',         [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');
Route::post('/logout',        [AuthController::class, 'logout'])->name('logout');
Route::get('/session/status', [AuthController::class, 'sessionStatus'])->name('session.status');

// ══════════════════════════════════════════════════════════════════
// ÁREA OPERATIVA — ADMIN y USER (cobrador)
// ══════════════════════════════════════════════════════════════════
Route::middleware(['mybank.auth'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Clientes — consulta, alta y edición (acotados por rol/asignación en FastAPI)
    Route::get('/clients',              [ClientsController::class, 'index'])->name('clients.index');
    Route::post('/clients',             [ClientsController::class, 'store'])->name('clients.store');
    Route::get('/clients/{clientId}',   [ClientsController::class, 'show'])->whereNumber('clientId')->name('clients.show');
    Route::patch('/clients/{clientId}', [ClientsController::class, 'update'])->whereNumber('clientId')->name('clients.update');

    // Préstamos y cobros
    Route::get('/loans',                                        [LoansController::class, 'index'])->name('loans.index');
    Route::get('/loans/create',                                 [LoansController::class, 'create'])->name('loans.create');
    Route::post('/loans',                                       [LoansController::class, 'store'])->name('loans.store');
    Route::get('/loans/{loanId}',                               [LoansController::class, 'show'])->whereNumber('loanId')->name('loans.show');
    Route::post('/loans/{loanId}/pay',                          [LoansController::class, 'pay'])->whereNumber('loanId')->name('loans.pay');
    Route::post('/loans/{loanId}/surcharges/{surchargeId}/pay', [LoansController::class, 'paySurcharge'])->whereNumber(['loanId', 'surchargeId'])->name('loans.surcharge.pay');
    Route::get('/loans/{loanId}/ticket',                        [LoansController::class, 'ticket'])->whereNumber('loanId')->name('loans.ticket');
    Route::get('/loans/{loanId}/ticket/pdf',                    [LoansController::class, 'ticketPdf'])->whereNumber('loanId')->name('loans.ticket.pdf');
});

// ══════════════════════════════════════════════════════════════════
// ÁREA EXCLUSIVA ADMIN — solo ADMIN puede ejecutar estas acciones
// ══════════════════════════════════════════════════════════════════
Route::middleware(['mybank.auth', 'mybank.admin_only'])->group(function () {

    // Acciones administrativas sobre clientes y préstamos
    Route::delete('/clients/{clientId}',        [ClientsController::class, 'destroy'])->whereNumber('clientId')->name('clients.destroy');
    Route::post('/clients/{clientId}/assign',   [ClientsController::class, 'assign'])->whereNumber('clientId')->name('clients.assign');
    Route::post('/loans/{loanId}/surcharge',    [LoansController::class, 'storeSurcharge'])->whereNumber('loanId')->name('loans.surcharge');

    // Usuarios (Cobradores)
    Route::get('/users',                          [UsersController::class, 'index'])->name('users.index');
    Route::post('/users',                         [UsersController::class, 'store'])->name('users.store');
    Route::patch('/users/{userId}',               [UsersController::class, 'update'])->whereNumber('userId')->name('users.update');
    Route::patch('/users/{userId}/toggle',        [UsersController::class, 'toggleActive'])->whereNumber('userId')->name('users.toggle');
    Route::delete('/users/{userId}',              [UsersController::class, 'destroy'])->whereNumber('userId')->name('users.destroy');
    Route::post('/users/{userId}/reset-password', [UsersController::class, 'resetPassword'])->whereNumber('userId')->name('users.reset-password');

    // Auditoría transaccional
    Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');
});
