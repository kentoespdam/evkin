<?php

namespace App\Http\Requests\Master;

use App\Models\Master\MasterInputs;
use Illuminate\Foundation\Http\FormRequest;

class BaselinePrevRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('master_input_ids') && is_array($this->master_input_ids)) {
            $decodedIds = [];
            foreach ($this->master_input_ids as $id) {
                if (is_numeric($id)) {
                    $decodedIds[] = (int) $id;
                } else {
                    $decodedIds[] = MasterInputs::whereSqid($id)->first()?->id;
                }
            }
            $this->merge(['master_input_ids' => $decodedIds]);
        }

        if ($this->has('nilais') && is_array($this->nilais)) {
            $sanitizedNilais = [];
            foreach ($this->nilais as $index => $val) {
                if ($val === '' || $val === null) {
                    $sanitizedNilais[$index] = null;
                } else {
                    $sanitizedNilais[$index] = (float) $val;
                }
            }
            $this->merge(['nilais' => $sanitizedNilais]);
        }
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'master_input_ids' => ['required', 'array'],
            'master_input_ids.*' => ['required', 'integer', 'exists:master_inputs,id'],
            'nilais' => ['required', 'array'],
            'nilais.*' => ['nullable', 'numeric'],
        ];
    }
}
