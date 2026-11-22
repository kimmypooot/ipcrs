<?php

namespace App\Support\Pcr;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The three lists of forms (mine, for my review, every form) and their filters,
 * shared by the pages and the group report so they can never disagree.
 */
class FormList
{
    public const SCOPES = ['mine', 'review', 'monitor'];

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::enum(FormKind::class)],
            'status' => ['nullable', Rule::enum(FormStatus::class)],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'q' => ['nullable', 'string', 'max:100'],
            'archived' => ['nullable', 'boolean'],
        ];
    }

    /** Whether the person may use this list at all. */
    public static function allowed(string $scope): bool
    {
        return match ($scope) {
            'mine' => true,
            'review' => Gate::allows('review'),
            'monitor' => Gate::allows('monitor'),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $filters  Validated by rules().
     * @return Builder<PcrForm>
     */
    public static function query(User $user, string $scope, array $filters): Builder
    {
        $query = PcrForm::query()->with(['template.type', 'owner'])->latest('id');

        match ($scope) {
            'mine' => $query->where('user_id', $user->id),
            'review' => $query->where(fn ($q) => $q
                ->whereHas('parent', fn ($p) => $p->where('user_id', $user->id))
                ->orWhereHas('supervisor', fn ($s) => $s->where('user_id', $user->id))
                ->orWhere(fn ($i) => $i->ofKind(FormKind::Ipcr)->whereHas('officeHead', fn ($h) => $h->where('user_id', $user->id)))),
            default => null,
        };

        if (! empty($filters['archived'])) {
            $query->onlyTrashed();
        }

        if (! empty($filters['kind'])) {
            $query->ofKind(FormKind::from($filters['kind']));
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['year'])) {
            $query->whereYear('period_start', $filters['year']);
        }

        if (! empty($filters['q'])) {
            $query->whereHas('owner', fn ($q) => $q->where('name', 'like', '%'.$filters['q'].'%'));
        }

        return $query;
    }
}
