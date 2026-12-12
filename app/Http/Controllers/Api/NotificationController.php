<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\NotificationSeen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        \App\Services\Learning\LiveNotificationSettler::settle($user);

        // Seen ones leave the app's list too; the row itself is kept.
        $notifications = $user->unreadNotifications()->latest()->paginate(30);

        return response()->json([
            'data' => collect($notifications->items())->map(fn ($n) => [
                'id' => $n->id,
                'type' => $n->data['type'] ?? class_basename($n->type),
                'message' => $n->data['message'] ?? 'Notification',
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
                'created_ago' => $n->created_at?->diffForHumans(),
                'order_id' => $n->data['order_id'] ?? null,
                'payment_id' => $n->data['payment_id'] ?? null,
                'research_request_id' => $n->data['research_request_id'] ?? null,
            ])->all(),
            'meta' => [
                'unread' => $user->unreadNotifications()->count(),
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
            ],
        ]);
    }

    public function read(Request $request, string $id, NotificationSeen $seen): JsonResponse
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $seen->shareWithTeam($n, $request->user());

        return response()->json(['message' => 'read']);
    }

    public function readAll(Request $request, NotificationSeen $seen): JsonResponse
    {
        $unread = $request->user()->unreadNotifications()->limit(500)->get();
        $unread->markAsRead();
        $unread->each(fn ($n) => $seen->shareWithTeam($n, $request->user()));
        $request->user()->unreadNotifications()->update(['read_at' => now()]); // any beyond the first 500

        return response()->json(['message' => 'all read']);
    }
}
