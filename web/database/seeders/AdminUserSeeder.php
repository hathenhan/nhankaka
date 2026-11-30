<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * First administrator, from ADMIN_EMAIL / ADMIN_PASSWORD. Without a password a random one is
 * generated and printed once; an existing admin keeps their password.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = trim((string) config('site.seed.admin_email', '')) ?: 'admin@toshiko.local';
        $configured = (string) config('site.seed.admin_password', '');

        $user = User::query()->firstWhere('email', $email);

        if ($user !== null) {
            $user->forceFill(['role' => UserRole::Admin, 'is_active' => true]);

            if ($configured !== '') {
                $user->password = $configured; // hashed by the model cast
            }

            $user->save();
            $this->command?->info("Tài khoản quản trị {$email} đã có: cập nhật quyền admin.");

            return;
        }

        $password = $configured !== '' ? $configured : Str::random(16);

        $user = new User;
        $user->forceFill([
            'name' => 'Quản trị viên',
            'email' => $email,
            'password' => $password,
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);
        $user->save();

        if ($configured === '') {
            $this->command?->warn("Đã tạo tài khoản quản trị {$email} với mật khẩu ngẫu nhiên (chỉ hiển thị một lần): {$password}");
        } else {
            $this->command?->info("Đã tạo tài khoản quản trị {$email}.");
        }
    }
}
