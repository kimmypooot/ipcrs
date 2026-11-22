<?php

namespace App\Support\Imis;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * IMIS's list of current employees, read server-to-server: the people who can be
 * added to the ICT Group or named as a signatory, whether or not they have ever
 * opened IPCRS. Kept for a few minutes so a page does not wait on IMIS every
 * time; empty (and `available()` false) if IMIS cannot be reached.
 *
 * @phpstan-type Employee array{id: int, name: string, username: string, email: ?string, position: ?string, office_name: ?string, office_code: ?string}
 */
final class Employees
{
    private const CACHE_KEY = 'imis.employees';

    private const TTL_SECONDS = 300;

    public static function configured(): bool
    {
        return filled(config('services.imis.employees_url'));
    }

    /**
     * @return Collection<int, array{id: int, name: string, username: string, email: ?string, position: ?string, office_name: ?string, office_code: ?string}>
     */
    public static function all(): Collection
    {
        if (! self::configured()) {
            return collect();
        }

        $rows = Cache::get(self::CACHE_KEY);

        if ($rows === null) {
            try {
                $response = Http::withToken((string) config('services.imis.employees_token'))
                    ->acceptJson()->timeout(10)->get(config('services.imis.employees_url'));

                $rows = $response->successful() && is_array($response->json('data')) ? $response->json('data') : null;
            } catch (Throwable $e) {
                Log::warning('IMIS employees could not be read', ['message' => $e->getMessage()]);
                $rows = null;
            }

            if ($rows === null) {
                return collect();
            }

            Cache::put(self::CACHE_KEY, $rows, self::TTL_SECONDS);
        }

        return collect($rows)->values();
    }

    /**
     * Whether the list could be read (and has anyone in it).
     */
    public static function available(): bool
    {
        return self::all()->isNotEmpty();
    }

    /**
     * @return array{id: int, name: string, username: string, email: ?string, position: ?string, office_name: ?string, office_code: ?string}|null
     */
    public static function find(int $imisUserId): ?array
    {
        return self::all()->firstWhere('id', $imisUserId);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
