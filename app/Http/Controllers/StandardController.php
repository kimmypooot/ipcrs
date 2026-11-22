<?php

namespace App\Http\Controllers;

use App\Models\Standard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Summary of Standards: the objective / indicator / target wording people
 * pick from while writing a form. Administrators keep the list.
 */
class StandardController extends Controller
{
    public function index(Request $request): Response
    {
        $term = trim((string) $request->query('q'));

        return Inertia::render('Standards/Index', [
            'q' => $term,
            'standards' => Standard::query()
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('strategic_objective', 'like', "%{$term}%")
                    ->orWhere('indicator', 'like', "%{$term}%")->orWhere('target', 'like', "%{$term}%")))
                ->orderBy('id')->paginate(20)->withQueryString()
                ->through(fn (Standard $s) => $s->only('id', 'strategic_objective', 'indicator', 'target', 'is_active')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Standard::create($this->input($request));

        return back()->with('status', 'Standard added.');
    }

    public function update(Request $request, Standard $standard): RedirectResponse
    {
        $standard->update($this->input($request));

        return back()->with('status', 'Standard saved.');
    }

    public function toggle(Standard $standard): RedirectResponse
    {
        $standard->update(['is_active' => ! $standard->is_active]);

        return back();
    }

    public function destroy(Standard $standard): RedirectResponse
    {
        $standard->delete();

        return back()->with('status', 'Standard deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        $input = $request->validate([
            'strategic_objective' => ['nullable', 'string', 'max:255'],
            'indicator' => ['nullable', 'string', 'max:5000'],
            'target' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [...$input, 'is_active' => (bool) ($input['is_active'] ?? false)];
    }
}
