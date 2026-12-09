<?php

use App\Filament\Resources\BranchStocks\Pages\ListBranchStocks;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('seeds the default roles with the general manager as super role', function () {
    expect(Role::pluck('key')->all())->toContain('general_manager', 'content_manager', 'branch_staff', 'optics_technician', 'doctor')
        ->and(Role::where('key', 'general_manager')->first()->is_super)->toBeTrue()
        ->and(Role::where('key', 'branch_staff')->first()->is_branch_scoped)->toBeTrue();
});

it('grants the general manager everything and others only what their role lists', function () {
    $manager = User::factory()->create();
    $content = User::factory()->withRole('content_manager')->create();

    expect($manager->hasPermission('users.manage'))->toBeTrue()
        ->and($manager->hasPermission('anything.new'))->toBeTrue()
        ->and($content->hasPermission('catalog.manage'))->toBeTrue()
        ->and($content->hasPermission('settings.manage'))->toBeFalse()
        ->and($content->hasPermission('users.manage'))->toBeFalse();
});

it('keeps inactive and role-less accounts out of the panel', function () {
    $panel = Filament::getPanel('admin');

    expect(User::factory()->create()->canAccessPanel($panel))->toBeTrue()
        ->and(User::factory()->create(['is_active' => false])->canAccessPanel($panel))->toBeFalse()
        ->and(User::factory()->create(['role_id' => null])->canAccessPanel($panel))->toBeFalse()
        ->and(User::factory()->create(['is_active' => false])->hasPermission('catalog.manage'))->toBeFalse();
});

it('shows each role only the areas its permissions open', function () {
    $this->actingAs(User::factory()->withRole('content_manager')->create());

    $this->get('/admin/products')->assertOk();
    $this->get('/admin/branch-stocks')->assertForbidden();
    $this->get('/admin/branches')->assertForbidden();
    $this->get('/admin/currencies')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();
    $this->get('/admin/roles')->assertForbidden();
});

it('restricts branch staff to the stock of their own branch and hides imports', function () {
    $own = Branch::factory()->create();
    $other = Branch::factory()->create();
    $ownStock = BranchStock::factory()->for($own)->create();
    $otherStock = BranchStock::factory()->for($other)->create();
    $this->actingAs(User::factory()->withRole('branch_staff')->create(['branch_id' => $own->id]));

    Livewire::test(ListBranchStocks::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$ownStock])
        ->assertCanNotSeeTableRecords([$otherStock])
        ->assertActionHidden('importExcel')
        ->assertActionHidden('downloadTemplate');
});

it('lets the general manager create a user and requires a branch for branch-scoped roles', function () {
    $this->actingAs(User::factory()->create());
    $branch = Branch::factory()->create();
    $branchStaff = Role::where('key', 'branch_staff')->first();
    $content = Role::where('key', 'content_manager')->first();

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'موظف فرع', 'email' => 'staff@example.com', 'password' => 'secret-pass-1', 'role_id' => $branchStaff->id, 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['branch_id' => 'required']);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'موظف فرع', 'email' => 'staff@example.com', 'password' => 'secret-pass-1', 'role_id' => $branchStaff->id, 'branch_id' => $branch->id, 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'مدير محتوى', 'email' => 'content@example.com', 'password' => 'secret-pass-2', 'role_id' => $content->id, 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::where('email', 'staff@example.com')->first())->branch_id->toBe($branch->id)->restrictedBranchId()->toBe($branch->id)
        ->and(User::where('email', 'content@example.com')->first()->restrictedBranchId())->toBeNull();
    Livewire::test(ListUsers::class)->assertOk();
});

it('creates a custom role with chosen permissions but never edits the super role', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'موظف مبيعات', 'key' => 'Sales_Staff', 'permissions' => ['catalog.manage']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Role::where('key', 'sales_staff')->first())->permissions->toBe(['catalog.manage']);

    $super = Role::where('key', 'general_manager')->first();
    Livewire::test(EditRole::class, ['record' => $super->getKey()])
        ->assertFormFieldDisabled('permissions')
        ->assertActionHidden('delete');
});

it('refuses to delete a role that still has staff', function () {
    $this->actingAs(User::factory()->create());
    $role = Role::where('key', 'content_manager')->first();
    User::factory()->withRole('content_manager')->create();

    Livewire::test(EditRole::class, ['record' => $role->getKey()])->assertActionHidden('delete');
});

it('lets only a super user assign the super role', function () {
    Role::where('key', 'content_manager')->update(['permissions' => ['users.manage']]);
    $admin = User::factory()->withRole('content_manager')->create();
    $super = Role::where('key', 'general_manager')->first();
    $content = Role::where('key', 'content_manager')->first();
    $this->actingAs($admin);

    Livewire::test(CreateUser::class)
        ->assertFormFieldExists('role_id', fn ($field): bool => ! array_key_exists($super->id, $field->getOptions()) && array_key_exists($content->id, $field->getOptions()))
        ->fillForm(['name' => 'متسلل', 'email' => 'x@example.com', 'password' => 'secret-pass-1', 'role_id' => $super->id, 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['role_id']);

    Livewire::test(EditUser::class, ['record' => $admin->getKey()])
        ->fillForm(['role_id' => $super->id])
        ->call('save')
        ->assertHasFormErrors(['role_id']);

    expect(User::where('email', 'x@example.com')->exists())->toBeFalse()
        ->and($admin->fresh()->role_id)->toBe($content->id);

    $this->actingAs(User::factory()->create());
    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'مدير', 'email' => 'gm@example.com', 'password' => 'secret-pass-1', 'role_id' => $super->id, 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();
});
