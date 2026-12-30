<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ChatService
{

    /** A customer may retract a message for 3 minutes only; after that it stays as evidence. */
    public const CUSTOMER_DELETE_WINDOW_MINUTES = 3;

    /** Staff keep the existing 5-minute delete window for their own messages. */
    public const ADMIN_DELETE_WINDOW_MINUTES = 5;

    /** A customer may edit a message for the same 3 minutes, so old text cannot be rewritten later. */
    public const CUSTOMER_EDIT_WINDOW_MINUTES = 3;

    /** Staff keep the existing 15-minute edit window. */
    public const ADMIN_EDIT_WINDOW_MINUTES = 15;

    private ?bool $repliesAvailable = null;

    public function __construct(protected NotificationService $notifications)
    {
    }

    /** Replying needs a column that reaches the live database after the code does. */
    public function repliesAvailable(): bool
    {
        return $this->repliesAvailable ??= Schema::hasColumn('chat_messages', 'reply_to_id');
    }

    public function send(Conversation $conversation, Request $request, bool $fromAdmin): ChatMessage
    {
        $type = $request->input('type', 'text');

        $rules = [
            'type' => ['required', 'string', 'in:text,image,video,audio'],
            'body' => ['nullable', 'string', 'max:4000'],
            'reply_to_id' => ['nullable', 'integer'],
        ];

        if ($type === 'text') {
            $rules['body'] = ['nullable', 'string', 'max:4000'];
            $rules['file'] = ['nullable', 'prohibited'];
        } else {
            $rules['file'] = match ($type) {
                'image' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'],
                'video' => ['required', 'file', 'mimes:mp4,webm,mov,avi,mkv', 'max:61440'],
                'audio' => ['required', 'file', 'mimes:mp3,wav,ogg,webm,m4a,aac,amr', 'max:15360'],
                default => ['nullable'],
            };
        }

        $validated = $request->validate($rules);

        // Another staff member is already serving this customer: ask before cutting in.
        if ($fromAdmin && ! $request->boolean('takeover')) {
            $current = $conversation->activeHandler();
            if ($current && (int) $current->id !== (int) auth()->id()) {
                abort(response()->json([
                    'conflict' => true,
                    'message' => $current->name.' is serving this customer right now. Please do not interrupt their conversation.',
                ], 409));
            }
        }

        // Only a message of this same conversation can be quoted; anything else is dropped.
        $replyToId = (int) ($validated['reply_to_id'] ?? 0);
        $quotes = $replyToId && $this->repliesAvailable() && $conversation->messages()->whereKey($replyToId)->exists();

        // reply_to_id only when replying, so plain messages do not depend on the new column.
        $message = $conversation->messages()->create(($quotes ? ['reply_to_id' => $replyToId] : []) + [
            'is_from_admin' => $fromAdmin,
            'sender_id' => $fromAdmin ? auth()->id() : null,
            'type' => $type,
            'body' => $validated['body'] ?? null,
        ]);

        if ($request->hasFile('file')) {
            $file = $request->file('file');

            $message->forceFill([
                'file_path' => $file->store('chat', 'private'),
                'file_name' => $file->getClientOriginalName(),
            ])->save();
        }

        $conversation->touch();
        if ($fromAdmin && auth()->id()) {
            $conversation->forceFill(['handled_by' => auth()->id(), 'handled_at' => now()])->save();
        }

        if ($fromAdmin) {
            $this->notifications->notifyUserNewChatMessage($conversation);
        } else {
            $this->notifications->notifyAdminsNewChatMessage($conversation);
        }

        return $message;
    }

    /**
     * Put one text message into every customer's own chat. "{name}" becomes the customer's name.
     * Conversations are not bumped up the staff inbox, and nobody is marked as serving them.
     *
     * @return int how many customers received it
     */
    public function broadcast(string $body): int
    {
        @set_time_limit(300);
        $sent = 0;

        User::query()->realUsers()->where('is_admin', false)->select(['id', 'name'])
            ->chunkById(100, function ($users) use ($body, &$sent) {
                foreach ($users as $user) {
                    $conversation = Conversation::firstOrCreate(['user_id' => $user->id]);
                    $conversation->messages()->create([
                        'is_from_admin' => true,
                        'is_auto' => true,
                        'sender_id' => auth()->id(),
                        'type' => 'text',
                        'body' => str_replace('{name}', $user->name, $body),
                    ]);
                    $conversation->setRelation('user', $user);
                    $this->notifications->notifyUserNewChatMessage($conversation);
                    $sent++;
                }
            });

        return $sent;
    }

    /**
     * Edit a message's text. Only the side that sent it may edit (admins are
     * treated as one collective side, same as everywhere else in this
     * feature), only within the edit window, and only while it isn't
     * already deleted or a media message.
     */
    public function edit(ChatMessage $message, bool $asAdmin, string $body): ChatMessage
    {
        abort_unless((bool) $message->is_from_admin === $asAdmin, 403);
        abort_if($message->is_deleted, 422, 'This message was deleted.');
        abort_unless($message->type === 'text', 422, 'Only text messages can be edited.');
        $window = $this->editWindow($asAdmin);
        abort_if(
            $message->created_at->lt(now()->subMinutes($window)),
            422,
            'Messages can only be edited within '.$window.' minutes of sending. After that they are kept as a record.',
        );

        $message->update(['body' => $body, 'edited_at' => now()]);

        return $message;
    }

    /**
     * Tombstone a message — the row stays (for the other side's history
     * scroll position) but its content is gone and it renders as
     * "This message was deleted". Only within the sender's own window of sending.
     */
    public function delete(ChatMessage $message, bool $asAdmin): ChatMessage
    {
        // Each side deletes only its own messages, and only for a few minutes after sending.
        // Customers get 3 minutes (evidence for disputes); staff keep 5.
        abort_unless((bool) $message->is_from_admin === $asAdmin, 403);
        $window = $this->deleteWindow($asAdmin);
        abort_if(
            ! $this->isDeletable($message, $asAdmin),
            422,
            'Messages can only be deleted within '.$window.' minutes of sending. After that they are kept as a record.',
        );

        if ($message->file_path) {
            \Illuminate\Support\Facades\Storage::disk('private')->delete($message->file_path);
        }

        $message->update([
            'body' => null,
            'file_path' => null,
            'file_name' => null,
            'is_deleted' => true,
        ]);

        return $message;
    }

    /**
     * @param  bool  $viewerIsAdmin  Whether the page rendering this payload belongs
     *                               to an admin (as opposed to the customer) — used
     *                               to compute whether *this viewer* may edit/delete
     *                               the message (only their own side's messages).
     */
    public function payload(Conversation $conversation, ChatMessage $message, string $attachmentRoute, bool $viewerIsAdmin = false): array
    {
        $mine = (bool) $message->is_from_admin === $viewerIsAdmin;

        return [
            'id' => $message->id,
            'fromAdmin' => (bool) $message->is_from_admin,
            'type' => $message->is_deleted ? 'text' : $message->type,
            'body' => $message->is_deleted ? 'This message was deleted' : $message->body,
            'file' => (! $message->is_deleted && $message->file_path) ? route($attachmentRoute, [$conversation, $message]) : null,
            'filename' => $message->file_name,
            'time' => \App\Support\MessageTime::label($message->created_at),
            'deleted' => (bool) $message->is_deleted,
            'edited' => (bool) $message->edited_at,
            'auto' => (bool) $message->is_auto,
            'mine' => $mine,
            'replyTo' => $message->is_deleted ? null : $this->quote($conversation, $message, $viewerIsAdmin),
            'editable' => $mine && $this->isEditable($message, $viewerIsAdmin),
            'deletable' => $mine && $this->isDeletable($message, $viewerIsAdmin),
        ];
    }

    /**
     * The message being answered, as shown above the reply.
     *
     * @return ?array{id: int, name: string, text: string}
     */
    private function quote(Conversation $conversation, ChatMessage $message, bool $viewerIsAdmin): ?array
    {
        $target = $message->reply_to_id ? $message->replyTo : null;

        if (! $target || (int) $target->conversation_id !== (int) $conversation->id) {
            return null;
        }

        $name = (bool) $target->is_from_admin === $viewerIsAdmin
            ? 'You'
            : ($viewerIsAdmin ? $conversation->user->name : 'Support');

        $text = match (true) {
            (bool) $target->is_deleted => 'This message was deleted',
            $target->type === 'image' => 'Photo',
            $target->type === 'video' => 'Video',
            $target->type === 'audio' => 'Voice note',
            default => Str::limit((string) $target->body, 120),
        };

        return ['id' => (int) $target->id, 'name' => $name, 'text' => $text];
    }

    /**
     * Who is serving this conversation, for the chat page. Staff see the name; the customer only learns
     * that someone from support is attending to them (never a name or a title).
     *
     * @return array{handler: ?array{name: string, mine: bool, since: string}, attended: bool}
     */
    public function presence(Conversation $conversation, bool $viewerIsAdmin): array
    {
        $current = $conversation->activeHandler();

        return [
            'attended' => (bool) $current,
            'handler' => ($viewerIsAdmin && $current) ? [
                'name' => $current->name,
                'mine' => (int) $current->id === (int) auth()->id(),
                'since' => $conversation->handled_at->format('H:i'),
            ] : null,
        ];
    }

    /**
     * Bell notifications about this conversation are cleared as soon as anyone looks at it.
     * For staff that means everyone on staff (one person opening the chat is enough, so the
     * others no longer see an unread message nobody needs to open); for a customer, their own.
     */
    public function clearNotifications(Conversation $conversation, bool $forStaff): void
    {
        $query = \Illuminate\Notifications\DatabaseNotification::query()
            ->where('type', \App\Notifications\ChatMessageReceived::class)
            ->whereNull('read_at')
            ->where('data->conversation_id', $conversation->id);

        if ($conversation->isExternalOnly()) {
            // No customer account: every notification about it belongs to staff.
            if (! $forStaff) {
                return;
            }
        } else {
            $forStaff
                ? $query->where('notifiable_id', '!=', $conversation->user_id)
                : $query->where('notifiable_id', $conversation->user_id);
        }

        $query->update(['read_at' => now()]);
    }

    protected function isDeletable(ChatMessage $message, bool $asAdmin): bool
    {
        return ! $message->is_deleted
            && $message->created_at->gte(now()->subMinutes($this->deleteWindow($asAdmin)));
    }

    protected function isEditable(ChatMessage $message, bool $asAdmin): bool
    {
        return ! $message->is_deleted
            && $message->type === 'text'
            && $message->created_at->gte(now()->subMinutes($this->editWindow($asAdmin)));
    }

    private function deleteWindow(bool $asAdmin): int
    {
        return $asAdmin ? self::ADMIN_DELETE_WINDOW_MINUTES : self::CUSTOMER_DELETE_WINDOW_MINUTES;
    }

    private function editWindow(bool $asAdmin): int
    {
        return $asAdmin ? self::ADMIN_EDIT_WINDOW_MINUTES : self::CUSTOMER_EDIT_WINDOW_MINUTES;
    }
}