<?php

namespace App\Http\Controllers;

use App\Models\HubInboxEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * POST /api/hub/events — receives a signed event from EDU / MChat / VPN.
 *
 * Idempotent on the event id: a retry of something already handled answers
 * "duplicate". A handler failure answers 500 so the sender retries later.
 */
class HubEventController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'type' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.]+$/'],
            'source' => ['required', 'string', 'max:20'],
            'occurred_at' => ['required', 'date'],
            'data' => ['nullable', 'array'],
        ]);

        if ($data['source'] !== $request->attributes->get('hub_source')) {
            return response()->json(['error' => 'source_mismatch'], 422);
        }

        $event = HubInboxEvent::where('event_id', $data['id'])->first();
        if ($event && $event->status !== 'failed') {
            return response()->json(['status' => 'duplicate']);
        }

        try {
            $event ??= HubInboxEvent::create([
                'event_id' => $data['id'],
                'source' => $data['source'],
                'type' => $data['type'],
                'payload' => $data,
                'status' => 'received',
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['status' => 'duplicate']);
        }

        // Not config("hub.handlers.{$type}"): the dots in "hub.ping" would nest.
        $handler = config('hub.handlers', [])[$data['type']] ?? null;
        if (! $handler) {
            $event->update(['status' => 'ignored', 'processed_at' => now()]);

            return response()->json(['status' => 'ignored']);
        }

        try {
            app($handler)($event);
        } catch (Throwable $e) {
            report($e);
            $event->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 1000)]);

            return response()->json(['status' => 'failed'], 500);
        }

        $event->update(['status' => 'processed', 'processed_at' => now(), 'error' => null]);

        return response()->json(['status' => 'processed']);
    }
}
