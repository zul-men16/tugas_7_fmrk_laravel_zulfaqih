# Tugas Framework Laravel ke-7: CRUD Transaksi, Relasi Model, Foreign Key, Middleware, dan API Routing

**Mahasiswa:** Zulfaqih Ashar Hasan  
**Institusi:** Universitas Trisakti  
**Proyek:** API Book Sales (Laravel 12 REST API + Laravel Sanctum)

---

## 1. Tujuan Praktikum

1. Mengimplementasikan fitur CRUD lengkap (`index`, `store`, `show`, `update`, `destroy`) pada tabel `transactions` menggunakan Model, Controller, dan validasi Laravel.
2. Menerapkan relasi Eloquent `belongsTo()` dan `hasMany()` antara model `Transaction` dan `Customer` (serta `Book` dan `User`), dilengkapi *eager loading* `with()`.
3. Mengonfigurasi *foreign key* pada migration menggunakan `foreignId()->constrained()->cascadeOnDelete()`.
4. Mengatur otorisasi endpoint REST API berdasarkan role (`admin` dan `user`/customer) menggunakan middleware `auth:sanctum`, `IsAdmin`, dan `IsCustomer`.
5. Menguji seluruh skenario akses API menggunakan PHPUnit dan Postman.

---

## 2. Migration dan Foreign Key

- `database/migrations/2026_12_02_000001_create_customers_table.php`
  - `id` (primary key)
  - `user_id` (`foreignId('user_id')->nullable()->unique()->constrained('users')->cascadeOnDelete()`)
  - `name`, `email` (unique), `phone`, `address`
- `database/migrations/2026_12_02_000002_create_transactions_table.php`
  - `id` (primary key)
  - `order_number` (unique)
  - `customer_id` (`foreignId('customer_id')->constrained()->cascadeOnDelete()`)
  - `book_id` (`foreignId('book_id')->constrained()->cascadeOnDelete()`)
  - `quantity`, `total_amount`, `status`

---

## 3. Relasi Model Eloquent

- **`App\Models\Customer`**:
  - `user()` → `belongsTo(User::class)`
  - `transactions()` → `hasMany(Transaction::class, 'customer_id')`
- **`App\Models\Transaction`**:
  - `customer()` → `belongsTo(Customer::class, 'customer_id')`
  - `book()` → `belongsTo(Book::class, 'book_id')`
- **`App\Models\User`**:
  - `customer()` → `hasOne(Customer::class)`
  - `isAdmin()` & `isCustomer()`
- **`App\Models\Book`**:
  - `transactions()` → `hasMany(Transaction::class, 'book_id')`

---

## 4. Middleware & API Routing (`routes/api.php`)

Role disimpan pada kolom `users.role` dengan nilai `admin` dan `user` (default saat registrasi).

| Endpoint | Method | Akses Diizinkan | Middleware |
| --- | --- | --- | --- |
| `/api/transactions` | `POST` | Customer (`role: user/customer`) | `auth:sanctum`, `customer` |
| `/api/transactions/{id}` | `GET` | Customer pemilik transaksi | `auth:sanctum`, `customer` |
| `/api/transactions/{id}` | `PUT`/`PATCH` | Customer pemilik transaksi | `auth:sanctum`, `customer` |
| `/api/transactions` | `GET` | Admin (`role: admin`) | `auth:sanctum`, `admin` |
| `/api/transactions/{id}` | `DELETE` | Admin (`role: admin`) | `auth:sanctum`, `admin` |

- Pengguna yang belum login menerima **401 Unauthorized**.
- Pengguna dengan role yang tidak sesuai (atau mengakses transaksi milik customer lain) menerima **403 Forbidden**.

---

## 5. Cara Menjalankan Project & Pengujian

```bash
php artisan migrate
php artisan db:seed
php artisan serve
php artisan test
```

Akun Seeder Default:
- **Admin:** `admin@example.com` / `password` (`role: admin`)
- **Customer:** `user@example.com` / `password` (`role: user`)

Import file `postman_collection.json` ke Postman untuk menguji seluruh endpoint secara langsung.
