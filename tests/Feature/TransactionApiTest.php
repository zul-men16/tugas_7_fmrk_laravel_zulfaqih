<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Customer;
use App\Models\Genre;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransactionApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $customerUser;
    protected User $otherCustomerUser;
    protected Customer $customer;
    protected Customer $otherCustomer;
    protected Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::create([
            'name'     => 'Admin BookSales',
            'email'    => 'admin@example.com',
            'password' => Hash::make('password'),
            'role'     => 'admin',
        ]);

        $this->customerUser = User::create([
            'name'     => 'Customer Satu',
            'email'    => 'user@example.com',
            'password' => Hash::make('password'),
            'role'     => 'user',
        ]);

        $this->otherCustomerUser = User::create([
            'name'     => 'Customer Dua',
            'email'    => 'user2@example.com',
            'password' => Hash::make('password'),
            'role'     => 'user',
        ]);

        $this->customer = Customer::create([
            'user_id' => $this->customerUser->id,
            'name'    => $this->customerUser->name,
            'email'   => $this->customerUser->email,
            'phone'   => '081234567890',
            'address' => 'Jakarta Barat',
        ]);

        $this->otherCustomer = Customer::create([
            'user_id' => $this->otherCustomerUser->id,
            'name'    => $this->otherCustomerUser->name,
            'email'   => $this->otherCustomerUser->email,
            'phone'   => '081298765432',
            'address' => 'Jakarta Selatan',
        ]);

        $author = Author::create([
            'name'    => 'Pramoedya Ananta Toer',
            'bio'     => 'Sastrawan Indonesia',
            'country' => 'Indonesia',
        ]);

        $genre = Genre::create([
            'name'        => 'Fiksi Sejarah',
            'description' => 'Novel berlatar sejarah',
        ]);

        $this->book = Book::create([
            'author_id'   => $author->id,
            'genre_id'    => $genre->id,
            'title'       => 'Bumi Manusia',
            'isbn'        => '978-979-973-123-1',
            'description' => 'Tetralogi Buru buku pertama',
            'price'       => 100000,
            'stock'       => 20,
            'year'        => 1980,
        ]);
    }

    // =========================================================================
    // A. PENGUJIAN TANPA LOGIN (Expect: 401 Unauthorized)
    // =========================================================================

    public function test_unauthenticated_user_cannot_create_transaction(): void
    {
        $response = $this->postJson('/api/transactions', [
            'book_id'  => $this->book->id,
            'quantity' => 2,
        ]);

        $response->assertStatus(401);
    }

    public function test_unauthenticated_user_cannot_show_transaction(): void
    {
        $transaction = Transaction::create([
            'order_number' => 'TRX-TEST-001',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 1,
            'total_amount' => 100000,
            'status'       => 'pending',
        ]);

        $this->getJson("/api/transactions/{$transaction->id}")
            ->assertStatus(401);
    }

    public function test_unauthenticated_user_cannot_update_transaction(): void
    {
        $transaction = Transaction::create([
            'order_number' => 'TRX-TEST-002',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 1,
            'total_amount' => 100000,
            'status'       => 'pending',
        ]);

        $this->putJson("/api/transactions/{$transaction->id}", [
            'quantity' => 3,
        ])->assertStatus(401);
    }

    public function test_unauthenticated_user_cannot_list_or_delete_transactions(): void
    {
        $transaction = Transaction::create([
            'order_number' => 'TRX-TEST-003',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 1,
            'total_amount' => 100000,
            'status'       => 'pending',
        ]);

        $this->getJson('/api/transactions')->assertStatus(401);
        $this->deleteJson("/api/transactions/{$transaction->id}")->assertStatus(401);
    }

    // =========================================================================
    // B. PENGUJIAN CUSTOMER (Create, Show, Update berhasil; Index & Destroy 403)
    // =========================================================================

    public function test_customer_can_create_transaction(): void
    {
        Sanctum::actingAs($this->customerUser);

        $response = $this->postJson('/api/transactions', [
            'book_id'  => $this->book->id,
            'quantity' => 3,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Transaksi berhasil dibuat',
                'data'    => [
                    'customer_id'  => $this->customer->id,
                    'book_id'      => $this->book->id,
                    'quantity'     => 3,
                    'total_amount' => '300000.00',
                    'status'       => 'pending',
                    'customer'     => [
                        'id'    => $this->customer->id,
                        'email' => $this->customer->email,
                    ],
                ],
            ]);

        $this->assertDatabaseHas('transactions', [
            'customer_id' => $this->customer->id,
            'book_id'     => $this->book->id,
            'quantity'    => 3,
        ]);

        $this->assertEquals(17, $this->book->fresh()->stock);
    }

    public function test_customer_can_show_own_transaction(): void
    {
        Sanctum::actingAs($this->customerUser);

        $transaction = Transaction::create([
            'order_number' => 'TRX-SHOW-001',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 2,
            'total_amount' => 200000,
            'status'       => 'pending',
        ]);

        $response = $this->getJson("/api/transactions/{$transaction->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data'    => [
                    'id'           => $transaction->id,
                    'order_number' => 'TRX-SHOW-001',
                    'customer'     => [
                        'id'   => $this->customer->id,
                        'name' => $this->customer->name,
                    ],
                ],
            ]);
    }

    public function test_customer_can_update_own_transaction(): void
    {
        Sanctum::actingAs($this->customerUser);

        $transaction = Transaction::create([
            'order_number' => 'TRX-UPD-001',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 2,
            'total_amount' => 200000,
            'status'       => 'pending',
        ]);
        $this->book->decrement('stock', 2);

        $response = $this->putJson("/api/transactions/{$transaction->id}", [
            'quantity' => 5,
            'status'   => 'paid',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Transaksi berhasil diperbarui',
                'data'    => [
                    'quantity'     => 5,
                    'total_amount' => '500000.00',
                    'status'       => 'paid',
                ],
            ]);

        $this->assertEquals(15, $this->book->fresh()->stock);
    }

    public function test_customer_cannot_read_all_or_delete_transactions(): void
    {
        Sanctum::actingAs($this->customerUser);

        $transaction = Transaction::create([
            'order_number' => 'TRX-FORBID-001',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 1,
            'total_amount' => 100000,
            'status'       => 'pending',
        ]);

        $this->getJson('/api/transactions')->assertStatus(403);
        $this->deleteJson("/api/transactions/{$transaction->id}")->assertStatus(403);
    }

    public function test_customer_cannot_access_other_customers_transaction(): void
    {
        Sanctum::actingAs($this->customerUser);

        $otherTransaction = Transaction::create([
            'order_number' => 'TRX-OTHER-001',
            'customer_id'  => $this->otherCustomer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 1,
            'total_amount' => 100000,
            'status'       => 'pending',
        ]);

        $this->getJson("/api/transactions/{$otherTransaction->id}")->assertStatus(403);
        $this->putJson("/api/transactions/{$otherTransaction->id}", ['quantity' => 2])->assertStatus(403);
    }

    // =========================================================================
    // C. PENGUJIAN ADMIN (Read All & Destroy berhasil; Create/Show/Update 403)
    // =========================================================================

    public function test_admin_can_read_all_transactions(): void
    {
        Sanctum::actingAs($this->adminUser);

        Transaction::create([
            'order_number' => 'TRX-ADM-001',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 2,
            'total_amount' => 200000,
            'status'       => 'pending',
        ]);

        $response = $this->getJson('/api/transactions');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Data transaksi berhasil diambil',
            ])
            ->assertJsonCount(1, 'data');
    }

    public function test_admin_can_delete_transaction(): void
    {
        Sanctum::actingAs($this->adminUser);

        $transaction = Transaction::create([
            'order_number' => 'TRX-DEL-001',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 4,
            'total_amount' => 400000,
            'status'       => 'pending',
        ]);
        $this->book->decrement('stock', 4);

        $response = $this->deleteJson("/api/transactions/{$transaction->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Transaksi berhasil dihapus',
            ]);

        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
        $this->assertEquals(20, $this->book->fresh()->stock);
    }

    public function test_admin_cannot_access_customer_only_transaction_endpoints(): void
    {
        Sanctum::actingAs($this->adminUser);

        $transaction = Transaction::create([
            'order_number' => 'TRX-ADM-403',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 1,
            'total_amount' => 100000,
            'status'       => 'pending',
        ]);

        $this->postJson('/api/transactions', [
            'book_id'  => $this->book->id,
            'quantity' => 1,
        ])->assertStatus(403);

        $this->getJson("/api/transactions/{$transaction->id}")->assertStatus(403);
        $this->putJson("/api/transactions/{$transaction->id}", ['quantity' => 2])->assertStatus(403);
    }

    // =========================================================================
    // D. PENGUJIAN RELASI MODEL & FOREIGN KEY
    // =========================================================================

    public function test_eloquent_relations_and_foreign_key_cascade_work(): void
    {
        $transaction = Transaction::create([
            'order_number' => 'TRX-REL-001',
            'customer_id'  => $this->customer->id,
            'book_id'      => $this->book->id,
            'quantity'     => 2,
            'total_amount' => 200000,
            'status'       => 'completed',
        ]);

        // Relasi belongsTo dari Transaction -> Customer & Book
        $loadedTransaction = Transaction::with(['customer', 'book'])->find($transaction->id);
        $this->assertEquals($this->customer->id, $loadedTransaction->customer->id);
        $this->assertEquals($this->book->id, $loadedTransaction->book->id);

        // Relasi hasMany dari Customer -> Transaction
        $loadedCustomer = Customer::with('transactions')->find($this->customer->id);
        $this->assertCount(1, $loadedCustomer->transactions);
        $this->assertEquals('TRX-REL-001', $loadedCustomer->transactions->first()->order_number);

        // Foreign key cascade delete
        $this->customer->delete();
        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
    }

    public function test_foreign_key_rejects_invalid_customer_id(): void
    {
        $this->expectException(QueryException::class);

        Transaction::create([
            'order_number' => 'TRX-FK-FAIL',
            'customer_id'  => 999999,
            'book_id'      => $this->book->id,
            'quantity'     => 1,
            'total_amount' => 100000,
            'status'       => 'pending',
        ]);
    }
}
