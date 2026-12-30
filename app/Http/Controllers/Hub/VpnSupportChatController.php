<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\AutoReplyService;
use App\Services\ChatService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The support chat of the Mbunie VPN app, called by the VPN server on behalf of
 * its signed-in customer. Messages land in the same inbox as every other chat.
 */
class VpnSupportChatController extends Controller
{
    private const MAX_IMAGE_BYTES = 6 * 1024 * 1024;

    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function history(Request $request, ChatService $chat): JsonResponse
    {
        $conversation = $this->conversation($request);

        app(AutoReplyService::class)->processConversation($conversation);
        $chat->clearNotifications($conversation, false);
        $conversation->messages()->where('is_from_admin', true)->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        $messages = $conversation->messages()->with('replyTo')->orderByDesc('id')->limit(100)->get()->reverse()->values();

        return response()->json([
            'support_online' => User::anyAdminOnline(),
            'messages' => $messages->map(fn (ChatMessage $m) => $this->row($conversation, $m))->all(),
        ]);
    }

    public function send(Request $request, NotificationService $notifications): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4000', 'required_without:image'],
            'image' => ['nullable', 'string'],
            'reply_to_id' => ['nullable', 'integer'],
        ]);

        [$bytes, $extension] = isset($data['image']) ? $this->decodeImage($data['image']) : [null, null];
        $conversation = $this->conversation($request);

        $attachment = [];
        if ($bytes !== null) {
            $path = 'chat/'.Str::random(40).'.'.$extension;
            Storage::disk('private')->put($path, $bytes);
            $attachment = ['file_path' => $path, 'file_name' => 'photo.'.$extension];
        }

        // Only a message of this same conversation can be quoted.
        $replyTo = (int) ($data['reply_to_id'] ?? 0);
        $quotes = $replyTo && app(ChatService::class)->repliesAvailable() && $conversation->messages()->whereKey($replyTo)->exists();

        $message = $conversation->messages()->create(($quotes ? ['reply_to_id' => $replyTo] : []) + [
            'is_from_admin' => false,
            'type' => $bytes !== null ? 'image' : 'text',
            'body' => $data['body'] ?? null,
        ]);
        if ($attachment) {
            $message->forceFill($attachment)->save();
        }
        $conversation->touch();

        try {
            $notifications->notifyAdminsNewChatMessage($conversation);
        } catch (\Throwable $e) {
            report($e); // the message is saved; the bell can fail on its own
        }

        return response()->json(['data' => $this->row($conversation, $message)], 201);
    }

    /** The same short window as on the website: after it, messages are kept as a record. */
    public function edit(Request $request, ChatService $chat): JsonResponse
    {
        $data = $request->validate(['message_id' => ['required', 'integer'], 'body' => ['required', 'string', 'max:4000']]);
        $conversation = $this->conversation($request);
        $message = $conversation->messages()->whereKey($data['message_id'])->firstOrFail();

        $chat->edit($message, false, $data['body']);

        return response()->json(['data' => $this->row($conversation, $message)]);
    }

    public function delete(Request $request, ChatService $chat): JsonResponse
    {
        $data = $request->validate(['message_id' => ['required', 'integer']]);
        $conversation = $this->conversation($request);
        $message = $conversation->messages()->whereKey($data['message_id'])->firstOrFail();

        $chat->delete($message, false);

        return response()->json(['data' => $this->row($conversation, $message)]);
    }

    public function file(Request $request)
    {
        $id = (int) $request->validate(['message_id' => ['required', 'integer']])['message_id'];
        $message = $this->conversation($request)->messages()->whereKey($id)->firstOrFail();

        abort_if(! $message->file_path || ! Storage::disk('private')->exists($message->file_path), 404);

        return Storage::disk('private')->download($message->file_path, $message->file_name ?: basename($message->file_path));
    }

    /**
     * The customer's conversation. One that already carries this VPN id wins;
     * otherwise a customer with an EduHub account continues their own chat.
     */
    private function conversation(Request $request): Conversation
    {
        $customer = $request->validate([
            'customer.id' => ['required', 'integer', 'min:1'],
            'customer.name' => ['nullable', 'string', 'max:255'],
            'customer.contact' => ['nullable', 'string', 'max:255'],
            'customer.eduhub_user_id' => ['nullable', 'integer', 'min:1'],
            'customer.info' => ['nullable', 'string', 'max:255'],
        ])['customer'];

        $key = ['external_source' => Conversation::SOURCE_VPN, 'external_id' => (string) $customer['id']];
        $conversation = Conversation::where($key)->first();

        if (! $conversation) {
            $member = isset($customer['eduhub_user_id']) ? User::query()->realUsers()->find($customer['eduhub_user_id']) : null;
            $conversation = $member
                ? Conversation::firstOrCreate(['user_id' => $member->id])
                : Conversation::firstOrCreate($key);
        }

        // Seen and described without bumping the chat up the inbox.
        $conversation->timestamps = false;
        $conversation->forceFill($key + [
            'external_name' => $customer['name'] ?? null,
            'external_contact' => $customer['contact'] ?? null,
            'external_info' => $customer['info'] ?? null,
            'external_seen_at' => now(),
        ])->save();
        $conversation->timestamps = true;

        return $conversation->unsetRelation('user');
    }

    /** @return array{0:string,1:string} the bytes and the file extension */
    private function decodeImage(string $base64): array
    {
        $bytes = base64_decode($base64, true);
        $type = $bytes === false ? null : (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        if ($bytes === false || ! isset(self::IMAGE_TYPES[$type]) || strlen($bytes) > self::MAX_IMAGE_BYTES) {
            throw ValidationException::withMessages(['image' => 'Send a photo (JPG, PNG, GIF or WebP) of up to 6 MB.']);
        }

        return [$bytes, self::IMAGE_TYPES[$type]];
    }

    private function row(Conversation $conversation, ChatMessage $m): array
    {
        $p = app(ChatService::class)->payload($conversation, $m, 'user.chat.attachment', false);

        return [
            'id' => $m->id,
            'from_admin' => $p['fromAdmin'],
            'type' => $p['type'] ?? 'text',
            'body' => $p['body'],
            'has_file' => ! $p['deleted'] && (bool) $m->file_path,
            'created_at' => optional($m->created_at)->toIso8601String(),
            'deleted' => $p['deleted'],
            'edited' => $p['edited'],
            'editable' => $p['editable'],
            'deletable' => $p['deletable'],
            'reply_to' => $p['replyTo'],
        ];
    }
}
