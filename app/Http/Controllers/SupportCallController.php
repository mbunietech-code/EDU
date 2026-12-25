<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\SupportCallService;
use App\Services\VideoHelpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportCallController extends Controller
{
    public function __construct(protected SupportCallService $calls)
    {
    }

    /** Staff: ring the customer of this conversation and go into the room. */
    public function store(Request $request, Conversation $conversation)
    {
        abort_unless(VideoHelpService::canAnswer($request->user()), 403);

        $room = $this->calls->call($conversation, $request->user());

        return redirect()->route('learn.rooms.live', ['room' => $room, 'live' => 1]);
    }

    /** Customer: is Support Hub ringing me? */
    public function ringing(Request $request): JsonResponse
    {
        return response()->json(['join_url' => $this->calls->ringingFor($request->user())]);
    }

    /** Customer answered or declined: stop ringing. */
    public function stop(Request $request): JsonResponse
    {
        $this->calls->stopRinging($request->user());

        return response()->json(['ok' => true]);
    }
}
