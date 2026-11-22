<?php

namespace App\Http\Controllers;

use App\Models\PcrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Notifications/Index', [
            'unreadOnly' => $request->boolean('unread'),
            'unreadCount' => $request->user()->pcrNotifications()->unread()->count(),
            'notifications' => $request->user()->pcrNotifications()->with('form.template.type')->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))->latest('id')
                ->paginate(25)->through(fn (PcrNotification $n) => [
                    'id' => $n->id,
                    'type' => $n->type,
                    'message' => $n->message,
                    'form_id' => $n->pcr_form_id,
                    'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(),
                ]),
        ]);
    }

    /** Marks one notification read and opens the form it is about. */
    public function read(Request $request, PcrNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return redirect()->route('forms.show', $notification->pcr_form_id);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->pcrNotifications()->unread()->update(['read_at' => now()]);

        return back();
    }
}
