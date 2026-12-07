<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Latest notifications for the bell dropdown — unread first, capped so
     * the dropdown stays short.
     */
    public function index()
    {
        $notifications = auth()->user()->notifications()->latest()->limit(20)->get();

        return response()->json([
            'unread_count' => auth()->user()->unreadNotifications()->count(),
            'notifications' => $notifications->map(function ($n) {
                return [
                    'id' => $n->id,
                    'message' => $n->data['message'] ?? '',
                    'case_id' => $n->data['case_id'] ?? null,
                    // Where the notification is about (the submission, the
                    // appeal...), falling back to the case.
                    'url' => $n->data['url']
                        ?? (isset($n->data['case_id']) ? route('crime.criminalCase.show', $n->data['case_id']) : null),
                    'read' => $n->read_at !== null,
                    'created_at' => $n->created_at->diffForHumans(),
                ];
            }),
        ]);
    }

    public function markAsRead($id)
    {
        $notification = auth()->user()->notifications()->where('id', $id)->first();
        abort_if(!$notification, 404);

        $notification->markAsRead();

        return response()->json(['status' => 'ok']);
    }

    public function markAllAsRead()
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['status' => 'ok']);
    }
}
