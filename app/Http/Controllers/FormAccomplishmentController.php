<?php

namespace App\Http\Controllers;

use App\Models\PcrForm;
use App\Support\Pcr\Computed;
use App\Support\Pcr\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The second review of an IPCR: accomplishments, once the plan is approved.
 * Who may do what is PcrFormPolicy's (`editAccomplishment`, `submitAccomplishment`,
 * `approveAccomplishment`, `returnAccomplishment`); the rules about the form's state are Workflow's.
 */
class FormAccomplishmentController extends Controller
{
    public function __construct(private Workflow $workflow) {}

    public function save(Request $request, PcrForm $form): RedirectResponse
    {
        $input = $request->validate(['data' => ['required', 'array']]);

        return $this->attempt(function () use ($form, $input) {
            // The ratings are worked out first, so that saving the same rating twice is no change at all.
            $this->workflow->saveAccomplishment($form, Computed::apply($form->schema(), $input['data']));
        }, 'Saved.');
    }

    public function submit(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->submitAccomplishment($form, $request->user()), 'Accomplishments submitted for approval.');
    }

    public function approve(Request $request, PcrForm $form): RedirectResponse
    {
        $input = $request->validate(['comments' => ['nullable', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->workflow->approveAccomplishment($form, $request->user(), $input['comments'] ?? null), 'Accomplishments approved.');
    }

    public function return(Request $request, PcrForm $form): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->workflow->returnAccomplishment($form, $request->user(), $input['reason']), 'Accomplishments returned for revision.');
    }

    private function attempt(callable $move, string $done): RedirectResponse
    {
        try {
            $move();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $done);
    }
}
