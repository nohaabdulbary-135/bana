<?php

use App\Filament\Resources\Conversations\Pages\ViewConversation;
use App\Models\AuditLog;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use App\Models\User;
use App\Notifications\ChatReplyNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Http::fake();
    $this->customer = Customer::factory()->create();
});

it('creates the thread on the first message and returns only new ones when polled', function () {
    $this->actingAs($this->customer, 'customer');
    $this->getJson('/api/v1/me/chat')->assertOk()->assertJsonCount(0, 'data');

    $first = $this->postJson('/api/v1/me/chat/messages', ['body' => 'مرحبا'])->assertCreated()->assertJsonPath('data.from', 'customer')->json('data.id');
    $this->postJson('/api/v1/me/chat/messages', ['body' => 'عندي سؤال'])->assertCreated();

    expect(Conversation::count())->toBe(1);
    // A real request loads a fresh customer; the test reuses one object whose relation was cached before the thread existed.
    $this->actingAs($this->customer->fresh(), 'customer');
    $this->getJson('/api/v1/me/chat')->assertJsonCount(2, 'data');
    $this->getJson("/api/v1/me/chat?after={$first}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'عندي سؤال');
});

it('needs text or a photo and validates the photo', function () {
    $this->actingAs($this->customer, 'customer');

    $this->postJson('/api/v1/me/chat/messages', ['body' => '  '])->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->postJson('/api/v1/me/chat/messages', ['body' => str_repeat('a', 2001)])->assertUnprocessable();
    $this->post('/api/v1/me/chat/messages', ['image' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
    $this->post('/api/v1/me/chat/messages', ['image' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.has_image', true);
});

it('serves a chat photo only to the thread owner, from the private disk', function () {
    $this->actingAs($this->customer, 'customer');
    $this->post('/api/v1/me/chat/messages', ['image' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json']);
    $message = Message::first();

    Storage::disk('local')->assertExists($message->image_path);
    $this->get("/api/v1/me/chat/messages/{$message->id}/image")->assertOk();
    $this->actingAs(Customer::factory()->create(), 'customer')->get("/api/v1/me/chat/messages/{$message->id}/image")->assertNotFound();
});

it('keeps threads private between customers', function () {
    $other = Conversation::create(['customer_id' => Customer::factory()->create()->id]);
    $other->messages()->create(['sender' => 'customer', 'body' => 'سر']);

    $this->actingAs($this->customer, 'customer')->getJson('/api/v1/me/chat')->assertOk()->assertJsonCount(0, 'data');
});

it('lets a technician reply, notifies the customer once, and marks messages read', function () {
    $this->actingAs($this->customer, 'customer')->postJson('/api/v1/me/chat/messages', ['body' => 'مرحبا']);
    $conversation = Conversation::first();
    $technician = User::factory()->withRole('optics_technician')->create();

    $page = Livewire::actingAs($technician, 'web')->test(ViewConversation::class, ['record' => $conversation->id]);
    $page->callAction('reply', ['body' => 'أهلًا بك']);
    $page->callAction('reply', ['body' => 'رد ثانٍ']);

    expect(Message::where('sender', 'customer')->first()->read_at)->not->toBeNull()
        ->and($this->customer->notifications()->where('type', ChatReplyNotification::class)->count())->toBe(1)
        ->and(AuditLog::where('action', 'conversation.viewed')->count())->toBe(1);

    $this->actingAs($this->customer, 'customer')->getJson('/api/v1/me/chat')->assertJsonCount(3, 'data')->assertJsonPath('data.1.from', 'staff');
    expect(Message::where('sender', 'staff')->whereNull('read_at')->count())->toBe(0);
});

it('limits a doctor to assigned threads and audits the photo access', function () {
    $doctor = User::factory()->withRole('doctor')->create();
    $mine = Conversation::create(['customer_id' => $this->customer->id, 'assigned_to' => $doctor->id]);
    $theirs = Conversation::create(['customer_id' => Customer::factory()->create()->id]);
    Storage::disk('local')->put('chat/a.jpg', 'x');
    $photo = $mine->messages()->create(['sender' => 'customer', 'image_path' => 'chat/a.jpg']);

    $this->actingAs($doctor, 'web')->get("/admin/conversations/{$mine->id}")->assertOk();
    $this->actingAs($doctor, 'web')->get("/admin/conversations/{$theirs->id}")->assertNotFound();
    $this->get("/admin/chat-images/{$photo->id}")->assertOk();
    expect(AuditLog::where('action', 'conversation.image_viewed')->count())->toBe(1);

    $this->actingAs(User::factory()->withRole('doctor')->create(), 'web')->get("/admin/chat-images/{$photo->id}")->assertForbidden();
    $this->actingAs(User::factory()->withRole('content_manager')->create(), 'web')->get('/admin/conversations')->assertForbidden();
});

it('lets a technician assign a thread to a doctor', function () {
    $doctor = User::factory()->withRole('doctor')->create();
    $conversation = Conversation::create(['customer_id' => $this->customer->id]);

    Livewire::actingAs(User::factory()->withRole('optics_technician')->create(), 'web')->test(ViewConversation::class, ['record' => $conversation->id])
        ->callAction('assign', ['user_id' => $doctor->id]);

    expect($conversation->refresh()->assigned_to)->toBe($doctor->id);
});

it('loads the latest 100 messages oldest first, then polls forward', function () {
    $conversation = Conversation::create(['customer_id' => $this->customer->id]);
    foreach (range(1, 120) as $i) {
        $conversation->messages()->create(['sender' => 'customer', 'body' => "رسالة {$i}"]);
    }
    $this->actingAs($this->customer, 'customer');

    $response = $this->getJson('/api/v1/me/chat')->assertOk()->assertJsonCount(100, 'data')
        ->assertJsonPath('data.0.body', 'رسالة 21')
        ->assertJsonPath('data.99.body', 'رسالة 120');

    $first = Message::where('body', 'رسالة 1')->value('id');
    $this->getJson("/api/v1/me/chat?after={$first}")->assertJsonCount(100, 'data')->assertJsonPath('data.0.body', 'رسالة 2');
    expect($response->json('data.99.id'))->toBeGreaterThan($response->json('data.0.id'));
});
