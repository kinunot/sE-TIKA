<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'demo@etika.test'],
            ['name' => 'Demo Trainee', 'password' => 'ChangeMe-Demo-2026!']
        );

        $admin = User::updateOrCreate(
            ['email' => 'admin@etika.test'],
            ['name' => 'Admin', 'password' => 'ChangeMe-Admin-2026!']
        );
        $admin->forceFill(['role' => 'admin'])->save();
    }
}