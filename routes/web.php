<?php

use App\Http\Controllers\Auth\ImisSsoController;
use App\Http\Controllers\Auth\ImisSsoLogoutController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\CoachingJournalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DevelopmentPlanController;
use App\Http\Controllers\FormAccomplishmentController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormCopyController;
use App\Http\Controllers\FormExportController;
use App\Http\Controllers\FormHistoryController;
use App\Http\Controllers\FormReportController;
use App\Http\Controllers\FormSignoffController;
use App\Http\Controllers\FormSuggestionController;
use App\Http\Controllers\FunctionController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RatingSummaryController;
use App\Http\Controllers\StandardController;
use App\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
});

// Not under `guest`: a token from IMIS is a new sign-in that replaces any
// session the browser still holds (see ImisSsoController).
Route::get('/sso', [ImisSsoController::class, 'show'])->middleware('throttle:30,1')->name('sso');
Route::post('/sso', [ImisSsoController::class, 'store'])->middleware('throttle:30,1')->name('sso.store');

// IMIS signs the person out of IPCRS when they sign out of IMIS.
Route::post('/sso/logout', ImisSsoLogoutController::class)->middleware('throttle:60,1')->name('sso.logout');

Route::middleware('auth')->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    // The lists: forms I own, forms I review, every form.
    Route::get('/forms/{scope}', [FormController::class, 'index'])->whereIn('scope', ['mine', 'review', 'monitor'])->name('forms.index');
    Route::get('/forms/{scope}/report', FormReportController::class)->whereIn('scope', ['mine', 'review', 'monitor'])->name('forms.report');
    Route::post('/forms', [FormController::class, 'store'])->name('forms.store');

    Route::prefix('/forms/{form}')->whereNumber('form')->group(function () {
        Route::get('/', [FormController::class, 'show'])->withTrashed()->can('view', 'form')->name('forms.show');
        Route::get('/print', [FormController::class, 'print'])->withTrashed()->can('view', 'form')->name('forms.print');
        Route::get('/edit', [FormController::class, 'edit'])->can('edit', 'form')->name('forms.edit');
        Route::put('/', [FormController::class, 'update'])->can('update', 'form')->name('forms.update');

        Route::put('/accomplishment', [FormAccomplishmentController::class, 'save'])->can('editAccomplishment', 'form')->name('forms.accomplishment.save');
        Route::post('/accomplishment/submit', [FormAccomplishmentController::class, 'submit'])->can('submitAccomplishment', 'form')->name('forms.accomplishment.submit');
        Route::post('/accomplishment/approve', [FormAccomplishmentController::class, 'approve'])->can('approveAccomplishment', 'form')->name('forms.accomplishment.approve');
        Route::post('/accomplishment/return', [FormAccomplishmentController::class, 'return'])->can('returnAccomplishment', 'form')->name('forms.accomplishment.return');
        Route::post('/submit', [FormController::class, 'submit'])->can('submit', 'form')->name('forms.submit');
        Route::get('/history', FormHistoryController::class)->withTrashed()->can('view', 'form')->name('forms.history');
        Route::get('/export/{format}', FormExportController::class)->whereIn('format', ['pdf', 'xlsx'])->withTrashed()->can('view', 'form')->name('forms.export');
        Route::put('/development-plan', DevelopmentPlanController::class)->can('manageDevelopmentPlan', 'form')->name('forms.development-plan');
        Route::post('/commit', [FormSignoffController::class, 'commit'])->can('commit', 'form')->name('forms.commit');
        Route::post('/acknowledge', [FormSignoffController::class, 'acknowledge'])->can('acknowledge', 'form')->name('forms.acknowledge');
        Route::post('/suggestions', FormSuggestionController::class)->can('approve', 'form')->name('forms.suggest');
        Route::post('/copy', FormCopyController::class)->withTrashed()->name('forms.copy');
        Route::post('/approve', [FormController::class, 'approve'])->can('approve', 'form')->name('forms.approve');
        Route::post('/return', [FormController::class, 'return'])->can('return', 'form')->name('forms.return');
        Route::post('/complete', [FormController::class, 'complete'])->can('complete', 'form')->name('forms.complete');
        Route::post('/cascade', [FormController::class, 'cascade'])->can('cascade', 'form')->name('forms.cascade');
        Route::post('/recascade', [FormController::class, 'recascade'])->can('recascade', 'form')->name('forms.recascade');
        Route::post('/archive', [FormController::class, 'archive'])->can('archive', 'form')->name('forms.archive');
        Route::delete('/', [FormController::class, 'destroy'])->can('delete', 'form')->name('forms.destroy');
    });
    Route::post('/forms/{form}/restore', [FormController::class, 'restore'])->whereNumber('form')->name('forms.restore');

    // Performance monitoring and coaching journal (SPMS Annex H): unit heads keep it, management reads it all.
    Route::middleware('can:review')->group(function () {
        Route::get('/journal', [CoachingJournalController::class, 'index'])->name('journal.index');
        Route::post('/journal', [CoachingJournalController::class, 'store'])->name('journal.store');
        Route::delete('/journal/{entry}', [CoachingJournalController::class, 'destroy'])->whereNumber('entry')->name('journal.destroy');
    });

    Route::get('/reports/ratings', RatingSummaryController::class)->middleware('can:ratings')->name('reports.ratings');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification')->name('notifications.read');

    // What the editor asks for while typing.
    Route::get('/lookup/people', [LookupController::class, 'people'])->middleware('throttle:60,1')->name('lookup.people');
    Route::post('/lookup/people', [LookupController::class, 'adopt'])->middleware('throttle:30,1')->name('lookup.adopt');
    Route::get('/lookup/standards', [LookupController::class, 'standards'])->middleware('throttle:60,1')->name('lookup.standards');

    // Administrators.
    Route::middleware('can:administer')->group(function () {
        Route::get('/admin/templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('/admin/templates', [TemplateController::class, 'store'])->name('templates.store');

        Route::prefix('/admin/templates/{template}')->whereNumber('template')->group(function () {
            Route::get('/', [TemplateController::class, 'show'])->name('templates.show');
            Route::put('/', [TemplateController::class, 'update'])->name('templates.update');
            Route::delete('/', [TemplateController::class, 'destroy'])->name('templates.destroy');
            Route::post('/copy', [TemplateController::class, 'copy'])->name('templates.copy');
            Route::post('/activate', [TemplateController::class, 'activate'])->name('templates.activate');
            Route::post('/headers', [TemplateController::class, 'saveHeaderField'])->name('templates.headers.save');
            Route::put('/headers/order', [TemplateController::class, 'reorderHeaders'])->name('templates.headers.order');
            Route::delete('/headers/{key}', [TemplateController::class, 'deleteHeaderField'])->name('templates.headers.delete');
            Route::post('/fields', [TemplateController::class, 'saveField'])->name('templates.fields.save');
            Route::put('/fields/order', [TemplateController::class, 'reorder'])->name('templates.fields.order');
            Route::delete('/fields/{key}', [TemplateController::class, 'deleteField'])->name('templates.fields.delete');
            Route::post('/fields/{key}/sub', [TemplateController::class, 'saveSubField'])->name('templates.sub.save');
            Route::delete('/fields/{key}/sub/{sub}', [TemplateController::class, 'deleteSubField'])->name('templates.sub.delete');
            Route::post('/formula-check', [TemplateController::class, 'checkFormula'])->name('templates.formula');
        });

        Route::get('/admin/standards', [StandardController::class, 'index'])->name('standards.index');
        Route::post('/admin/standards', [StandardController::class, 'store'])->name('standards.store');
        Route::put('/admin/standards/{standard}', [StandardController::class, 'update'])->whereNumber('standard')->name('standards.update');
        Route::post('/admin/standards/{standard}/toggle', [StandardController::class, 'toggle'])->whereNumber('standard')->name('standards.toggle');
        Route::delete('/admin/standards/{standard}', [StandardController::class, 'destroy'])->whereNumber('standard')->name('standards.destroy');

        Route::get('/admin/functions', [FunctionController::class, 'index'])->name('functions.index');
        Route::post('/admin/functions', [FunctionController::class, 'store'])->name('functions.store');
        Route::put('/admin/functions/{function}', [FunctionController::class, 'update'])->whereNumber('function')->name('functions.update');
        Route::delete('/admin/functions/{function}', [FunctionController::class, 'destroy'])->whereNumber('function')->name('functions.destroy');
    });
});
