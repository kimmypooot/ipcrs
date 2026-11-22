<?php

namespace Tests\Concerns;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\Signatory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

/**
 * An IPCR as the SPMS runs it: cascaded by a unit head from their DPCR to a staff member (the
 * ratee), and approved by the Head of Office named on it.
 */
trait BuildsIpcrs
{
    protected function seedSpms(): void
    {
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(array $extra = []): array
    {
        return ['cpi_label' => 'Output', 'measure' => '100% processed', 'accomplishment' => '', 'rating' => ['quality' => null, 'efficiency' => null, 'timeliness' => null, 'average' => null], ...$extra];
    }

    /**
     * @param  array<string, mixed>  $state  Extra attributes for the IPCR.
     * @return array{head: User, staff: User, director: User, dpcr: PcrForm, ipcr: PcrForm}
     */
    protected function ipcr(FormStatus $status = FormStatus::Draft, array $state = []): array
    {
        $head = User::factory()->unitHead()->create(['name' => 'Unit Head']);
        $staff = User::factory()->create(['name' => 'Staff Member']);
        $director = User::factory()->management()->create(['name' => 'Head of Office']);
        $directorSignatory = Signatory::snapshotOf($director);

        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->status(FormStatus::Cascaded)->create(['user_id' => $head->id, 'office_head_id' => $directorSignatory->id]);
        $ipcr = PcrForm::factory()->ofKind(FormKind::Ipcr)->status($status)->create([
            'user_id' => $staff->id,
            'cascaded_from' => $dpcr->id,
            'office_head_id' => $directorSignatory->id,
            'data' => ['core' => [$this->row()], 'support' => [], 'strategic' => []],
            ...$state,
        ]);

        return compact('head', 'staff', 'director', 'dpcr', 'ipcr');
    }
}
