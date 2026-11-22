<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PcrForm;
use App\Support\Pcr\CopyForm;
use App\Support\Pcr\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * "Copy from": a new draft of your own, started from a form you can read.
 */
class FormCopyController extends Controller
{
    public function __invoke(Request $request, PcrForm $form, CopyForm $copy): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->can('view', $form) && $user->can('create', [PcrForm::class, $form->kind()]), 403);

        $input = $request->validate([
            'mode' => ['required', Rule::in(['target', 'accomplishment'])],
            'period_name' => ['required', Rule::in(PcrForm::PERIODS)],
            'period_start' => ['required_if:period_name,Custom', 'nullable', 'date'],
            'period_end' => ['required_if:period_name,Custom', 'nullable', 'date', 'after_or_equal:period_start'],
        ]);

        Period::validate($input['period_name'], $input['period_start'] ?? null, $input['period_end'] ?? null);

        try {
            $new = $copy->copy($form, $user, $input);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::record('form.copy', $new, after: ['from' => $form->id, 'mode' => $input['mode']], request: $request);

        return redirect()->route('forms.edit', $new)->with('status', 'Copied as a new draft.');
    }
}
