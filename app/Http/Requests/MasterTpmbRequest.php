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
        /*
        |--------------------------------------------------------------------------
        | VALIDASI BERDASARKAN HTTP METHOD
        |--------------------------------------------------------------------------
        |
        | POST  : Field wajib diisi.
        | PUT   : Field wajib diisi.
        | PATCH : Field hanya divalidasi apabila dikirim.
        |
        */

        $required = $this->isMethod('PATCH')
            ? ['sometimes', 'required']
            : ['required'];


        /*
        |--------------------------------------------------------------------------
        | ROUTE MODEL BINDING
        |--------------------------------------------------------------------------
        */

        $tpmb = $this->route('tpmb');


        /*
        |--------------------------------------------------------------------------
        | VALIDASI UNIQUE KODE TPMB
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | VALIDATION RULES
        |--------------------------------------------------------------------------
        */

        return [
            'fhir_id' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],

            'kode_tpmb' => [
                ...$required,
                'string',
                'max:50',
                $uniqueKodeTpmb,
            ],

            'kodeFaskes' => [
                ...$required,
                'string',
                'max:50',
                Rule::exists(
                    'master_faskes',
                    'kodeFaskes'
                ),
            ],

            'nama_tpmb' => [
                ...$required,
                'string',
                'max:255',
            ],

            'alamat_tpmb' => [
                ...$required,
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
