<?php

use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Models\Broadcast;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Channels\ExpoPushChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('puts an offer in every inbox and pushes it only to those who asked', function () {
    Http::fake([ExpoPushChannel::ENDPOINT => Http::response(['data' => [['status' => 'ok']]])]);
    $asked = Customer::factory()->create(['offers_opt_in' => true]);
    $asked->pushTokens()->create(['token' => 'ExponentPushToken[yes]']);
    $other = Customer::factory()->create();
    $other->pushTokens()->create(['token' => 'ExponentPushToken[no]']);

    $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'general_manager')->value('id')]), 'web');
    Livewire::test(ListBroadcasts::class)->callAction('send', ['title' => 'العيد', 'body' => 'خصم 20%', 'opens_sale' => true])->assertHasNoActionErrors();

    expect(Broadcast::sole())->recipients->toBe(2)->devices->toBe(1)
        ->and($other->notifications()->sole()->data)->toBe(['title' => 'العيد', 'body' => 'خصم 20%', 'data' => ['type' => 'offers']]);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request[0]['to'] === 'ExponentPushToken[yes]' && count($request->data()) === 1);
});

it('does not send the same offer twice when the button is pressed again', function () {
    Http::fake([ExpoPushChannel::ENDPOINT => Http::response(['data' => []])]);
    Customer::factory()->create();

    $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'general_manager')->value('id')]), 'web');
    $offer = ['title' => 'العيد', 'body' => 'خصم 20%', 'opens_sale' => true];
    Livewire::test(ListBroadcasts::class)->callAction('send', $offer);
    Livewire::test(ListBroadcasts::class)->callAction('send', $offer);

    expect(Broadcast::count())->toBe(1)
        ->and(Customer::sole()->notifications()->count())->toBe(1);
});

it('lets the customer turn offers on, and signing out everywhere forgets their devices', function () {
    $customer = Customer::factory()->create(['name' => 'سارة']);
    $customer->pushTokens()->create(['token' => 'ExponentPushToken[a]']);
    $this->actingAs($customer, 'customer');

    $this->patchJson('/api/v1/me', ['offers_opt_in' => true])->assertOk()->assertJsonPath('data.offers_opt_in', true)->assertJsonPath('data.name', 'سارة');
    $this->postJson('/api/v1/auth/logout-all')->assertNoContent();
    expect($customer->pushTokens()->count())->toBe(0);
});
