<?php

namespace App\Http\Controllers;

use App\Models\Standard;
use App\Support\Pcr\People;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The small lookups the form editor calls while typing: people to name on a
 * form, and wording from the Summary of Standards.
 */
class LookupController extends Controller
{
    public function people(Request $request): JsonResponse
    {
        return response()->json(['data' => People::search((string) $request->query('q'))]);
    }

    /** Turns an IMIS employee who has never signed in into a person a form can name. */
    public function adopt(Request $request): JsonResponse
    {
        $input = $request->validate(['imis_id' => ['required', 'integer']]);

        $user = People::adopt((int) $input['imis_id']);

        abort_if($user === null, 404, 'IMIS does not list that employee.');

        return response()->json(['user_id' => $user->id, 'name' => $user->name]);
    }

    public function standards(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));
        $field = in_array($request->query('field'), ['strategic_objective', 'indicator', 'target'], true) ? $request->query('field') : 'indicator';

        $rows = Standard::query()->where('is_active', true)
            ->when($term !== '', fn ($q) => $q->where($field, 'like', '%'.$term.'%'))
            ->when($request->filled('indicator'), fn ($q) => $q->where('indicator', $request->query('indicator')))
            ->orderBy($field)->limit(10)->get();

        return response()->json(['data' => $rows->map(fn (Standard $s) => $s->only('id', 'strategic_objective', 'indicator', 'target'))->all()]);
    }
}
