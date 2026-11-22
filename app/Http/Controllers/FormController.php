<?php

namespace App\Http\Controllers;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\AuditLog;
use App\Models\FormTemplate;
use App\Models\FormType;
use App\Models\PcrForm;
use App\Models\User;
use App\Support\Pcr\Cascade;
use App\Support\Pcr\Computed;
use App\Support\Pcr\FormList;
use App\Support\Pcr\FormPresenter;
use App\Support\Pcr\People;
use App\Support\Pcr\Period;
use App\Support\Pcr\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class FormController extends Controller
{
    public function __construct(private Workflow $workflow, private Cascade $cascade) {}

    /**
     * The lists: `mine` (forms I own), `review` (forms waiting on, or reviewed by, me), `monitor`
     * (every form; management and administrators).
     */
    public function index(Request $request, string $scope): Response
    {
        $user = $request->user();
        abort_unless(FormList::allowed($scope), 403);

        $filters = $request->validate(FormList::rules());
        $query = FormList::query($user, $scope, $filters);

        return Inertia::render('Forms/Index', [
            'scope' => $scope,
            'filters' => $filters,
            'statusCounts' => FormList::query($user, $scope, array_diff_key($filters, ['status' => 1]))->reorder()->toBase()
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all(),
            'kindCounts' => FormList::query($user, $scope, array_diff_key($filters, ['kind' => 1]))->reorder()
                ->select('pcr_forms.id', 'pcr_forms.form_template_id')->get()->countBy(fn (PcrForm $f) => $f->kind()->value)->all(),            'forms' => $query->paginate(20)->withQueryString()->through(fn (PcrForm $f) => FormPresenter::summary($f)),
            'kinds' => collect(FormKind::cases())->map(fn (FormKind $k) => ['value' => $k->value, 'label' => $k->label()])->all(),
            'statuses' => collect(FormStatus::cases())->map(fn (FormStatus $s) => ['value' => $s->value, 'label' => $s->label()])->all(),
            'creatable' => collect(FormKind::cases())->filter(fn (FormKind $k) => $user->can('create', [PcrForm::class, $k]))
                ->map(fn (FormKind $k) => ['value' => $k->value, 'label' => $k->label()])->values()->all(),
            'periods' => PcrForm::PERIODS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'kind' => ['required', Rule::enum(FormKind::class)],
            'period_name' => ['required', Rule::in(PcrForm::PERIODS)],
            'period_start' => ['required_if:period_name,Custom', 'nullable', 'date'],
            'period_end' => ['required_if:period_name,Custom', 'nullable', 'date', 'after_or_equal:period_start'],
            'supervisor_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'supervisor_imis_id' => ['nullable', 'integer'],
        ]);

        $kind = FormKind::from($input['kind']);
        Period::validate($input['period_name'], $input['period_start'] ?? null, $input['period_end'] ?? null);
        abort_unless($request->user()->can('create', [PcrForm::class, $kind]), 403);

        $template = FormTemplate::query()->where('form_type_id', FormType::forKind($kind)->id)->where('is_active', true)->latest('id')->first();

        if ($template === null) {
            return back()->with('error', "There is no active {$kind->value} template. Ask an administrator to set one.");
        }

        $supervisor = isset($input['supervisor_user_id']) ? User::find($input['supervisor_user_id'])
            : (isset($input['supervisor_imis_id']) ? People::adopt((int) $input['supervisor_imis_id']) : null);

        if ($kind === FormKind::Ipcr && $supervisor === null) {
            return back()->withErrors(['supervisor_user_id' => 'Choose who will review your IPCR.']);
        }

        [$start, $end] = $this->period($input);

        $form = PcrForm::create([
            'form_template_id' => $template->id,
            'user_id' => $request->user()->id,
            'supervisor_id' => $supervisor ? $this->workflow->signatoryFor($supervisor)->id : null,
            'period_name' => $input['period_name'],
            'period_start' => $start,
            'period_end' => $end,
            'status' => FormStatus::Draft,
            'data' => [],
        ]);

        AuditLog::record('form.create', $form, after: ['kind' => $kind->value], request: $request);

        return redirect()->route('forms.edit', $form);
    }

    public function show(Request $request, PcrForm $form): Response
    {
        return Inertia::render('Forms/Show', ['form' => FormPresenter::detail($form, $request->user())]);
    }

    public function edit(Request $request, PcrForm $form): Response
    {
        return Inertia::render('Forms/Edit', ['form' => FormPresenter::detail($form, $request->user())]);
    }

    public function print(Request $request, PcrForm $form)
    {
        $section = in_array($request->query('section'), ['target', 'accomplishment'], true) ? $request->query('section') : null;

        return view('forms.print', ['form' => FormPresenter::forPrint($form, $section)]);
    }

    public function update(Request $request, PcrForm $form): RedirectResponse
    {
        $input = $request->validate([
            'data' => ['required', 'array'],
            'supervisor_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'agency_head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'office_head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'period_name' => ['nullable', Rule::in(PcrForm::PERIODS)],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
        ]);

        return $this->attempt(function () use ($form, $input) {
            // Only when the request changes the period: an older form may carry a period the rule did not exist for.
            if (isset($input['period_name']) || isset($input['period_start']) || isset($input['period_end'])) {
                Period::validate($input['period_name'] ?? $form->period_name, $input['period_start'] ?? $form->period_start?->toDateString(), $input['period_end'] ?? $form->period_end?->toDateString());
            }
            $meta = collect($input)->only(['period_name', 'period_start', 'period_end'])->all();

            foreach (['supervisor' => 'supervisor_id', 'agency_head' => 'agency_head_id', 'office_head' => 'office_head_id'] as $name => $column) {
                if (! empty($input["{$name}_user_id"])) {
                    $meta[$column] = $this->workflow->signatoryFor(User::findOrFail($input["{$name}_user_id"]))->id;
                }
            }

            $this->workflow->save($form, Computed::apply($form->schema(), $input['data']), $meta);
        }, 'Saved.');
    }

    public function submit(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->submit($form, $request->user()), 'Submitted for approval.');
    }

    public function approve(Request $request, PcrForm $form): RedirectResponse
    {
        $input = $request->validate(['comments' => ['nullable', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->workflow->approve($form, $request->user(), $input['comments'] ?? null), 'Approved.');
    }

    public function return(Request $request, PcrForm $form): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->workflow->returnForRevision($form, $request->user(), $input['reason']), 'Returned for revision.');
    }

    public function complete(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->complete($form, $request->user()), 'Marked completed.');
    }

    public function cascade(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt(function () use ($request, $form) {
            $created = $this->cascade->cascade($form, $request->user());
            AuditLog::record('form.cascade', $form, after: ['created' => count($created)], request: $request);
        }, 'Cascaded.');
    }

    public function recascade(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt(function () use ($request, $form) {
            $changed = $this->cascade->recascade($form, $request->user());
            AuditLog::record('form.recascade', $form, after: ['updated' => count($changed)], request: $request);
        }, 'Changes pushed to the cascaded forms.');
    }

    public function archive(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->archive($form, $request->user()), 'Archived.', route('forms.index', 'mine'));
    }

    public function restore(Request $request, int $form): RedirectResponse
    {
        $model = PcrForm::onlyTrashed()->findOrFail($form);
        Gate::authorize('restore', $model);

        return $this->attempt(fn () => $this->workflow->restore($model, $request->user()), 'Restored.');
    }

    public function destroy(Request $request, PcrForm $form): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->destroy($form, $request->user()), 'Deleted.', route('forms.index', 'mine'));
    }

    /**
     * Runs a workflow move; a refusal from it comes back as a message on the page, not an error screen.
     */
    private function attempt(callable $move, string $done, ?string $to = null): RedirectResponse
    {
        try {
            $move();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return ($to ? redirect($to) : back())->with('status', $done);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?string, 1: ?string}
     */
    private function period(array $input): array
    {
        $year = now()->year;

        return match ($input['period_name']) {
            '1st Semester' => ["{$year}-01-01", "{$year}-06-30"],
            '2nd Semester' => ["{$year}-07-01", "{$year}-12-31"],
            'Annual' => ["{$year}-01-01", "{$year}-12-31"],
            default => [$input['period_start'] ?? null, $input['period_end'] ?? null],
        };
    }
}
