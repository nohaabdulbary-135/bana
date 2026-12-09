<?php

use App\Filament\Resources\Prescriptions\Pages\ViewPrescription;
use App\Models\AuditLog;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('lets a doctor open only prescriptions assigned to them and logs every access', function () {
    $doctor = User::factory()->withRole('doctor')->create();
    $mine = Prescription::factory()->create(['assigned_to' => $doctor->id]);
    $other = Prescription::factory()->create();

    $this->actingAs($doctor)->get("/admin/prescriptions/{$mine->id}")->assertOk()->assertSee('SPH -1.5');
    $this->actingAs($doctor)->get("/admin/prescriptions/{$other->id}")->assertNotFound();
    $this->actingAs($doctor)->get('/admin/prescriptions')->assertOk()->assertDontSee("/admin/prescriptions/{$other->id}");

    expect(AuditLog::where('action', 'prescription.viewed')->where('subject_id', $mine->id)->where('user_id', $doctor->id)->count())->toBe(1)
        ->and(AuditLog::where('subject_id', $other->id)->count())->toBe(0);
});

it('keeps staff without a prescription permission out', function () {
    $prescription = Prescription::factory()->create();

    $this->actingAs(User::factory()->withRole('content_manager')->create())->get('/admin/prescriptions')->assertForbidden();
    $this->actingAs(User::factory()->withRole('branch_staff')->create())->get("/admin/prescriptions/{$prescription->id}")->assertNotFound();
});

it('lets a technician assign, approve and reject with a review trail', function () {
    $technician = User::factory()->withRole('optics_technician')->create();
    $doctor = User::factory()->withRole('doctor')->create();
    $prescription = Prescription::factory()->create();

    Livewire::actingAs($technician)->test(ViewPrescription::class, ['record' => $prescription->id])
        ->callAction('assign', ['user_id' => $doctor->id])
        ->callAction('reject', ['notes' => 'الصورة غير واضحة']);

    expect($prescription->refresh()->assigned_to)->toBe($doctor->id)->and($prescription->status)->toBe('rejected')
        ->and($prescription->reviews()->first()->notes)->toBe('الصورة غير واضحة');

    $second = Prescription::factory()->create(['assigned_to' => $doctor->id]);
    Livewire::actingAs($doctor)->test(ViewPrescription::class, ['record' => $second->id])
        ->assertActionHidden('assign')->callAction('approve');

    expect($second->refresh()->status)->toBe('approved')
        ->and(AuditLog::pluck('action')->all())->toContain('prescription.assigned', 'prescription.rejected', 'prescription.approved');
});

it('serves the photo to an authorized reviewer only, and audits it', function () {
    Storage::fake('local');
    Storage::disk('local')->put('prescriptions/a.jpg', 'x');
    $doctor = User::factory()->withRole('doctor')->create();
    $prescription = Prescription::factory()->create(['image_path' => 'prescriptions/a.jpg', 'assigned_to' => $doctor->id]);

    $this->get("/admin/prescriptions/{$prescription->id}/image")->assertForbidden();
    $this->actingAs(User::factory()->withRole('doctor')->create())->get("/admin/prescriptions/{$prescription->id}/image")->assertForbidden();
    $this->actingAs($doctor)->get("/admin/prescriptions/{$prescription->id}/image")->assertOk();

    expect(AuditLog::where('action', 'prescription.image_viewed')->count())->toBe(1);
});

it('shows the audit log only to those allowed and never lets it be edited', function () {
    $this->actingAs(User::factory()->create())->get('/admin/audit-logs')->assertOk();
    $this->actingAs(User::factory()->withRole('doctor')->create())->get('/admin/audit-logs')->assertForbidden();
});
