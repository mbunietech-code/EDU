<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class ChatController extends Controller
{
    public function __construct(protected ChatService $chatService)
    {
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $status = in_array($request->input('status'), Conversation::INBOX_STATUSES, true)
            ? $request->input('status') : 'all';
        $period = in_array($request->input('period'), Conversation::INBOX_PERIODS, true)
            ? $request->input('period') : null;

        // Search + period narrow everything; the status tabs then split that set,
        // and each tab shows how many conversations it holds.
        $counts = Conversation::inboxCounts($search, $period);

        $conversations = Conversation::query()
            ->adminInbox($search, $period)
            ->inboxStatus($status)
            ->with(['user', 'latestMessage', 'handler:id,name'])
            ->withCount(['messages as unread' => fn ($query) => $query->where('is_from_admin', false)->where('is_read', false)])
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.chat.index', compact('conversations', 'search', 'status', 'period', 'counts'));
    }

    public function create()
    {
        $users = User::query()
            ->realUsers()
            ->where('is_admin', false)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('admin.chat.create', compact('users'));
    }

    public function broadcast(Request $request)
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Tick the box to confirm that this goes to every customer.']);

        // A double click or a resent form must not deliver the same message twice.
        if (! Cache::add('chat-broadcast:'.sha1($validated['body']), true, now()->addMinutes(10))) {
            return back()->withErrors(['body' => 'This exact message was just sent to everyone.']);
        }

        $sent = $this->chatService->broadcast($validated['body']);

        ActivityLog::log('chat_broadcast', 'ChatMessage', null, ['customers' => $sent, 'body' => $validated['body']]);

        return redirect()->route('admin.chat.index')->with('success', "Message sent to {$sent} customers.");
    }

    public function start(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
        ]);

        abort_unless(User::query()->realUsers()->whereKey($validated['user_id'])->exists(), 404);

        $conversation = Conversation::firstOrCreate(['user_id' => $validated['user_id']]);

        return redirect()->route('admin.chat.show', $conversation);
    }

    public function show(Conversation $conversation)
    {
        $this->markUserMessagesRead($conversation);
        $this->chatService->clearNotifications($conversation, true);

        $messages = $conversation->messages()
            ->with('replyTo')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->reverse();

        $payload = $messages->map(
            fn (ChatMessage $message) => $this->chatService->payload($conversation, $message, 'admin.chat.attachment', true)
        )->values();

        $customerOnline = $conversation->user->isOnline();
        $remoteSupport = \App\Models\RemoteSupportSession::latestForConversation($conversation->id);

        return view('admin.chat.show', compact('conversation', 'messages', 'payload', 'customerOnline', 'remoteSupport'));
    }

    public function store(Conversation $conversation, Request $request)
    {
        $message = $this->chatService->send($conversation, $request, true);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->chatService->payload($conversation, $message, 'admin.chat.attachment', true),
            ]);
        }

        return back();
    }

    public function fetch(Conversation $conversation, Request $request)
    {
        $after = max(0, (int) $request->input('after', 0));

        $messages = $conversation->messages()
            ->with('replyTo')
            ->where('id', '>', $after)
            ->where('is_from_admin', false)
            ->orderBy('id')
            ->get();

        $this->markUserMessagesRead($conversation, $after);
        $this->chatService->clearNotifications($conversation, true);

        return response()->json([
            'messages' => $messages->map(
                fn (ChatMessage $message) => $this->chatService->payload($conversation, $message, 'admin.chat.attachment', true)
            ),
            'otherOnline' => $conversation->user->isOnline(),
        ] + $this->chatService->presence($conversation, true));
    }

    public function update(Conversation $conversation, ChatMessage $message, Request $request)
    {
        abort_unless($message->conversation_id === $conversation->id, 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        $this->chatService->edit($message, true, $data['body']);

        return response()->json([
            'message' => $this->chatService->payload($conversation, $message, 'admin.chat.attachment', true),
        ]);
    }

    public function destroy(Conversation $conversation, ChatMessage $message)
    {
        abort_unless($message->conversation_id === $conversation->id, 403);

        $this->chatService->delete($message, true);

        return response()->json([
            'message' => $this->chatService->payload($conversation, $message, 'admin.chat.attachment', true),
        ]);
    }

    public function attachment(Conversation $conversation, ChatMessage $message)
    {
        abort_unless($message->conversation_id === $conversation->id, 403);
        abort_if(! $message->file_path, 404);
        abort_unless(Storage::disk('private')->exists($message->file_path), 404, 'This attachment is no longer available on the server.');

        return Storage::disk('private')->download($message->file_path, $message->file_name ?: basename($message->file_path));
    }

    protected function markUserMessagesRead(Conversation $conversation, int $after = 0): void
    {
        $conversation->messages()
            ->where('id', '>', $after)
            ->where('is_from_admin', false)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);
    }
}
