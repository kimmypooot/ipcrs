<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PcrForm;
use App\Support\Pcr\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The ratee's two sign-offs on their own IPCR: committing to the targets agreed with them, and
 * confirming the assessment was discussed with them. Who may sign is PcrFormPolicy's
 * (`commit`, `acknowledge`); the state rules are Workflow's.
 */
class FormSignoffController extends Controller
{
    public function __construct(private Workflow $workflow) {}

    public function commit(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt($request, $form, fn () => $this->workflow->commit($form, $request->user()), 'form.commit', 'You committed to these targets.');
    }

    public function acknowledge(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt($request, $form, fn () => $this->workflow->acknowledge($form, $request->user()), 'form.discussed', 'Thank you. Your confirmation was recorded.');
    }

    private function attempt(Request $request, PcrForm $form, callable $move, string $audit, string $done): RedirectResponse
    {
        try {
            $move();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::record($audit, $form, request: $request);

        return back()->with('status', $done);
    }
}
