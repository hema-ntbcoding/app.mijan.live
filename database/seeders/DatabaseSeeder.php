<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@mijan.live'],
            [
                'role' => 'admin',
                'first_name' => 'Mijan',
                'last_name' => 'Admin',
                'username' => 'admin',
                'country_code' => '+91',
                'mobile' => '9000000001',
                'password' => 'password',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $traders = [
            [
                'first_name' => 'Rahul',
                'last_name' => 'Sharma',
                'username' => 'trader',
                'email' => 'trader@mijan.live',
                'mobile' => '9000000002',
            ],
            [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'username' => 'johndoe',
                'email' => 'john@mijan.live',
                'mobile' => '9000000003',
            ],
            [
                'first_name' => 'Jane',
                'last_name' => 'Smith',
                'username' => 'janesmith',
                'email' => 'jane@mijan.live',
                'mobile' => '9000000004',
            ],
        ];

        foreach ($traders as $account) {
            User::firstOrCreate(
                ['email' => $account['email']],
                array_merge($account, [
                    'role' => 'trader',
                    'created_by' => $admin->id,
                    'country_code' => '+91',
                    'password' => 'password',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ])
            );
        }

        $this->call(MarketDataSeeder::class);
    }
}
