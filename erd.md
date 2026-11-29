# Entity Relationship Diagram: Peminjaman Aset

Dokumen ini menjelaskan struktur tabel `asset_loans` serta hubungannya dengan `assets` dan `users` yang sudah ada.

## Diagram relasi

```mermaid
erDiagram
    users ||--o{ asset_loans : "mencatat"
    assets ||--o{ asset_loans : "dipinjam_dalam"

    users {
        bigint id PK
        string name
        string email UK
        string password
    }

    assets {
        bigint id PK
        string name
        string code UK
        string category
        string status "tersedia | dipinjam | rusak | perawatan"
        decimal price "15,2"
        string location "nullable"
    }

    asset_loans {
        bigint id PK
        bigint asset_id FK "NOT NULL, CASCADE DELETE"
        bigint recorded_by_user_id FK "NOT NULL, RESTRICT DELETE"
        string borrower_name "varchar(120), NOT NULL"
        string borrower_nim "varchar(30), NOT NULL"
        string purpose "varchar(255), NOT NULL"
        timestamp borrowed_at "NOT NULL"
        timestamp due_at "NOT NULL"
        timestamp returned_at "nullable"
        string return_note "varchar(255), nullable"
        timestamp created_at
        timestamp updated_at
    }
```

## Detail kolom `asset_loans`

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `id` | `bigint` (PK) | Tidak | Identitas unik catatan peminjaman |
| `asset_id` | `bigint` (FK) | Tidak | Merujuk `assets.id`, hapus ikut terhapus (`ON DELETE CASCADE`) |
| `recorded_by_user_id` | `bigint` (FK) | Tidak | Admin lab (`users.id`) yang mencatat transaksi (`ON DELETE RESTRICT`) |
| `borrower_name` | `varchar(120)` | Tidak | Nama lengkap peminjam |
| `borrower_nim` | `varchar(30)` | Tidak | NIM atau NIP peminjam yang dinormalisasi huruf besar tanpa spasi tepi |
| `purpose` | `varchar(255)` | Tidak | Keperluan peminjaman alat |
| `borrowed_at` | `timestamp` | Tidak | Waktu peminjaman dicatat |
| `due_at` | `timestamp` | Tidak | Batas waktu rencana pengembalian |
| `returned_at` | `timestamp` | Ya | `NULL` selama peminjaman aktif, terisi saat dikembalikan |
| `return_note` | `varchar(255)` | Ya | Catatan kondisi alat saat kembali |
| `created_at` | `timestamp` | Ya | Waktu pembuatan baris |
| `updated_at` | `timestamp` | Ya | Waktu pembaruan terakhir |

## Pembagian penegakan aturan: database vs aplikasi

Penegakan aturan dipisah antara batas struktural yang stabil di skema database dan aturan bisnis yang bisa berubah di lapisan aplikasi.

Aturan yang ditegakkan di level database (migration kompatibel PostgreSQL 18.6 dan SQLite 3.45+):
1. Integritas referensial lewat foreign key `asset_id -> assets.id` (`cascadeOnDelete`) dan `recorded_by_user_id -> users.id` (`restrictOnDelete`).
2. Kelengkapan data wajib lewat constraint `NOT NULL` pada seluruh kolom inti (`asset_id`, `recorded_by_user_id`, `borrower_name`, `borrower_nim`, `purpose`, `borrowed_at`, `due_at`) dan `NULLABLE` pada `returned_at` serta `return_note`.
3. Satu aset hanya boleh memiliki satu peminjaman aktif sekaligus lewat partial unique index `asset_loans_active_asset_unique` pada `(asset_id) WHERE returned_at IS NULL`. Riwayat pinjaman lama yang sudah memiliki `returned_at` tetap bisa tersimpan berkali-kali untuk aset yang sama.
4. Indeks komposit `(borrower_nim, returned_at)` untuk mempercepat pengecekan kuota peminjaman aktif per NIM.

Aturan bisnis yang ditegakkan di level aplikasi (FormRequest / Controller dalam transaksi database):
1. Status aset harus `tersedia` saat dipinjam, lalu berubah atomik menjadi `dipinjam` saat pinjaman dibuat dan kembali ke `tersedia` saat pengembalian selesai.
2. Kuota maksimal 2 peminjaman aktif per `borrower_nim` (case-insensitive setelah trim).
3. Batas durasi pinjam maksimum berdasarkan nilai perolehan aset: 3 hari (72 jam) jika `assets.price >= 20000000`, atau 14 hari jika di bawahnya, serta `due_at` harus sesudah `borrowed_at`.
4. Penolakan pengembalian ganda apabila `returned_at` sudah terisi.
