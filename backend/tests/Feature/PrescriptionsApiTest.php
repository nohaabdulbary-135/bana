<?php

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\LensPrice;
use App\Models\LensType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Prescription;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
});

$values = ['consent' => true, 'label' => 'وصفتي', 'right' => ['sph' => -1.5, 'cyl' => -0.5, 'axis' => 90], 'left' => ['sph' => -1.0], 'pd' => 62];

it('saves typed values encrypted and hides them from other customers', function () use ($values) {
    $this->postJson('/api/v1/me/prescriptions', $values)->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.values.right.sph', -1.5);

    expect(DB::table('prescriptions')->value('values'))->not->toContain('sph');

    $this->getJson('/api/v1/me/prescriptions')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs(Customer::factory()->create(), 'customer');
    $this->getJson('/api/v1/me/prescriptions')->assertOk()->assertJsonCount(0, 'data');
    $this->deleteJson('/api/v1/me/prescriptions/'.Prescription::first()->id)->assertNotFound();
});

it('saves a photo on the private disk and serves it only to its owner', function () {
    $this->post('/api/v1/me/prescriptions', ['consent' => true, 'image' => UploadedFile::fake()->image('rx.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.has_image', true)->assertJsonPath('data.values', null);

    $prescription = Prescription::first();
    Storage::disk('local')->assertExists($prescription->image_path);
    Storage::disk('public')->assertMissing($prescription->image_path);

    $this->get("/api/v1/me/prescriptions/{$prescription->id}/image")->assertOk();
    $this->actingAs(Customer::factory()->create(), 'customer');
    $this->get("/api/v1/me/prescriptions/{$prescription->id}/image")->assertNotFound();
});

it('requires values or a photo and validates both', function () use ($values) {
    $this->postJson('/api/v1/me/prescriptions', ['consent' => true, 'label' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->postJson('/api/v1/me/prescriptions', [...$values, 'right' => ['sph' => 30]])->assertUnprocessable();
    $this->post('/api/v1/me/prescriptions', ['consent' => true, 'image' => UploadedFile::fake()->create('rx.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('deletes a prescription with its photo', function () {
    $this->post('/api/v1/me/prescriptions', ['consent' => true, 'image' => UploadedFile::fake()->image('rx.jpg')], ['Accept' => 'application/json']);
    $prescription = Prescription::first();

    $this->deleteJson("/api/v1/me/prescriptions/{$prescription->id}")->assertNoContent();
    Storage::disk('local')->assertMissing($prescription->image_path);
});

it('orders with a saved prescription: freezes its values, links it and refuses rejected ones', function () use ($values) {
    $branch = Branch::factory()->create();
    $variant = ProductVariant::factory()->create(['price' => 1000000]);
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 5]);
    $type = LensType::factory()->create();
    LensPrice::factory()->for($type)->create(['price' => 500000]);
    $saved = $this->postJson('/api/v1/me/prescriptions', $values)->json('data.id');

    $payload = fn (int $id) => [
        'fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'lens' => ['type_id' => $type->id, 'rx' => ['mode' => 'saved', 'prescription_id' => $id]]]],
    ];

    $this->postJson('/api/v1/orders', $payload($saved))->assertCreated()
        ->assertJsonPath('data.subtotal', 1500000)->assertJsonPath('data.items.0.rx_mode', 'saved');

    $item = OrderItem::first();
    expect($item->prescription_id)->toBe($saved)->and($item->prescription['right']['sph'])->toEqual(-1.5);

    Prescription::find($saved)->update(['status' => 'rejected']);
    $this->postJson('/api/v1/orders', $payload($saved))->assertUnprocessable();

    $this->actingAs(Customer::factory()->create(), 'customer');
    $this->postJson('/api/v1/orders', $payload($saved))->assertUnprocessable();
    expect(Order::count())->toBe(1);
});

it('keeps nothing medical without the customer\'s agreement, and records when they agreed', function () use ($values) {
    foreach ([[], ['consent' => false]] as $answer) {
        $this->postJson('/api/v1/me/prescriptions', [...Arr::except($values, 'consent'), ...$answer])->assertUnprocessable()->assertJsonValidationErrors('consent');
    }
    expect(Prescription::count())->toBe(0);

    // A photo upload sends form text, not a JSON boolean.
    $this->post('/api/v1/me/prescriptions', ['consent' => '1', 'image' => UploadedFile::fake()->image('rx.jpg')], ['Accept' => 'application/json'])->assertCreated();
    expect(Prescription::first()->consented_at)->not->toBeNull();
});
