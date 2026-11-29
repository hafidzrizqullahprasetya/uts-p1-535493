# Rencana Implementasi Fitur Peminjaman Aset

Setiap langkah di bawah menjadi satu commit terpisah secara berurutan pada branch fitur `feat/task-8-asset-loans`.

## Langkah 1: Spesifikasi dan rencana

Berkas: `PRD.md`, `erd.md`, `openapi.yaml`, `plan.md` di akar repo.

Verifikasi mandiri: keempat berkas spesifikasi ada di akar repo, `PRD.md` memuat 4 bagian wajib termasuk aturan bisnis non-obvious dengan status HTTP terukur, `erd.md` membedakan constraint database dan aplikasi, `openapi.yaml` mendokumentasikan skema request/response `200`, `201`, `401`, `404`, `422`.

## Langkah 2: Skema database dan model Eloquent

Berkas: migrasi tabel `asset_loans`, model `AssetLoan`, relasi `hasMany` di `Asset` dan `User`, factory `AssetLoanFactory`, serta pembaruan seeder `DatabaseSeeder` agar aset `AST-LAB-002` yang berstatus `dipinjam` memiliki catatan pinjaman aktif secara idempoten.

Verifikasi mandiri: `php artisan migrate:fresh --seed` di SQLite lokal dan di container PostgreSQL selesai tanpa galat, serta seluruh test backend lama masih lulus.

## Langkah 3: Tes fitur backend terlebih dahulu (tes merah)

Berkas: `backend/tests/Feature/AssetLoanApiTest.php`.

Isi pengujian: penolakan `401` tanpa token, daftar pinjaman `200`, pencatatan pinjaman sukses `201` yang mengubah status aset menjadi `dipinjam`, penolakan `422` untuk aset yang tidak `tersedia`, penolakan `422` untuk batas maksimal 2 pinjaman aktif per `borrower_nim` (case-insensitive), penolakan `422` untuk batas durasi 3 hari aset bernilai `>= 20000000` dan 14 hari aset lainnya, pengembalian sukses `200` yang mengembalikan status aset menjadi `tersedia`, penolakan `422` untuk pengembalian ganda, `404` untuk ID pinjaman tidak ada, serta pemeriksaan log bebas data pribadi/token.

Verifikasi mandiri: jalankan `php artisan test` di `backend/` dan pastikan tes baru gagal (merah) karena route dan controller belum dibuat, sementara 17 tes lama tetap lulus.

## Langkah 4: Implementasi endpoint dan aturan bisnis backend (tes hijau)

Berkas: `backend/app/Http/Requests/StoreAssetLoanRequest.php`, `backend/app/Http/Requests/ReturnAssetLoanRequest.php`, `backend/app/Http/Controllers/AssetLoanController.php`, dan rute `/api/asset-loans*` di `backend/routes/api.php`.

Aturan: file tes dari Langkah 3 tidak boleh diubah.

Verifikasi mandiri: jalankan `php artisan test` di `backend/` dan pastikan seluruh tes (lama dan baru) lulus hijau 100%, serta `git diff` pada file tes dari Commit 3 kosong.

## Langkah 5: Antarmuka Vue 3 dan verifikasi Docker Compose

Berkas: `frontend/src/App.vue` (dan `frontend/src/style.css` bila perlu) untuk aksi `Pinjam` dan `Kembalikan`, modal form peminjaman dan pengembalian dengan tampilan error `422` dari server, serta daftar peminjaman aktif dan riwayat dengan state loading, kosong, dan galat.

Verifikasi mandiri: `npm run build` di `frontend/` lulus tanpa error, `docker compose up -d --build` menjalankan seluruh service sehat, dan alur login, pinjam aset, tolak aturan bisnis `422`, serta kembalikan aset terbukti bekerja lewat API dan UI browser.
