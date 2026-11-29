<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;

class ReturnAssetLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'return_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        Log::warning('Validasi pengembalian aset gagal', [
            'siapa' => 'user_id:'.($this->user()?->id ?? 'tidak_diketahui'),
            'sedang_mengerjakan' => 'validasi_pengembalian_aset',
            'sebab' => 'Atribut pengembalian tidak memenuhi aturan validasi',
            'kolom_gagal' => array_keys($validator->errors()->toArray()),
        ]);

        throw new HttpResponseException(response()->json([
            'message' => 'Validasi gagal',
            'errors' => $validator->errors(),
        ], 422));
    }
}
