<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Customer;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionController extends Controller
{
    /**
     * GET /api/transactions
     * Menampilkan seluruh data transaksi beserta relasi customer dan book (khusus Admin).
     */
    public function index(): JsonResponse
    {
        $transactions = Transaction::with(['customer', 'book'])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data transaksi berhasil diambil',
            'data'    => $transactions,
        ], 200);
    }

    /**
     * POST /api/transactions
     * Membuat transaksi baru untuk customer yang sedang login.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id'     => 'required|exists:books,id',
            'quantity'    => 'required|integer|min:1',
            'customer_id' => 'sometimes|exists:customers,id',
            'status'      => 'sometimes|in:pending,paid,completed,cancelled',
        ]);

        $customer = $this->resolveCustomer($request->user());

        if (isset($validated['customer_id']) && (int) $validated['customer_id'] !== $customer->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda hanya dapat membuat transaksi untuk akun customer Anda sendiri.',
            ], 403);
        }

        $book = Book::findOrFail($validated['book_id']);

        if ($book->stock < $validated['quantity']) {
            return response()->json([
                'success' => false,
                'message' => 'Stok buku tidak mencukupi untuk jumlah yang diminta.',
            ], 422);
        }

        $transaction = DB::transaction(function () use ($customer, $book, $validated) {
            $book->decrement('stock', $validated['quantity']);

            return Transaction::create([
                'order_number' => 'TRX-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(4)),
                'customer_id'  => $customer->id,
                'book_id'      => $book->id,
                'quantity'     => $validated['quantity'],
                'total_amount' => $book->price * $validated['quantity'],
                'status'       => $validated['status'] ?? 'pending',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil dibuat',
            'data'    => $transaction->load(['customer', 'book']),
        ], 201);
    }

    /**
     * GET /api/transactions/{id}
     * Menampilkan detail transaksi berdasarkan ID beserta relasi customer dan book (khusus Customer pemilik).
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $transaction = Transaction::with(['customer', 'book'])->find($id);

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan',
            ], 404);
        }

        $customer = $request->user()->customer;

        if (!$customer || $transaction->customer_id !== $customer->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak memiliki izin untuk melihat transaksi ini.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail transaksi berhasil diambil',
            'data'    => $transaction,
        ], 200);
    }

    /**
     * PUT/PATCH /api/transactions/{id}
     * Memperbarui data transaksi milik customer yang sedang login.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $transaction = Transaction::find($id);

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan',
            ], 404);
        }

        $customer = $request->user()->customer;

        if (!$customer || $transaction->customer_id !== $customer->id) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak memiliki izin untuk mengubah transaksi ini.',
            ], 403);
        }

        $validated = $request->validate([
            'book_id'  => 'sometimes|required|exists:books,id',
            'quantity' => 'sometimes|required|integer|min:1',
            'status'   => 'sometimes|required|in:pending,paid,completed,cancelled',
        ]);

        $newBookId = $validated['book_id'] ?? $transaction->book_id;
        $newQuantity = $validated['quantity'] ?? $transaction->quantity;
        $newBook = Book::findOrFail($newBookId);

        if ((int) $newBookId === (int) $transaction->book_id) {
            $availableStock = $newBook->stock + $transaction->quantity;
            if ($availableStock < $newQuantity) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stok buku tidak mencukupi untuk pembaruan jumlah ini.',
                ], 422);
            }
        } elseif ($newBook->stock < $newQuantity) {
            return response()->json([
                'success' => false,
                'message' => 'Stok buku tujuan tidak mencukupi.',
            ], 422);
        }

        DB::transaction(function () use ($transaction, $newBook, $newBookId, $newQuantity, $validated) {
            $oldBook = Book::find($transaction->book_id);
            if ($oldBook) {
                $oldBook->increment('stock', $transaction->quantity);
            }

            $freshNewBook = Book::findOrFail($newBookId);
            $freshNewBook->decrement('stock', $newQuantity);

            $transaction->update([
                'book_id'      => $freshNewBook->id,
                'quantity'     => $newQuantity,
                'total_amount' => $freshNewBook->price * $newQuantity,
                'status'       => $validated['status'] ?? $transaction->status,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil diperbarui',
            'data'    => $transaction->fresh()->load(['customer', 'book']),
        ], 200);
    }

    /**
     * DELETE /api/transactions/{id}
     * Menghapus data transaksi (khusus Admin).
     */
    public function destroy(string $id): JsonResponse
    {
        $transaction = Transaction::find($id);

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan',
            ], 404);
        }

        DB::transaction(function () use ($transaction) {
            $book = Book::find($transaction->book_id);
            if ($book) {
                $book->increment('stock', $transaction->quantity);
            }
            $transaction->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil dihapus',
        ], 200);
    }

    /**
     * Mengambil atau membuat profil Customer untuk akun User yang terautentikasi.
     */
    private function resolveCustomer($user): Customer
    {
        return $user->customer ?? Customer::firstOrCreate(
            ['user_id' => $user->id],
            [
                'name'  => $user->name,
                'email' => $user->email,
            ]
        );
    }
}
