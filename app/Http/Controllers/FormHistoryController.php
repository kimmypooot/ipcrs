<?php

namespace App\Http\Controllers;

use App\Models\FormRevision;
use App\Models\PcrForm;
use App\Support\Pcr\FormPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every time a form was submitted, returned, approved or completed, and the
 * form as it stood then. Read-only: a revision is never changed.
 */
class FormHistoryController extends Controller
{
    public function __invoke(Request $request, PcrForm $form): Response
    {
        $revisions = $form->revisions()->with('actor')->latest('id')->get();

        $selected = $request->integer('revision')
            ? $revisions->firstWhere('id', $request->integer('revision'))
            : $revisions->first();

        $snapshot = null;

        if ($selected instanceof FormRevision) {
            $snapshot = FormPresenter::detail($form, $request->user());
            $snapshot['data'] = $selected->data ?? [];
        }

        return Inertia::render('Forms/History', [
            'form' => FormPresenter::summary($form),
            'revisions' => $revisions->map(fn (FormRevision $r) => [
                'id' => $r->id,
                'event' => $r->event,
                'status' => $r->status,
                'actor' => $r->actor?->name,
                'at' => $r->created_at?->toIso8601String(),
            ])->all(),
            'selected' => $selected?->id,
            'snapshot' => $snapshot,
        ]);
    }
}
