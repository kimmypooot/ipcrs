<?php

namespace App\Http\Middleware;

use App\Models\PcrForm;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    ...$user->only('id', 'name', 'username', 'email', 'photo_url', 'position', 'office'),
                    'role' => $user->role->value,
                    'role_label' => $user->role->label().($user->isPmt() ? ' · '.$user->pmtPosition() : ''),
                    'pmt_member' => $user->isPmt(),
                    'pmt_position' => $user->pmtPosition(),
                ] : null,
                // For hiding controls only (useAuthorization); every route
                // checks its policy regardless.
                'permissions' => $user ? array_keys(array_filter([
                    'administer' => $user->can('administer'),
                    'monitor' => $user->can('monitor'),
                    'review' => $user->can('review'),
                    'pmt' => $user->can('pmt'),
                    'ratings' => $user->can('ratings'),
                ])) : [],
            ],
            // Counts for the sidebar, reloaded on their own (StaffLayout): forms waiting on
            // this person's review, and their unread notifications.
            'badges' => fn () => $user ? [
                'reviews' => PcrForm::query()->awaitingApprovalOf($user)->count(),
                'notifications' => $user->pcrNotifications()->unread()->count(),
            ] : null,
            'imisUrl' => config('services.imis.portal_url'),
            'flash' => [
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
                // Identifies this message. Partial reloads keep the old flash in the
                // page props, so the client (the kit's DialogHost) toasts each id once.
                'id' => fn () => $request->session()->has('status') || $request->session()->has('error') ? Str::uuid()->toString() : null,
            ],
        ];
    }
}
