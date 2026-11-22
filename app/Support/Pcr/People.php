<?php

namespace App\Support\Pcr;

use App\Enums\UserRole;
use App\Models\Signatory;
use App\Models\User;
use App\Support\Imis\Employees;

/**
 * Finding the people a form names (supervisor, heads, who a row is cascaded to).
 * Everyone who has signed in is a local User; an IMIS employee who has not yet
 * is found through IMIS and given a stub account when picked, which their first
 * sign-in then adopts (same `imis_user_id`).
 */
class People
{
    /**
     * @return list<array{user_id: ?int, imis_id: ?int, name: string, position: ?string, office: ?string}>
     */
    public static function search(string $term, int $limit = 15): array
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $local = User::query()
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('username', 'like', "%{$term}%")->orWhere('position', 'like', "%{$term}%"))
            ->orderBy('name')->limit($limit)->get();

        $rows = $local->map(fn (User $u) => [
            'user_id' => $u->id, 'imis_id' => $u->imis_user_id, 'name' => $u->name, 'position' => $u->position, 'office' => $u->office, 'photo_url' => $u->photo_url,
        ])->all();

        $known = $local->pluck('imis_user_id')->filter()->all();

        $employees = Employees::all()
            ->filter(fn (array $e) => ! in_array($e['id'], $known, true)
                && (str_contains(mb_strtolower($e['name']), mb_strtolower($term)) || str_contains(mb_strtolower((string) $e['username']), mb_strtolower($term))))
            ->take($limit - count($rows));

        foreach ($employees as $e) {
            $rows[] = ['user_id' => null, 'imis_id' => $e['id'], 'name' => $e['name'], 'position' => $e['position'] ?? null, 'office' => $e['office_name'] ?? null, 'photo_url' => self::photoUrl($e['photo_url'] ?? null)];
        }

        return $rows;
    }

    /**
     * The local account for an IMIS employee, created as plain staff if they have never signed in.
     */
    public static function adopt(int $imisUserId): ?User
    {
        if ($user = User::query()->where('imis_user_id', $imisUserId)->first()) {
            return $user;
        }

        $employee = Employees::find($imisUserId);

        if ($employee === null) {
            return null;
        }

        return User::query()->where('username', $employee['username'])->whereNull('imis_user_id')->first()
            ?? User::create([
                'imis_user_id' => $employee['id'],
                'username' => $employee['username'],
                'name' => $employee['name'],
                'email' => $employee['email'] ?? null,
                'role' => UserRole::Staff,
                'position' => $employee['position'] ?? null,
                'office' => $employee['office_name'] ?? null,
                'office_code' => $employee['office_code'] ?? null,
                'photo_url' => self::photoUrl($employee['photo_url'] ?? null),
                'pmt_member' => (bool) ($employee['in_pmt'] ?? false),
                'pmt_position' => ! empty($employee['in_pmt']) ? (trim((string) ($employee['pmt_position'] ?? '')) ?: null) : null,
            ]);
    }

    /** An IMIS photo is an http(s) URL that fits the column; anything else is no photo. */
    public static function photoUrl(mixed $url): ?string
    {
        return is_string($url) && strlen($url) <= 255 && preg_match('#^https?://#i', $url) ? $url : null;
    }

    /** A signatory for someone outside IMIS (a guest of the agency). */
    public static function guest(string $name, ?string $position, ?string $office): Signatory
    {
        return Signatory::create(['name' => trim($name), 'position' => $position ?: null, 'office' => $office ?: null, 'snapshot_at' => now()]);
    }
}
