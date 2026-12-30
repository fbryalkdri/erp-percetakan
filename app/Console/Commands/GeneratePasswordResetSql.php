<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('app:password-reset-sql {email : Email akun di hosting} {--id= : ID akun di hosting} {--database= : Nama database hosting}')]
#[Description('Buat file SQL reset password untuk diimpor ke phpMyAdmin')]
class GeneratePasswordResetSql extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $data = [
            'email' => Str::lower(trim($this->argument('email'))),
            'id' => $this->option('id'),
            'database' => $this->option('database'),
        ];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:254'],
            'id' => ['required', 'integer', 'min:1'],
            'database' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9_]+\z/'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        if (! $this->input->isInteractive()) {
            $this->error('Jalankan secara interaktif untuk memasukkan password baru secara tersembunyi.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password baru (minimal 12 karakter)', false);
        $confirmation = (string) $this->secret('Ulangi password baru', false);
        $validator = Validator::make(['password' => $password, 'password_confirmation' => $confirmation], [
            'password' => ['required', 'string', 'min:12', 'confirmed', 'not_regex:/[\x00-\x1F\x7F]/'],
        ]);
        if ($validator->fails() || strlen($password) > 72) {
            $this->error('Gunakan password minimal 12 karakter, maksimal 72 byte, tanpa karakter kontrol, dengan konfirmasi yang sama.');

            return self::FAILURE;
        }

        $hasher = Hash::driver('bcrypt');
        $hash = $hasher->make($password, ['rounds' => 12]);
        if (! $hasher->check($password, $hash)) {
            $this->error('Hash password gagal diverifikasi. File SQL tidak dibuat.');

            return self::FAILURE;
        }

        $table = '`'.$data['database'].'`.`users`';
        $id = (int) $data['id'];
        $email = 'CONVERT(0x'.bin2hex($data['email']).' USING utf8mb4) COLLATE utf8mb4_unicode_ci';
        $where = "WHERE `reset_user`.`id` = {$id} AND `reset_user`.`email` = {$email}";
        $sql = <<<SQL
-- Contoh ERP: pembaruan password akun ID {$id}.
-- Impor melalui phpMyAdmin. Periksa hasil_reset setelah impor.
-- Password dan sesi diubah bersama dalam satu UPDATE atomik pada InnoDB.
UPDATE {$table} AS `reset_user`
LEFT JOIN `{$data['database']}`.`sessions` AS `reset_session`
    ON `reset_session`.`user_id` = `reset_user`.`id`
SET `reset_user`.`password` = '{$hash}',
    `reset_user`.`remember_token` = NULL,
    `reset_user`.`updated_at` = NOW(),
    `reset_session`.`payload` = '',
    `reset_session`.`user_id` = NULL,
    `reset_session`.`last_activity` = 0
{$where};

SELECT `reset_user`.`id`, `reset_user`.`email`, `reset_user`.`role`,
    CASE WHEN CAST(`reset_user`.`password` AS BINARY) = CAST('{$hash}' AS BINARY)
         THEN 'PASSWORD_BARU_TERPASANG' ELSE 'BELUM_BERUBAH' END AS `hasil_reset`
FROM {$table} AS `reset_user`
{$where};

SQL;
        $file = 'contoh-password-reset-'.$id.'-'.Str::uuid().'.sql';
        $disk = Storage::disk('local');
        if (! $disk->put($file, $sql)) {
            $this->error('File SQL gagal disimpan. Periksa izin folder storage/app/private.');

            return self::FAILURE;
        }

        $this->info('Hash bcrypt sudah diverifikasi. Database belum diubah.');
        $this->line('File SQL: '.$disk->path($file));
        $this->line('Impor file tersebut melalui phpMyAdmin. Pastikan hasil_reset = PASSWORD_BARU_TERPASANG.');

        return self::SUCCESS;
    }
}
