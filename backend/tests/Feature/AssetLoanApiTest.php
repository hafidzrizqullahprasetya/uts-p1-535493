<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AssetLoanApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('test-token')->plainTextToken;
    }

    public function test_unauthenticated_requests_to_asset_loans_return_401(): void
    {
        $this->getJson('/api/asset-loans')->assertStatus(401);
        $this->postJson('/api/asset-loans', [])->assertStatus(401);
        $this->getJson('/api/asset-loans/1')->assertStatus(401);
        $this->postJson('/api/asset-loans/1/return', [])->assertStatus(401);
    }

    public function test_authenticated_user_can_list_asset_loans_and_filter_by_status(): void
    {
        $activeAsset = Asset::factory()->create(['status' => 'dipinjam']);
        $returnedAsset = Asset::factory()->create(['status' => 'tersedia']);

        AssetLoan::factory()->create([
            'asset_id' => $activeAsset->id,
            'recorded_by_user_id' => $this->user->id,
            'returned_at' => null,
        ]);

        AssetLoan::factory()->create([
            'asset_id' => $returnedAsset->id,
            'recorded_by_user_id' => $this->user->id,
            'borrowed_at' => now()->subDays(3),
            'due_at' => now()->subDay(),
            'returned_at' => now()->subHours(2),
            'return_note' => 'Lengkap',
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/asset-loans');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'asset_id',
                        'recorded_by_user_id',
                        'borrower_name',
                        'borrower_nim',
                        'purpose',
                        'borrowed_at',
                        'due_at',
                        'returned_at',
                        'return_note',
                        'asset' => ['id', 'name', 'code', 'status', 'price'],
                        'recorded_by' => ['id', 'name'],
                    ],
                ],
            ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/asset-loans?status=active')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/asset-loans?status=returned')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_authenticated_user_can_view_single_loan_and_missing_id_returns_404(): void
    {
        $asset = Asset::factory()->create(['status' => 'dipinjam']);
        $loan = AssetLoan::factory()->create([
            'asset_id' => $asset->id,
            'recorded_by_user_id' => $this->user->id,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/asset-loans/'.$loan->id)
            ->assertStatus(200)
            ->assertJsonPath('data.id', $loan->id);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/asset-loans/999999')
            ->assertStatus(404);
    }

    public function test_borrow_available_asset_returns_201_and_marks_asset_as_dipinjam(): void
    {
        $asset = Asset::factory()->create([
            'status' => 'tersedia',
            'price' => 15000000,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $asset->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => ' 23/512345/sv/22100 ',
                'purpose' => 'Praktikum Jaringan Komputer',
                'due_at' => now()->addDays(5)->toIso8601String(),
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('message', 'Peminjaman aset berhasil dicatat')
            ->assertJsonPath('data.asset_id', $asset->id)
            ->assertJsonPath('data.borrower_nim', '23/512345/SV/22100')
            ->assertJsonPath('data.returned_at', null);

        $this->assertDatabaseHas('assets', [
            'id' => $asset->id,
            'status' => 'dipinjam',
        ]);

        $this->assertDatabaseHas('asset_loans', [
            'asset_id' => $asset->id,
            'borrower_nim' => '23/512345/SV/22100',
            'returned_at' => null,
        ]);
    }

    public function test_borrow_unavailable_asset_returns_422(): void
    {
        foreach (['dipinjam', 'rusak', 'perawatan'] as $status) {
            $asset = Asset::factory()->create([
                'status' => $status,
                'price' => 5000000,
            ]);

            $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
                ->postJson('/api/asset-loans', [
                    'asset_id' => $asset->id,
                    'borrower_name' => 'Siti Aminah',
                    'borrower_nim' => '23/511111/SV/22001',
                    'purpose' => 'Uji alat',
                    'due_at' => now()->addDays(2)->toIso8601String(),
                ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['asset_id']);
        }
    }

    public function test_borrower_nim_cannot_have_more_than_two_active_loans(): void
    {
        $assets = Asset::factory()->count(3)->create([
            'status' => 'tersedia',
            'price' => 5000000,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $assets[0]->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => '23/512345/SV/22100',
                'purpose' => 'Pinjaman 1',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $assets[1]->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => ' 23/512345/sv/22100 ',
                'purpose' => 'Pinjaman 2',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ])->assertStatus(201);

        $third = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $assets[2]->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => '23/512345/sv/22100',
                'purpose' => 'Pinjaman 3',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ]);

        $third->assertStatus(422)
            ->assertJsonValidationErrors(['borrower_nim']);

        $this->assertDatabaseHas('assets', [
            'id' => $assets[2]->id,
            'status' => 'tersedia',
        ]);
    }

    public function test_high_value_asset_loan_exceeding_3_days_returns_422(): void
    {
        $asset = Asset::factory()->create([
            'status' => 'tersedia',
            'price' => 24500000,
        ]);

        $tooLong = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $asset->id,
                'borrower_name' => 'Raka Pratama',
                'borrower_nim' => '23/519999/SV/22999',
                'purpose' => 'Riset workstation',
                'due_at' => now()->addDays(4)->toIso8601String(),
            ]);

        $tooLong->assertStatus(422)
            ->assertJsonValidationErrors(['due_at']);

        $valid = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $asset->id,
                'borrower_name' => 'Raka Pratama',
                'borrower_nim' => '23/519999/SV/22999',
                'purpose' => 'Riset workstation',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ]);

        $valid->assertStatus(201);
    }

    public function test_standard_asset_loan_exceeding_14_days_or_in_past_returns_422(): void
    {
        $asset = Asset::factory()->create([
            'status' => 'tersedia',
            'price' => 8500000,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $asset->id,
                'borrower_name' => 'Dina Lestari',
                'borrower_nim' => '23/518888/SV/22888',
                'purpose' => 'Praktikum',
                'due_at' => now()->subHour()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_at']);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $asset->id,
                'borrower_name' => 'Dina Lestari',
                'borrower_nim' => '23/518888/SV/22888',
                'purpose' => 'Praktikum',
                'due_at' => now()->addDays(15)->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_at']);
    }

    public function test_return_active_loan_returns_200_and_blocks_double_return(): void
    {
        $asset = Asset::factory()->create([
            'status' => 'tersedia',
            'price' => 8500000,
        ]);

        $create = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $asset->id,
                'borrower_name' => 'Nadia Kusuma',
                'borrower_nim' => '23/514201/SV/22310',
                'purpose' => 'Uji jaringan',
                'due_at' => now()->addDays(3)->toIso8601String(),
            ])->assertStatus(201);

        $loanId = $create->json('data.id');

        $returned = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans/'.$loanId.'/return', [
                'return_note' => 'Kondisi lengkap dan normal',
            ]);

        $returned->assertStatus(200)
            ->assertJsonPath('message', 'Pengembalian aset berhasil dicatat')
            ->assertJsonPath('data.return_note', 'Kondisi lengkap dan normal');

        $this->assertNotNull($returned->json('data.returned_at'));

        $this->assertDatabaseHas('assets', [
            'id' => $asset->id,
            'status' => 'tersedia',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans/'.$loanId.'/return', [
                'return_note' => 'Kembalikan lagi',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['loan']);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans/999999/return', [])
            ->assertStatus(404);
    }

    public function test_returned_loan_frees_borrower_nim_quota_for_new_loan(): void
    {
        $assets = Asset::factory()->count(3)->create([
            'status' => 'tersedia',
            'price' => 5000000,
        ]);

        $first = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $assets[0]->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => '23/512345/SV/22100',
                'purpose' => 'Pinjaman 1',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $assets[1]->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => '23/512345/SV/22100',
                'purpose' => 'Pinjaman 2',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans/'.$first->json('data.id').'/return', [])
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $assets[2]->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => '23/512345/SV/22100',
                'purpose' => 'Pinjaman 3 setelah kembali',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ])->assertStatus(201);
    }

    public function test_loan_logs_do_not_contain_personal_data_or_token(): void
    {
        Log::spy();

        $asset = Asset::factory()->create([
            'status' => 'tersedia',
            'price' => 6000000,
        ]);

        $create = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', [
                'asset_id' => $asset->id,
                'borrower_name' => 'Budi Santoso',
                'borrower_nim' => '23/512345/SV/22100',
                'purpose' => 'Praktikum',
                'due_at' => now()->addDays(2)->toIso8601String(),
            ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans', ['asset_id' => $asset->id])
            ->assertStatus(422);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/asset-loans/'.$create->json('data.id').'/return', [])
            ->assertStatus(200);

        $bebasDataPribadi = function (string $pesan, array $konteks): bool {
            $isi = json_encode($konteks);

            return ($konteks['siapa'] ?? null) === 'user_id:'.$this->user->id
                && ! str_contains($isi, $this->user->email)
                && ! str_contains($isi, $this->token)
                && ! str_contains($isi, 'password');
        };

        Log::shouldHaveReceived('info')->withArgs($bebasDataPribadi)->twice();
        Log::shouldHaveReceived('warning')->withArgs($bebasDataPribadi)->once();
    }
}
