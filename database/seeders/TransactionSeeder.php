<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Customer;
use App\Models\Transaction;
use Illuminate\Database\Seeder;

class TransactionSeeder extends Seeder
{
    /**
     * Jalankan seeder data transaksi awal.
     */
    public function run(): void
    {
        $customer = Customer::first();
        $book = Book::first();

        if ($customer && $book) {
            $quantity = 2;
            Transaction::firstOrCreate(
                ['order_number' => 'TRX-20261202-0001'],
                [
                    'customer_id'  => $customer->id,
                    'book_id'      => $book->id,
                    'quantity'     => $quantity,
                    'total_amount' => $book->price * $quantity,
                    'status'       => 'pending',
                ]
            );
        }
    }
}
