<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    /**
     * Jalankan seeder data customer awal yang terhubung ke akun user.
     */
    public function run(): void
    {
        $regularUser = User::where('email', 'user@example.com')->first();

        if ($regularUser) {
            Customer::updateOrCreate(
                ['email' => $regularUser->email],
                [
                    'user_id' => $regularUser->id,
                    'name'    => $regularUser->name,
                    'phone'   => '081234567890',
                    'address' => 'Jl. Kyai Tapa No. 1, Jakarta Barat',
                ]
            );
        }
    }
}
