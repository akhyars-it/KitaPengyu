<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\VerifyNewEmailController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\HouseController;
use App\Http\Controllers\HouseMemberController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentQrController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecurringSeriesController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
});

Route::middleware('guest')->group(function () {
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
});

// Serves both sign-in (guests) and re-authentication (signed-in, Google-only
// users confirming a sensitive action), so Google needs one redirect URI.
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
Route::get('/auth/google/confirm', [GoogleAuthController::class, 'confirm'])->middleware('auth')->name('auth.google.confirm');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/avatars/{user}', AvatarController::class)->name('avatars.show');
    Route::get('/profile/email/verify/{id}/{hash}', VerifyNewEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('profile.email.verify');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    Route::middleware('house.none')->group(function () {
        Route::get('/onboarding', OnboardingController::class)->name('onboarding');
        Route::post('/houses', [HouseController::class, 'store'])->name('houses.store');
        Route::post('/houses/join', [HouseController::class, 'join'])->name('houses.join');
    });

    Route::middleware('house.active')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('/expenses/create', [ExpenseController::class, 'create'])->middleware('house.admin')->name('expenses.create');
        Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');

        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('/participants/{participant}/mark-paid', [PaymentController::class, 'markPaid'])->name('payments.mark-paid');

        Route::get('/documents/{type}/{id}', DocumentController::class)
            ->whereIn('type', [DocumentController::EXPENSE_RECEIPT, DocumentController::PAYMENT_PROOF])
            ->whereNumber('id')
            ->name('documents.show');

        Route::get('/house/payment-qr', PaymentQrController::class)->name('house.payment-qr');

        Route::get('/housemates', [HouseMemberController::class, 'index'])->name('housemates.index');
        Route::get('/deposits', [DepositController::class, 'index'])->name('deposits.index');
        Route::get('/deposits/{deposit}/receipt', [DepositController::class, 'receipt'])->name('deposits.receipt');
        Route::get('/recurring', [RecurringSeriesController::class, 'index'])->name('recurring.index');
        Route::post('/house/leave', [HouseController::class, 'leave'])->name('house.leave');

        Route::middleware('house.admin')->group(function () {
            Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
            Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
            Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
            Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

            Route::post('/recurring', [RecurringSeriesController::class, 'store'])->name('recurring.store');
            Route::patch('/recurring/{recurringSeries}', [RecurringSeriesController::class, 'update'])->name('recurring.update');
            Route::post('/recurring/{recurringSeries}/pause', [RecurringSeriesController::class, 'pause'])->name('recurring.pause');
            Route::post('/recurring/{recurringSeries}/resume', [RecurringSeriesController::class, 'resume'])->name('recurring.resume');
            Route::post('/recurring/{recurringSeries}/stop', [RecurringSeriesController::class, 'stop'])->name('recurring.stop');

            Route::post('/participants/{participant}/confirm', [PaymentController::class, 'confirm'])->name('payments.confirm');
            Route::post('/participants/{participant}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
            Route::post('/participants/{participant}/mark-inactive-paid', [PaymentController::class, 'markInactivePaid'])->name('payments.mark-inactive-paid');

            Route::patch('/housemates/{member}', [HouseMemberController::class, 'update'])->name('housemates.update');
            Route::delete('/housemates/{member}', [HouseMemberController::class, 'destroy'])->name('housemates.destroy');
            Route::post('/house/transfer-admin', [HouseMemberController::class, 'transfer'])->name('house.transfer-admin');

            Route::get('/house/settings', [HouseController::class, 'settings'])->name('house.settings');
            Route::patch('/house/settings', [HouseController::class, 'update'])->name('house.update');
            Route::post('/house/code/regenerate', [HouseController::class, 'regenerateCode'])->name('house.code.regenerate');
            Route::post('/house/code/disable', [HouseController::class, 'disableCode'])->name('house.code.disable');
            Route::post('/house/code/enable', [HouseController::class, 'enableCode'])->name('house.code.enable');

            Route::post('/deposits', [DepositController::class, 'store'])->name('deposits.store');
            Route::patch('/deposits/{deposit}', [DepositController::class, 'update'])->name('deposits.update');
            Route::post('/deposits/{deposit}/deductions', [DepositController::class, 'storeDeduction'])->name('deposits.deductions.store');
            Route::post('/deposits/{deposit}/refund', [DepositController::class, 'refund'])->name('deposits.refund');
            Route::post('/deposits/{deposit}/forfeit', [DepositController::class, 'forfeit'])->name('deposits.forfeit');
        });
    });
});

require __DIR__.'/auth.php';
