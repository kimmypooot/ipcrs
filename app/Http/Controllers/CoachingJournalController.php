<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CoachingEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Performance Monitoring and Coaching Journal (CSC MC No. 06, s. 2012, Annex H): what a division
 * or field office head did each quarter to monitor and coach their people. Unit heads keep their own;
 * management can read everyone's.
 */
class CoachingJournalController extends Controller
{
    public function index(Request $request): Response
    {
        $input = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100'], 'quarter' => ['nullable', 'integer', 'between:1,4']]);
        $year = (int) ($input['year'] ?? now()->year);
        $user = $request->user();
        $all = $user->atLeast(UserRole::Management);

        $entries = CoachingEntry::query()->with(['conductor', 'ratee', 'notedBy'])
            ->when(! $all, fn ($q) => $q->where('user_id', $user->id))
            ->where('year', $year)
            ->when(isset($input['quarter']), fn ($q) => $q->where('quarter', $input['quarter']))
            ->orderBy('quarter')->orderBy('held_on')->get();

        return Inertia::render('Journal/Index', [
            'year' => $year,
            'quarter' => $input['quarter'] ?? null,
            'all' => $all,
            'activities' => CoachingEntry::ACTIVITIES,
            'mechanisms' => CoachingEntry::MECHANISMS,
            'entries' => $entries->map(fn (CoachingEntry $e) => [
                'id' => $e->id,
                'quarter' => $e->quarter,
                'activity' => $e->activity,
                'mechanism' => $e->mechanism,
                'mechanism_other' => $e->mechanism_other,
                'held_on' => $e->held_on->toDateString(),
                'remarks' => $e->remarks,
                'conductor' => $e->conductor->name,
                'ratee' => $e->ratee?->name,
                'noted_by' => $e->notedBy?->name,
                'mine' => $e->user_id === $user->id,
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'activity' => ['required', Rule::in(array_keys(CoachingEntry::ACTIVITIES))],
            'mechanism' => ['required', Rule::in(array_keys(CoachingEntry::MECHANISMS))],
            'mechanism_other' => ['required_if:mechanism,other', 'nullable', 'string', 'max:255'],
            'held_on' => ['required', 'date', 'before_or_equal:today'],
            'ratee_id' => ['nullable', 'integer', 'exists:users,id'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $heldOn = Carbon::parse($input['held_on']);

        $entry = CoachingEntry::create([
            ...$input,
            'user_id' => $request->user()->id,
            'year' => (int) $heldOn->format('Y'),
            'quarter' => CoachingEntry::quarterOf($heldOn),
        ]);

        AuditLog::record('journal.create', $entry, request: $request);

        return back()->with('status', 'Journal entry added.');
    }

    public function destroy(Request $request, CoachingEntry $entry): RedirectResponse
    {
        abort_unless($entry->user_id === $request->user()->id, 403);

        $entry->delete();

        return back()->with('status', 'Entry removed.');
    }
}
