<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use App\Models\User;
use App\Services\StaffAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed-in customer's threads with the team: one per chosen doctor or technician, and one per topic for
 * «whoever is available». Clients poll `?after=<last id>`; the message text and photos
 * are private and never logged. (A push channel such as Reverb can replace polling later without changing this shape.)
 */
class ChatController extends Controller
{
    /** The doctors or technicians to choose from: names and branches only. */
    public function staff(Request $request): JsonResponse
    {
        return response()->json(['data' => User::chatStaff($this->topic($request))->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'branch' => $user->branch?->name,
        ])]);
    }

    public function index(Request $request): JsonResponse
    {
        $conversation = $this->conversation($request);

        if ($conversation === null) {
            return response()->json(['data' => [], 'meta' => ['assignee' => null]]);
        }

        // Opening the thread marks the team's messages as read.
        $conversation->messages()->where('sender', 'staff')->whereNull('read_at')->update(['read_at' => now()]);

        // Polling (`after`) gets the next messages in order; the first load gets the latest 100, oldest first.
        $messages = $request->integer('after') > 0
            ? $conversation->messages()->where('id', '>', $request->integer('after'))->orderBy('id')->limit(100)->get()
            : $conversation->messages()->orderByDesc('id')->limit(100)->get()->reverse();

        return response()->json([
            'data' => $messages->map(fn (Message $message): array => $this->payload($message))->values(),
            'meta' => ['assignee' => $conversation->assignee?->name],
        ]);
    }

    public function store(SendMessageRequest $request): JsonResponse
    {
        $conversation = $this->conversation($request) ?? $this->open($request);

        $message = $conversation->messages()->create([
            'sender' => 'customer',
            'body' => filled($request->input('body')) ? trim($request->input('body')) : null,
            'image_path' => $request->file('image')?->store('chat', 'local'),
        ]);
        $conversation->update(['last_message_at' => now()]);
        app(StaffAlerts::class)->customerMessage($conversation);

        return response()->json(['data' => $this->payload($message)], 201);
    }

    public function image(Request $request, int $message): StreamedResponse
    {
        $record = Message::whereKey($message)
            ->whereHas('conversation', fn ($query) => $query->where('customer_id', $this->customer($request)->id))
            ->firstOrFail();

        abort_unless($record->image_path && Storage::disk('local')->exists($record->image_path), 404);

        return Storage::disk('local')->response($record->image_path, null, ['Cache-Control' => 'private, no-store']);
    }

    private function conversation(Request $request): ?Conversation
    {
        $threads = $this->customer($request)->conversations()->where('topic', $this->topic($request));
        $staff = $request->integer('staff');

        if ($staff === 0) {
            return $threads->whereNull('staff_id')->first();
        }

        // Their own thread with this person, or else an older general one that was assigned to them.
        return (clone $threads)->where('staff_id', $staff)->first()
            ?? $threads->whereNull('staff_id')->where('assigned_to', $staff)->first();
    }

    private function open(Request $request): Conversation
    {
        $topic = $this->topic($request);
        $staff = $request->integer('staff');

        if ($staff !== 0 && ! User::chatStaff($topic)->contains('id', $staff)) {
            throw ValidationException::withMessages(['staff' => 'هذا المختص غير متاح حاليًا، اختر غيره.']);
        }

        return $this->customer($request)->conversations()->firstOrCreate(
            ['topic' => $topic, 'staff_id' => $staff ?: null],
            ['assigned_to' => $staff ?: null],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Message $message): array
    {
        return [
            'id' => $message->id,
            'from' => $message->sender,
            'body' => $message->body,
            'has_image' => $message->image_path !== null,
            'read' => $message->read_at !== null,
            'created_at' => $message->created_at->toIso8601String(),
        ];
    }

    /**
     * Which thread: the technician's (default) or the doctor's, from `?with=` or the body.
     */
    private function topic(Request $request): string
    {
        $topic = $request->input('with', 'technician');

        return array_key_exists($topic, Conversation::TOPICS) ? $topic : 'technician';
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
