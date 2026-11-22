<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FormTemplate;
use App\Models\FormType;
use App\Support\Pcr\Schema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The form layouts, for administrators. A layout in use is never rewritten under
 * a filed form: forms past draft are frozen to a version of it (FormTemplate::freeze),
 * so changing a layout only affects drafts and forms made after.
 */
class TemplateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Templates/Index', [
            'templates' => FormTemplate::query()->with('type')->withCount(['versions'])->orderBy('form_type_id')->orderByDesc('id')->get()
                ->map(fn (FormTemplate $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'kind' => $t->type->code,
                    'form_type_id' => $t->form_type_id,
                    'is_active' => $t->is_active,
                    'versions' => $t->versions_count,
                    'forms' => $t->forms()->count(),
                    'columns' => collect($t->schema['fields'] ?? [])->where('active', true)->pluck('label')->values()->all(),
                    'updated_at' => $t->updated_at?->toIso8601String(),
                ])->all(),
            'types' => FormType::query()->orderByDesc('level')->get(['id', 'code', 'name'])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:255'], 'form_type_id' => ['required', 'exists:form_types,id']]);

        $template = FormTemplate::create([
            ...$input,
            'schema' => ['fields' => [], 'header_fields' => [], 'field_keys' => []],
            'is_active' => false,
            'created_by' => $request->user()->id,
        ]);

        AuditLog::record('template.create', $template, request: $request);

        return redirect()->route('templates.show', $template)->with('status', 'Template created. Add its columns.');
    }

    public function show(FormTemplate $template): Response
    {
        return Inertia::render('Templates/Show', [
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'kind' => $template->type->code,
                'is_active' => $template->is_active,
                'fields' => $template->schema['fields'] ?? [],
                'header_fields' => $template->schema['header_fields'] ?? [],
                'forms' => $template->forms()->count(),
            ],
            'dataTypes' => Schema::DATA_TYPES,
            'headerTypes' => Schema::HEADER_TYPES,
            'entryTypes' => Schema::ENTRY_TYPES,
        ]);
    }

    public function update(Request $request, FormTemplate $template): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $template->update($input);

        return back()->with('status', 'Saved.');
    }

    public function copy(Request $request, FormTemplate $template): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:255'], 'form_type_id' => ['required', 'exists:form_types,id']]);

        $copy = FormTemplate::create([
            'form_type_id' => $input['form_type_id'],
            'name' => $input['name'],
            'schema' => $template->schema,
            'is_active' => false,
            'created_by' => $request->user()->id,
        ]);

        AuditLog::record('template.copy', $copy, after: ['from' => $template->id], request: $request);

        return redirect()->route('templates.show', $copy)->with('status', 'Template copied.');
    }

    /** Makes this the layout new forms of its kind use; the others of that kind stay available. */
    public function activate(Request $request, FormTemplate $template): RedirectResponse
    {
        FormTemplate::query()->where('form_type_id', $template->form_type_id)->update(['is_active' => false]);
        $template->update(['is_active' => true]);

        AuditLog::record('template.activate', $template, request: $request);

        return back()->with('status', "{$template->name} is now the {$template->type->code} layout.");
    }

    public function destroy(Request $request, FormTemplate $template): RedirectResponse
    {
        if ($template->is_active) {
            return back()->with('error', 'The layout in use cannot be deleted. Make another one active first.');
        }

        if ($template->forms()->withTrashed()->exists()) {
            return back()->with('error', 'Forms were made with this layout, so it cannot be deleted.');
        }

        AuditLog::record('template.delete', $template, before: ['name' => $template->name], request: $request);
        $template->delete();

        return redirect()->route('templates.index')->with('status', 'Template deleted.');
    }

    public function saveField(Request $request, FormTemplate $template): RedirectResponse
    {
        $input = $request->validate($this->fieldRules() + ['field_index' => ['nullable', 'integer', 'min:0']]);

        return $this->edit(fn () => Schema::saveField($template, $input, isset($input['field_index']) ? (int) $input['field_index'] : null), 'Column saved.');
    }

    public function saveHeaderField(Request $request, FormTemplate $template): RedirectResponse
    {
        $rules = $this->fieldRules();
        $rules['data_type'] = ['required', 'in:'.implode(',', Schema::HEADER_TYPES)];
        $input = $request->validate($rules + ['field_index' => ['nullable', 'integer', 'min:0']]);

        return $this->edit(fn () => Schema::saveHeaderField($template, $input, isset($input['field_index']) ? (int) $input['field_index'] : null), 'Header field saved.');
    }

    public function deleteHeaderField(FormTemplate $template, string $key): RedirectResponse
    {
        return $this->edit(fn () => Schema::deleteHeaderField($template, $key), 'Header field removed.');
    }

    public function reorderHeaders(Request $request, FormTemplate $template): RedirectResponse
    {
        $input = $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        return $this->edit(fn () => Schema::reorderHeaderFields($template, $input['order']), 'Order saved.');
    }

    public function saveSubField(Request $request, FormTemplate $template, string $key): RedirectResponse
    {
        $input = $request->validate($this->fieldRules() + ['field_index' => ['nullable', 'integer', 'min:0']]);

        return $this->edit(fn () => Schema::saveSubField($template, $key, $input, isset($input['field_index']) ? (int) $input['field_index'] : null), 'Sub-field saved.');
    }

    public function deleteField(FormTemplate $template, string $key): RedirectResponse
    {
        return $this->edit(fn () => Schema::deleteField($template, $key), 'Column removed.');
    }

    public function deleteSubField(FormTemplate $template, string $key, string $sub): RedirectResponse
    {
        return $this->edit(fn () => Schema::deleteSubField($template, $key, $sub), 'Sub-field removed.');
    }

    public function reorder(Request $request, FormTemplate $template): RedirectResponse
    {
        $input = $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        return $this->edit(fn () => Schema::reorder($template, $input['order']), 'Order saved.');
    }

    public function checkFormula(Request $request, FormTemplate $template): JsonResponse
    {
        $input = $request->validate(['formula' => ['required', 'string', 'max:5000']]);
        $result = Schema::checkFormula($template, $input['formula']);

        return response()->json(['valid' => $result === true, 'message' => $result === true ? 'The formula is valid.' : $result]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldRules(): array
    {
        return [
            'field_key' => ['nullable', 'string', 'max:64'],
            'label' => ['required', 'string', 'max:255'],
            'data_type' => ['required', 'in:'.implode(',', Schema::DATA_TYPES)],
            'entry_type' => ['nullable', 'in:'.implode(',', Schema::ENTRY_TYPES)],
            'tuple_values' => ['nullable', 'string', 'max:2000'],
            'formula' => ['nullable', 'string', 'max:5000'],
            'required' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'cascadable' => ['nullable', 'boolean'],
        ];
    }

    private function edit(callable $change, string $done): RedirectResponse
    {
        try {
            $change();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $done);
    }
}
