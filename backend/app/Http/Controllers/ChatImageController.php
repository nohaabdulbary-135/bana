<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A chat photo for staff: only for those allowed in the thread, and every opening is audited (SRS §4).
 */
class ChatImageController extends Controller
{
    public function __invoke(Request $request, Message $message): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user && $user->canAccessConversation($message->conversation), 403);
        abort_unless($message->image_path && Storage::disk('local')->exists($message->image_path), 404);

        AuditLog::record('conversation.image_viewed', $message->conversation, $user, ['message_id' => $message->id]);

        return Storage::disk('local')->response($message->image_path, null, ['Cache-Control' => 'private, no-store']);
    }
}
