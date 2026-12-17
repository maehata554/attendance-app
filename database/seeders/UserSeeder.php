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
        $password = Hash::make('password');
        $verifiedAt = now();

        collect([
            [
                'name' => 'ユーザー１',
                'email' => 'user1@example.com',
                'password' => $password,
                'email_verified_at' => $verifiedAt,
            ],
            [
                'name' => 'ユーザー２',
                'email' => 'user2@example.com',
                'password' => $password,
                'email_verified_at' => $verifiedAt,
            ],
            [
                'name' => 'ユーザー３',
                'email' => 'user3@example.com',
                'password' => $password,
                'email_verified_at' => $verifiedAt,
            ],
        ])->each(function (array $userData): void {
            User::query()->updateOrCreate(
                ['email' => $userData['email']],
                [
                    'name' => $userData['name'],
                    'password' => $userData['password'],
                    'email_verified_at' => $userData['email_verified_at'],
                ]
            );
        });
    }
}