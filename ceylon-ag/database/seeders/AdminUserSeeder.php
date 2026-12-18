<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the first administrator only when none exists. Set ADMIN_EMAIL and
 * ADMIN_PASSWORD in .env; without a password a random one is generated and shown once.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('role', User::ROLE_ADMIN)->exists()) {
            $this->command?->info('An administrator already exists. Skipping.');

            return;
        }

        $email = env('ADMIN_EMAIL', 'admin@ceylonag.local');
        $password = env('ADMIN_PASSWORD') ?: Str::password(16);

        $admin = new User([
            'name' => 'Administrator',
            'email' => $email,
            'password' => $password,
            'status' => User::STATUS_APPROVED,
            'is_active' => true,
        ]);
        $admin->role = User::ROLE_ADMIN;
        $admin->email_verified_at = now();
        $admin->save();

        $this->command?->warn("Administrator created: {$email}");

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Generated password (shown once, change it after logging in): {$password}");
        }
    }
}
