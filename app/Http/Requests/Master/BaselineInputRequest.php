<?php

namespace App\Http\Requests\Master;

use App\Models\Master\MasterInputs;
use Illuminate\Foundation\Http\FormRequest;

class BaselineInputRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['year' => (int) $this->input('year')]);

        if ($this->has('master_input_ids') && is_array($this->input('master_input_ids'))) {
            $convertedIds = array_map(function ($value) {
                if (! is_numeric($value) && ! empty($value)) {
                    return MasterInputs::whereSqid($value)->first()?->id;
                }

                return (int) $value;
            }, $this->input('master_input_ids'));

            $this->merge(['master_input_ids' => $convertedIds]);
        }

        if ($this->has('desember_nilais') && is_array($this->input('desember_nilais'))) {
            $this->merge([
                'desember_nilais' => array_map(function ($val) {
                    return ($val === '' || $val === null) ? null : (float) $val;
                }, $this->input('desember_nilais')),
            ]);
        }

        if ($this->has('rekap_nilais') && is_array($this->input('rekap_nilais'))) {
            $this->merge([
                'rekap_nilais' => array_map(function ($val) {
                    return ($val === '' || $val === null) ? null : (float) $val;
                }, $this->input('rekap_nilais')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'master_input_ids' => ['required', 'array'],
            'master_input_ids.*' => ['required', 'exists:master_inputs,id'],
            'desember_nilais' => ['required', 'array'],
            'desember_nilais.*' => ['nullable', 'numeric'],
            'rekap_nilais' => ['required', 'array'],
            'rekap_nilais.*' => ['nullable', 'numeric'],
        ];
    }
}
