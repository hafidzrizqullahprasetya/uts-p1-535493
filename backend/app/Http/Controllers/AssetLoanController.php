<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReturnAssetLoanRequest;
use App\Http\Requests\StoreAssetLoanRequest;
use App\Models\Asset;
use App\Models\AssetLoan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AssetLoanController extends Controller
{
    private const ASSET_SUMMARY_RELATION = 'asset:id,name,code,category,status,price,location';

    private const RECORDER_SUMMARY_RELATION = 'recordedBy:id,name';

    public function index(Request $request): JsonResponse
    {
        $query = AssetLoan::query()
            ->with([self::ASSET_SUMMARY_RELATION, self::RECORDER_SUMMARY_RELATION])
            ->orderByRaw('CASE WHEN returned_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderByDesc('id');

        $status = $request->query('status');
        if ($status === 'active') {
            $query->active();
        } elseif ($status === 'returned') {
            $query->returned();
        }

        return response()->json([
            'message' => 'Daftar peminjaman berhasil diambil',
            'data' => $query->get(),
        ], 200);
    }

    public function show(AssetLoan $assetLoan): JsonResponse
    {
        $assetLoan->load([self::ASSET_SUMMARY_RELATION, self::RECORDER_SUMMARY_RELATION]);

        return response()->json([
            'message' => 'Detail peminjaman berhasil diambil',
            'data' => $assetLoan,
        ], 200);
    }

    public function store(StoreAssetLoanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $userId = $request->user()?->id ?? 'tidak_diketahui';
        $borrowedAt = now();
        $dueAt = Carbon::parse($validated['due_at'])->utc();
        $normalizedNim = AssetLoan::normalizeNim($validated['borrower_nim']);

        if ($dueAt->lte($borrowedAt)) {
            return $this->businessRuleError(
                $userId,
                'validasi_peminjaman_aset',
                'Tanggal pengembalian tidak berada setelah waktu pinjam',
                ['due_at' => ['Tanggal pengembalian harus setelah waktu peminjaman.']]
            );
        }

        $result = DB::transaction(function () use ($validated, $userId, $borrowedAt, $dueAt, $normalizedNim) {
            $asset = Asset::whereKey($validated['asset_id'])->lockForUpdate()->firstOrFail();

            if ($asset->status !== 'tersedia') {
                return ['errors' => ['asset_id' => ['Aset tidak tersedia untuk dipinjam karena berstatus '.$asset->status.'.']]];
            }

            $maxDays = $asset->price >= AssetLoan::HIGH_VALUE_THRESHOLD
                ? AssetLoan::HIGH_VALUE_MAX_DAYS
                : AssetLoan::STANDARD_MAX_DAYS;

            if ($dueAt->gt($borrowedAt->copy()->addDays($maxDays))) {
                return ['errors' => ['due_at' => ['Durasi peminjaman maksimal '.$maxDays.' hari untuk aset bernilai ini.']]];
            }

            $activeLoansCount = AssetLoan::active()
                ->where('borrower_nim', $normalizedNim)
                ->count();

            if ($activeLoansCount >= AssetLoan::MAX_ACTIVE_LOANS_PER_BORROWER) {
                return ['errors' => ['borrower_nim' => ['Peminjam sudah mencapai batas maksimal '.AssetLoan::MAX_ACTIVE_LOANS_PER_BORROWER.' peminjaman aktif.']]];
            }

            $loan = AssetLoan::create([
                'asset_id' => $asset->id,
                'recorded_by_user_id' => $userId,
                'borrower_name' => trim($validated['borrower_name']),
                'borrower_nim' => $normalizedNim,
                'purpose' => trim($validated['purpose']),
                'borrowed_at' => $borrowedAt,
                'due_at' => $dueAt,
            ]);

            $asset->update(['status' => 'dipinjam']);

            return ['loan' => $loan, 'asset' => $asset];
        });

        if (isset($result['errors'])) {
            return $this->businessRuleError(
                $userId,
                'validasi_aturan_peminjaman_aset',
                'Permintaan melanggar aturan bisnis peminjaman aset',
                $result['errors']
            );
        }

        /** @var AssetLoan $loan */
        $loan = $result['loan']->load([self::ASSET_SUMMARY_RELATION, self::RECORDER_SUMMARY_RELATION]);
        /** @var Asset $asset */
        $asset = $result['asset'];

        Log::info('Peminjaman aset berhasil dicatat', [
            'siapa' => 'user_id:'.$userId,
            'sedang_mengerjakan' => 'mencatat_peminjaman_aset',
            'sebab' => 'Peminjaman aset baru berhasil disimpan',
            'id_peminjaman' => $loan->id,
            'id_aset' => $asset->id,
            'kode_aset' => $asset->code,
        ]);

        return response()->json([
            'message' => 'Peminjaman aset berhasil dicatat',
            'data' => $loan,
        ], 201);
    }

    public function returnLoan(ReturnAssetLoanRequest $request, AssetLoan $assetLoan): JsonResponse
    {
        $validated = $request->validated();
        $userId = $request->user()?->id ?? 'tidak_diketahui';

        $result = DB::transaction(function () use ($assetLoan, $validated) {
            $loan = AssetLoan::whereKey($assetLoan->id)->lockForUpdate()->firstOrFail();

            if ($loan->returned_at !== null) {
                return ['errors' => ['loan' => ['Peminjaman ini sudah dikembalikan sebelumnya.']]];
            }

            $asset = Asset::whereKey($loan->asset_id)->lockForUpdate()->firstOrFail();
            $note = isset($validated['return_note']) ? trim((string) $validated['return_note']) : null;

            $loan->update([
                'returned_at' => now(),
                'return_note' => $note !== '' ? $note : null,
            ]);

            $asset->update(['status' => 'tersedia']);

            return ['loan' => $loan, 'asset' => $asset];
        });

        if (isset($result['errors'])) {
            return $this->businessRuleError(
                $userId,
                'validasi_pengembalian_aset',
                'Peminjaman sudah berstatus dikembalikan',
                $result['errors']
            );
        }

        /** @var AssetLoan $loan */
        $loan = $result['loan']->load([self::ASSET_SUMMARY_RELATION, self::RECORDER_SUMMARY_RELATION]);
        /** @var Asset $asset */
        $asset = $result['asset'];

        Log::info('Pengembalian aset berhasil dicatat', [
            'siapa' => 'user_id:'.$userId,
            'sedang_mengerjakan' => 'mencatat_pengembalian_aset',
            'sebab' => 'Pengembalian aset selesai dan status aset kembali tersedia',
            'id_peminjaman' => $loan->id,
            'id_aset' => $asset->id,
            'kode_aset' => $asset->code,
        ]);

        return response()->json([
            'message' => 'Pengembalian aset berhasil dicatat',
            'data' => $loan,
        ], 200);
    }

    private function businessRuleError(int|string $userId, string $activity, string $reason, array $errors): JsonResponse
    {
        Log::warning('Aturan peminjaman aset menolak permintaan', [
            'siapa' => 'user_id:'.$userId,
            'sedang_mengerjakan' => $activity,
            'sebab' => $reason,
            'kolom_gagal' => array_keys($errors),
        ]);

        return response()->json([
            'message' => 'Validasi gagal',
            'errors' => $errors,
        ], 422);
    }
}
