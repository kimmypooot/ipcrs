<?php

namespace App\Http\Controllers;

use App\Enums\FormKind;
use App\Models\PcrForm;
use App\Models\PcrNotification;
use App\Models\User;
use App\Support\Pcr\FormPresenter;
use App\Support\Pcr\Rating;
use App\Support\Pcr\Weights;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $mine = PcrForm::query()->where('user_id', $user->id);
        $reviewable = $this->reviewable($user);

        return Inertia::render('Dashboard', [
            'counts' => [
                'mine' => (clone $mine)->count(),
                'draft' => (clone $mine)->where('status', 'draft')->count(),
                'returned' => (clone $mine)->where(fn ($q) => $q->where('status', 'returned')->orWhere('accomplishment_status', 'returned'))->count(),
                'approved' => (clone $mine)->whereIn('status', ['approved', 'completed'])->count(),
                'to_review' => $user->can('review') ? (clone $reviewable)->count() : null,
            ],
            'mine' => (clone $mine)->with(['template.type', 'owner'])->latest('updated_at')->limit(6)->get()
                ->map(fn (PcrForm $f) => FormPresenter::summary($f))->all(),
            'current' => $this->current($user),
            'my_status' => (clone $mine)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all(),
            'activity' => $user->pcrNotifications()->latest('id')->limit(8)->get()->map(fn (PcrNotification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'message' => $n->message,
                'form_id' => $n->pcr_form_id,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'to_review' => $user->can('review')
                ? (clone $reviewable)->with(['template.type', 'owner'])->oldest('submitted_at')->limit(6)->get()
                    ->map(fn (PcrForm $f) => FormPresenter::summary($f))->all()
                : [],
            'team' => $user->can('review') ? $this->team($user) : null,
            'office' => $user->can('monitor') ? $this->officeProgress() : null,
        ]);
    }

    /**
     * Forms waiting on this person: a plan to approve, or accomplishments to approve.
     *
     * @return Builder<PcrForm>
     */
    private function reviewable(User $user): Builder
    {
        return PcrForm::query()->awaitingApprovalOf($user);
    }

    /**
     * The person's own IPCR for the year (the latest), with where it is in the process and its rating so far.
     *
     * @return array<string, mixed>|null
     */
    private function current(User $user): ?array
    {
        $form = PcrForm::query()->where('user_id', $user->id)->ofKind(FormKind::Ipcr)
            ->with(['template.type', 'owner', 'supervisor'])->orderByDesc('period_start')->orderByDesc('id')->first();

        if ($form === null) {
            return null;
        }

        $rating = Rating::finalAverage($form->data ?? [], $form->schema(), Weights::distribution());

        return [
            ...FormPresenter::summary($form),
            'reviewer' => $form->supervisor?->name,
            'can_commit' => $user->can('commit', $form),
            'can_acknowledge' => $user->can('acknowledge', $form),
            'rating' => $rating,
            'adjectival' => Rating::adjectival($rating),
        ];
    }

    /**
     * How the people whose forms came from this person's are getting on.
     *
     * @return array<string, mixed>
     */
    private function team(User $user): array
    {
        $children = PcrForm::query()->whereHas('parent', fn ($p) => $p->where('user_id', $user->id));

        $plans = (clone $children)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all();
        $accomplishments = (clone $children)->where('status', 'approved')->selectRaw('accomplishment_status, count(*) as total')
            ->groupBy('accomplishment_status')->pluck('total', 'accomplishment_status')->map(fn ($n) => (int) $n)->all();

        $total = array_sum($plans);

        return [
            'people' => (clone $children)->distinct('user_id')->count('user_id'),
            'plans' => $plans,
            'accomplishments' => $accomplishments,
            // What the unit head has to do next on the IPCRs they prepare.
            'awaiting_commit' => (clone $children)->ofKind(FormKind::Ipcr)->whereIn('status', ['draft', 'returned'])->get()->filter(fn (PcrForm $f) => $f->signoff('commit') === null)->count(),
            'ready_to_submit' => (clone $children)->ofKind(FormKind::Ipcr)->whereIn('status', ['draft', 'returned'])->get()->filter(fn (PcrForm $f) => $f->signoff('commit') !== null)->count(),
            // Final ratings below Satisfactory that still have no professional development plan.
            'plans_due' => (clone $children)->ofKind(FormKind::Ipcr)->where('accomplishment_status', 'approved')->with('developmentPlan')->get()
                ->filter(fn (PcrForm $f) => $f->developmentPlan === null && $f->needsDevelopmentPlan())->count(),
            'to_rate' => (clone $children)->ofKind(FormKind::Ipcr)->where('status', 'approved')->whereIn('accomplishment_status', ['draft', 'returned'])->count(),
            'completion' => $total > 0 ? (int) round((($plans['approved'] ?? 0) + ($plans['completed'] ?? 0)) / $total * 100) : 0,
        ];
    }

    /**
     * Where the office stands, by kind of form and status.
     *
     * @return list<array{kind: string, total: int, by_status: array<string, int>}>
     */
    private function officeProgress(): array
    {
        return collect(FormKind::cases())->map(function (FormKind $kind) {
            $by = PcrForm::query()->ofKind($kind)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

            return ['kind' => $kind->value, 'total' => (int) $by->sum(), 'by_status' => $by->map(fn ($n) => (int) $n)->all()];
        })->all();
    }
}
