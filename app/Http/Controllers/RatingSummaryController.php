<?php

namespace App\Http\Controllers;

use App\Support\Pcr\RatingSummary;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Summary List of Individual Performance Ratings. A unit head sees their own unit; management
 * sees every division and field office.
 */
class RatingSummaryController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $year = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']])['year'] ?? now()->year;

        return Inertia::render('Reports/Ratings', ['summary' => RatingSummary::build($request->user(), (int) $year)]);
    }
}
