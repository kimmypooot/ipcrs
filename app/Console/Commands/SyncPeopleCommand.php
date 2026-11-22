<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Imis\Employees;
use App\Support\Pcr\People;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;

/**
 * Refreshes everyone linked to an IMIS account (`imis_user_id`) from IMIS's list of
 * current employees: name, position, office and profile photo. People who have never
 * opened IPCRS (imported from the legacy system, or picked on a form) only have a stub,
 * so this is what gives them their photo. Roles are never touched: IMIS grants those at
 * sign-in. Runs daily; run it by hand after an import.
 */
#[AsCommand(name: 'ipcrs:sync-people', description: 'Refresh names, positions, offices and photos from IMIS')]
class SyncPeopleCommand extends Command
{
    protected $signature = 'ipcrs:sync-people';

    public function handle(): int
    {
        if (! Employees::configured()) {
            $this->error('IMIS_EMPLOYEES_URL is not set, so there is nothing to read.');

            return self::FAILURE;
        }

        Employees::forget();
        $employees = Employees::all()->keyBy('id');

        if ($employees->isEmpty()) {
            $this->error('IMIS did not return its employee list. Nothing was changed.');

            return self::FAILURE;
        }

        $updated = 0;
        $photos = 0;

        User::query()->whereNotNull('imis_user_id')->each(function (User $user) use ($employees, &$updated, &$photos) {
            $employee = $employees->get($user->imis_user_id);

            if ($employee === null) {
                return;
            }

            $user->fill([
                'name' => $employee['name'] ?: $user->name,
                'position' => ($employee['position'] ?? null) ?: $user->position,
                'office' => ($employee['office_name'] ?? null) ?: $user->office,
                'office_code' => ($employee['office_code'] ?? null) ?: $user->office_code,
                'photo_url' => People::photoUrl($employee['photo_url'] ?? null) ?? $user->photo_url,
                'pmt_member' => (bool) ($employee['in_pmt'] ?? $user->pmt_member),
                'pmt_position' => ! empty($employee['in_pmt']) ? (trim((string) ($employee['pmt_position'] ?? '')) ?: null) : (array_key_exists('in_pmt', $employee) ? null : $user->pmt_position),
            ]);

            if ($user->isDirty()) {
                $photos += $user->isDirty('photo_url') ? 1 : 0;
                $user->save();
                $updated++;
            }
        });

        $this->info("Updated {$updated} people ({$photos} photos).");

        return self::SUCCESS;
    }
}
