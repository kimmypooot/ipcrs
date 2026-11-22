<?php

use App\Http\Controllers\Api\ImisSummaryController;
use Illuminate\Support\Facades\Route;

// The IMIS Executive Dashboard feed (new-imis docs/executive-feed.md).
Route::get('/imis/summary', ImisSummaryController::class)->middleware('throttle:30,1')->name('api.imis.summary');
