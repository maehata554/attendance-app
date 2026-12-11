<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // ユーザー１（一般ユーザー）
        User::factory()->create([
            'name' => 'ユーザー１',
            'email' => 'user1@example.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        // ユーザー２（一般ユーザー）
        User::factory()->create([
            'name' => 'ユーザー２',
            'email' => 'user2@example.com',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        // Removed extra closing bracket
    }
}
