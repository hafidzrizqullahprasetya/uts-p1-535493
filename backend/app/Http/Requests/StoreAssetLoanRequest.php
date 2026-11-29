<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;

class StoreAssetLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'borrower_name' => ['required', 'string', 'max:120'],
            'borrower_nim' => ['required', 'string', 'max:30'],
            'purpose' => ['required', 'string', 'max:255'],
            'due_at' => ['required', 'date'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        Log::warning('Validasi peminjaman aset gagal', [
            'siapa' => 'user_id:'.($this->user()?->id ?? 'tidak_diketahui'),
            'sedang_mengerjakan' => 'validasi_peminjaman_aset',
            'sebab' => 'Atribut peminjaman tidak memenuhi aturan validasi',
            'kolom_gagal' => array_keys($validator->errors()->toArray()),
        ]);

        throw new HttpResponseException(response()->json([
            'message' => 'Validasi gagal',
            'errors' => $validator->errors(),
        ], 422));
    }
}
