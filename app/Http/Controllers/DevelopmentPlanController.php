<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DevelopmentPlan;
use App\Models\PcrForm;
use App\Support\Pcr\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Keeps the Professional Development Plan (CSC MC No. 06, s. 2012, Annex K) of an employee whose final
 * rating is Unsatisfactory or Poor. The supervisor writes it and the employee is told.
 */
class DevelopmentPlanController extends Controller
{
    public function __invoke(Request $request, PcrForm $form, Workflow $workflow): RedirectResponse
    {
        $input = $request->validate([
            'aim' => ['nullable', 'string', 'max:2000'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'target_date' => ['nullable', 'date'],
            'review_date' => ['nullable', 'date', 'after_or_equal:target_date'],
            'achieved_date' => ['nullable', 'date'],
            'task' => ['nullable', 'string', 'max:2000'],
            'outcome' => ['nullable', 'string', 'max:2000'],
            'comments' => ['nullable', 'string', 'max:2000'],
            'next_step' => ['nullable', 'string', 'max:2000'],
            'notice_given_on' => ['nullable', 'date'],
        ]);

        $existing = $form->developmentPlan;
        $plan = DevelopmentPlan::updateOrCreate(['pcr_form_id' => $form->id], [...$input, 'created_by' => $existing?->created_by ?? $request->user()->id]);

        if ($existing === null) {
            $workflow->notify($form, $form->user_id, 'development_plan', 'A professional development plan was prepared for you. Your supervisor will discuss it with you.');
        }

        AuditLog::record($existing === null ? 'form.development_plan.create' : 'form.development_plan.update', $plan, request: $request);

        return back()->with('status', 'Development plan saved.');
    }
}
