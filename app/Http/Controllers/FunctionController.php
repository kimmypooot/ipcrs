<?php

namespace App\Http\Controllers;

use App\Models\FormFunction;
use App\Models\PcrForm;
use App\Support\Pcr\Weights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The functions a form is divided into (core, support, strategic) and how much
 * each weighs in the final rating. A function's fixed shares are entered as
 * "when N functions are active, it takes P%".
 */
class FunctionController extends Controller
{
    public function index(): Response
    {
        $functions = FormFunction::query()->orderBy('sort_order')->orderBy('id')->get();
        $shares = Weights::distribution($functions->where('is_active', true));

        return Inertia::render('Functions/Index', [
            'functions' => $functions->map(fn (FormFunction $f) => [
                'id' => $f->id,
                'key' => $f->key,
                'name' => $f->name,
                'is_required' => $f->is_required,
                'is_active' => $f->is_active,
                'locked' => collect($f->locked_weights ?? [])->map(fn ($share, $count) => ['count' => (int) $count, 'percent' => round($share * 100, 2)])->values()->all(),
                'share' => isset($shares[$f->key]) ? round($shares[$f->key] * 100, 1) : null,
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'key' => ['required', 'regex:/^[a-z_]+$/', 'max:50', 'unique:form_functions,key'],
            'name' => ['required', 'string', 'max:50'],
        ] + $this->rules());

        FormFunction::create([
            'key' => $input['key'],
            'name' => $input['name'],
            'locked_weights' => $this->weights($input['locked'] ?? []),
            'is_required' => (bool) ($input['is_required'] ?? false),
            'is_active' => (bool) ($input['is_active'] ?? true),
            'sort_order' => (int) FormFunction::max('sort_order') + 1,
        ]);

        return back()->with('status', 'Function added.');
    }

    public function update(Request $request, FormFunction $function): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:50']] + $this->rules());

        $function->update([
            'name' => $input['name'],
            'locked_weights' => $this->weights($input['locked'] ?? []),
            'is_required' => (bool) ($input['is_required'] ?? false),
            'is_active' => (bool) ($input['is_active'] ?? false),
        ]);

        return back()->with('status', 'Function saved.');
    }

    public function destroy(FormFunction $function): RedirectResponse
    {
        $used = PcrForm::withTrashed()->get(['data'])->contains(fn (PcrForm $f) => ! empty($f->data[$function->key] ?? []));

        if ($used) {
            return back()->with('error', 'Forms already have rows under this function. Turn it off instead of deleting it.');
        }

        $function->delete();

        return back()->with('status', 'Function deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'locked' => ['nullable', 'array'],
            'locked.*.count' => ['required', 'integer', 'min:1'],
            'locked.*.percent' => ['required', 'numeric', 'gt:0', 'max:100'],
        ];
    }

    /**
     * @param  list<array{count: int|string, percent: int|float|string}>  $rows
     * @return array<string, float>|null
     */
    private function weights(array $rows): ?array
    {
        $weights = [];

        foreach ($rows as $row) {
            $weights[(string) (int) $row['count']] = round((float) $row['percent'] / 100, 4);
        }

        return $weights === [] ? null : $weights;
    }
}
