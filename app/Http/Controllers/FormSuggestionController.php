<?php

namespace App\Http\Controllers;

use App\Models\PcrForm;
use App\Support\Pcr\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A reviewer's note on one row of a form waiting for their review.
 */
class FormSuggestionController extends Controller
{
    public function __invoke(Request $request, PcrForm $form, Workflow $workflow): RedirectResponse
    {
        $input = $request->validate([
            'section' => ['required', 'string', 'max:50'],
            'index' => ['required', 'integer', 'min:0'],
            'text' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $workflow->suggest($form, $request->user(), $input['section'], (int) $input['index'], $input['text'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }
}
