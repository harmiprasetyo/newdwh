<?php

namespace App\Http\Requests;

use App\Models\MasterTpmb;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MasterTpmbRequest extends FormRequest
{
    /**
     * Otorisasi dilakukan melalui middleware route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validasi request Master TPMB.
     */
    public function rules(): array
    {
        $required = $this->isMethod('PATCH')
            ? 'sometimes|required'
            : 'required';

        // Mendapatkan model melalui Route Model Binding.
        $tpmb = $this->route('tpmb');

        // Validasi unique kode TPMB.
        $uniqueKodeTpmb = Rule::unique(
            'master_tpmb',
            'kode_tpmb'
        );

        // Abaikan record yang sedang diperbarui.
        if ($tpmb instanceof MasterTpmb) {
            $uniqueKodeTpmb->ignore(
                $tpmb->getKey(),
                $tpmb->getKeyName()
            );
        }

        return [
            'fhir_id' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],

            'kode_tpmb' => [
                $required,
                'string',
                'max:50',
                $uniqueKodeTpmb,
            ],

            'kodeFaskes' => [
                $required,
                'string',
                'max:50',
                Rule::exists(
                    'master_faskes',
                    'kodeFaskes'
                ),
            ],

            'nama_tpmb' => [
                $required,
                'string',
                'max:255',
            ],

            'alamat_tpmb' => [
                $required,
                'string',
            ],

            'status_tpmb' => [
                'sometimes',
                'required',
                Rule::in(['aktif', 'tidak']),
            ],
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'kode_tpmb.required' =>
                'Kode TPMB wajib diisi.',

            'kode_tpmb.unique' =>
                'Kode TPMB sudah terdaftar.',

            'kode_tpmb.max' =>
                'Kode TPMB maksimal 50 karakter.',

            'kodeFaskes.required' =>
                'Kode faskes wajib diisi.',

            'kodeFaskes.exists' =>
                'Kode faskes tidak ditemukan pada master faskes.',

            'nama_tpmb.required' =>
                'Nama TPMB wajib diisi.',

            'alamat_tpmb.required' =>
                'Alamat TPMB wajib diisi.',

            'status_tpmb.required' =>
                'Status TPMB wajib diisi.',

            'status_tpmb.in' =>
                'Status TPMB harus aktif atau tidak.',
        ];
    }
}
