# PRD: Pencatatan Peminjaman dan Pengembalian Aset Lab TRPL

## Masalah

Aplikasi inventaris saat ini hanya menyimpan status `dipinjam` di tabel `assets` tanpa mencatat siapa peminjamnya, untuk keperluan apa alat dipinjam, kapan jatuh tempo, atau kapan alat kembali. Admin lab juga harus mengubah status aset secara manual lewat form edit umum, sehingga tidak ada batas kuota peminjam maupun kontrol durasi pinjam untuk peralatan mahal.

## Penggunanya siapa

Admin laboratorium TRPL DTEDI SV UGM yang sudah masuk dengan akun terautentikasi (`admin@ugm.ac.id`) untuk mencatat peminjaman dan pengembalian alat oleh mahasiswa atau dosen peminjam.

## Out of scope

1. Login mandiri untuk mahasiswa atau peminjam tanpa melalui admin lab.
2. Persetujuan berjenjang, notifikasi email atau WhatsApp otomatis, dan perhitungan denda keterlambatan.
3. Peminjaman parsial atau reservasi jadwal jauh hari untuk satu unit aset.
4. Perubahan struktur endpoint CRUD aset (`/api/assets`) yang sudah ada.

## Acceptance criteria

1. Permintaan ke seluruh endpoint `/api/asset-loans*` tanpa token Sanctum yang sah harus ditolak dengan HTTP `401`. Permintaan `GET /api/asset-loans/{id}` atau `POST /api/asset-loans/{id}/return` dengan `id` yang tidak ada harus membalas HTTP `404`.
2. `POST /api/asset-loans` pada aset berstatus `tersedia` dengan data valid (`asset_id`, `borrower_name`, `borrower_nim`, `purpose`, `due_at`) harus membalas HTTP `201`, membuat baris baru di `asset_loans` dengan `returned_at` bernilai `null`, dan mengubah status aset menjadi `dipinjam`. Jika status aset bukan `tersedia` (`dipinjam`, `rusak`, atau `perawatan`), permintaan harus ditolak dengan HTTP `422`.
3. Satu `borrower_nim` (dibandingkan secara case-insensitive setelah trim) maksimal hanya boleh memiliki 2 peminjaman aktif (`returned_at IS NULL`) sekaligus. Permintaan peminjaman ke-3 untuk `borrower_nim` yang sama harus ditolak dengan HTTP `422` pada field `borrower_nim`.
4. Durasi pinjam (`due_at` dikurangi waktu pinjam) untuk aset bernilai tinggi (`price >= 20000000`) maksimal 3 hari (72 jam), sedangkan untuk aset di bawah `20000000` maksimal 14 hari. Permintaan dengan `due_at` di masa lalu atau melebihi batas durasi harus ditolak dengan HTTP `422` pada field `due_at`.
5. `POST /api/asset-loans/{id}/return` pada pinjaman yang masih aktif harus membalas HTTP `200`, mengisi `returned_at` beserta `return_note` opsional, dan mengembalikan status aset menjadi `tersedia`. Pengembalian ulang pada pinjaman yang `returned_at`-nya sudah terisi harus ditolak dengan HTTP `422`.
6. Log aktivitas peminjaman dan pengembalian tetap memakai format terstruktur (`siapa`, `sedang_mengerjakan`, `sebab`) tanpa menulis email admin, password, atau token.
