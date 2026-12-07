<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Feeds the envelope in the top bar: unread chat messages for the signed-in person (staff see customers' messages). */
class MessageBellController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $query = ChatMessage::query()->where('is_read', false)->where('is_deleted', false);

        if ($user->is_admin) {
            $query->where('is_from_admin', false);
        } else {
            $query->where('is_from_admin', true)
                ->whereHas('conversation', fn ($q) => $q->where('user_id', $user->id));
        }

        $count = (clone $query)->count();
        $items = $query->with('conversation.user:id,name')->latest('id')->take(6)->get()->map(fn (ChatMessage $m) => [
            'id' => $m->id,
            'who' => $user->is_admin ? ($m->conversation->user->name ?? 'Customer') : 'MbunieEduHub support',
            'text' => $m->body ? Str::limit((string) $m->body, 80) : 'Sent an attachment',
            'when' => $m->created_at?->diffForHumans(),
            'url' => $user->is_admin ? route('admin.chat.index') : route('user.chat.show', $m->conversation_id),
        ]);

        return response()->json(['count' => $count, 'items' => $items])->header('Cache-Control', 'no-store');
    }
}
