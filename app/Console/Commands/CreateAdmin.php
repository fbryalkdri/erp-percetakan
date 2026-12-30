<?php

namespace App\Console\Commands;

use App\Models\User;
use App\UserRole;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[Signature('app:create-admin {email : Email akun} {--name= : Nama pengguna} {--role=admin : master_admin atau admin}')]
#[Description('Buat akun Master Admin atau Admin dengan hak akses yang sama')]
class CreateAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $attributes = [
            'email' => Str::lower(trim($this->argument('email'))),
            'name' => $this->option('name') ?? 'Admin Contoh',
            'role' => $this->option('role'),
        ];
        $validator = Validator::make($attributes, [
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::enum(UserRole::class)],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $generatedPassword = ! $this->input->isInteractive();
        $password = $generatedPassword ? Str::random(24) : $this->secret('Kata sandi (minimal 12 karakter)');
        $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', 'min:12', 'not_regex:/[\x00-\x1F\x7F]/']]);

        if ($validator->fails() || strlen($password) > 72) {
            $this->error('Kata sandi minimal 12 karakter, maksimal 72 byte, tanpa karakter kontrol.');

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill($attributes + ['password' => Hash::make($password)])->save();

        $this->info($user->role->label().' berhasil dibuat: '.$user->email);
        if ($generatedPassword) {
            $this->line('Kata sandi: '.$password);
        }

        return self::SUCCESS;
    }
}
