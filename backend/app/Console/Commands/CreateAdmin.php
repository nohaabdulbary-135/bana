<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates a panel account WITH a role. Filament's own make:filament-user makes a role-less account,
 * which can no longer open the panel (SRS §4), so use this one instead.
 */
#[Signature('bana:create-admin {--name= : Full name} {--email= : Login email} {--role=general_manager : Role key}')]
#[Description('Create an admin panel account with a role (default: general manager)')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $role = Role::where('key', $this->option('role'))->first();

        if ($role === null) {
            $this->error('الدور «'.$this->option('role').'» غير موجود. الأدوار المتاحة: '.Role::pluck('key')->implode(', '));

            return self::FAILURE;
        }

        $name = $this->option('name') ?: text('الاسم', required: true);
        $email = $this->option('email') ?: text('البريد الإلكتروني', required: true);
        // Asked interactively so the password never lands in the shell history.
        $password = password('كلمة المرور (8 أحرف على الأقل)', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            ['name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email', 'password' => 'required|string|min:8'],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role_id' => $role->id]);

        $this->info("تم إنشاء الحساب {$email} بدور «{$role->name}».");

        return self::SUCCESS;
    }
}
