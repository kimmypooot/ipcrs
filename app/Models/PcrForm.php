<?php

namespace App\Models;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Support\Pcr\RatingSummary;
use Database\Factories\PcrFormFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One performance commitment and review form (OPCR, DPCR, FOPCR or IPCR).
 *
 * `data` is the content, keyed by function: `{core: [row, ...], support: [...],
 * strategic: [...], comments: "..."}`. A row holds the template's field values
 * plus, when it came down a cascade, `__origin_*` markers that tie it to the
 * row it was cascaded from and lock its cascadable columns.
 */
#[Fillable([
    'form_template_id', 'form_template_version_id', 'user_id', 'supervisor_id', 'agency_head_id',
    'office_head_id', 'cascaded_from', 'period_name', 'period_start', 'period_end', 'status',
    'accomplishment_status', 'data', 'submitted_at', 'accomplishment_submitted_at', 'legacy_id',
])]
class PcrForm extends Model
{
    /** @use HasFactory<PcrFormFactory> */
    use HasFactory, SoftDeletes;

    /** The periods a form can cover. */
    public const PERIODS = ['1st Semester', '2nd Semester', 'Annual', 'Custom'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FormStatus::class,
            'accomplishment_status' => AccomplishmentStatus::class,
            'data' => 'array',
            'period_start' => 'date',
            'period_end' => 'date',
            'submitted_at' => 'datetime',
            'accomplishment_submitted_at' => 'datetime',
        ];
    }

    public function kind(): FormKind
    {
        return $this->template->type->kind();
    }

    /** The layout: the frozen version once the form has left draft, else the live template. */
    public function schema(): array
    {
        return ($this->version ?? $this->template)->schema;
    }

    /**
     * @return BelongsTo<FormTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'form_template_id');
    }

    /**
     * @return BelongsTo<FormTemplateVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(FormTemplateVersion::class, 'form_template_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Signatory, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Signatory::class, 'supervisor_id');
    }

    /**
     * @return BelongsTo<Signatory, $this>
     */
    public function agencyHead(): BelongsTo
    {
        return $this->belongsTo(Signatory::class, 'agency_head_id');
    }

    /**
     * @return BelongsTo<Signatory, $this>
     */
    public function officeHead(): BelongsTo
    {
        return $this->belongsTo(Signatory::class, 'office_head_id');
    }

    /**
     * @return BelongsTo<PcrForm, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cascaded_from')->withTrashed();
    }

    /**
     * @return HasMany<PcrForm, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'cascaded_from');
    }

    /**
     * @return HasMany<FormRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(FormRevision::class);
    }

    /**
     * Whom a submitted form waits on: the owner of the form it was cascaded
     * from, else the supervisor named on it (when that person has an account).
     */
    public function approverId(): ?int
    {
        return $this->parent?->user_id ?? $this->supervisor?->user_id;
    }

    /**
     * @return HasOne<DevelopmentPlan, $this>
     */
    public function developmentPlan(): HasOne
    {
        return $this->hasOne(DevelopmentPlan::class);
    }

    /**
     * Whether a Professional Development Plan is required: the final rating is below Satisfactory
     * (Unsatisfactory or Poor), CSC MC No. 06, s. 2012, Part 2 Stage 4.
     */
    public function needsDevelopmentPlan(): bool
    {
        if ($this->kind() !== FormKind::Ipcr || $this->accomplishment_status !== AccomplishmentStatus::Approved) {
            return false;
        }

        $rating = RatingSummary::formAverage($this);

        return $rating !== null && $rating < 2.5;
    }

    /** The plan is discussed with the employee not later than one month after the end of the rating period. */
    public function developmentPlanDueOn(): ?Carbon
    {
        return $this->period_end?->copy()->addMonth();
    }

    /**
     * Who approves it: for an IPCR the Head of Office named on it (CSC MC 06, s. 2012: the
     * immediate supervisor reviews, the Head of Office approves and gives the final rating).
     */
    public function headOfOfficeId(): ?int
    {
        return $this->officeHead?->user_id;
    }

    /**
     * A sign-off recorded on the form: `commit` (the ratee's commitment to the targets) and
     * `discussed` (the ratee confirming the assessment was discussed with them).
     *
     * @return array{by: int, at: string}|null
     */
    public function signoff(string $name): ?array
    {
        return $this->data['signoffs'][$name] ?? null;
    }

    /**
     * Forms waiting for `$user` to approve: an IPCR (its plan, or its accomplishments) waits on
     * its Head of Office; every other form on whoever it was cascaded from or the supervisor named on it.
     *
     * @param  Builder<PcrForm>  $query
     * @return Builder<PcrForm>
     */
    public function scopeAwaitingApprovalOf($query, User $user)
    {
        return $query
            ->where(fn ($q) => $q->where('status', FormStatus::ForApproval->value)->orWhere('accomplishment_status', 'for_approval'))
            ->where(fn ($q) => $q
                ->where(fn ($i) => $i->ofKind(FormKind::Ipcr)->whereHas('officeHead', fn ($h) => $h->where('user_id', $user->id)))
                ->orWhere(fn ($o) => $o->ofKind(FormKind::Opcr, FormKind::Dpcr, FormKind::Fopcr)
                    ->where(fn ($w) => $w->whereHas('parent', fn ($p) => $p->where('user_id', $user->id))
                        ->orWhereHas('supervisor', fn ($s) => $s->where('user_id', $user->id)))));
    }

    /**
     * @param  Builder<PcrForm>  $query
     * @return Builder<PcrForm>
     */
    public function scopeOfKind($query, FormKind ...$kinds)
    {
        return $query->whereHas('template.type', fn ($q) => $q->whereIn('code', array_map(fn (FormKind $k) => $k->value, $kinds)));
    }

    /**
     * The calendar year the form belongs to.
     */
    public function year(): int
    {
        return (int) ($this->period_start ?? $this->created_at)->format('Y');
    }
}
