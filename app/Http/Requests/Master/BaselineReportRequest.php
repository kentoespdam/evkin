<?php

namespace App\Http\Requests\Master;

use App\Models\Master\MasterReports;
use Illuminate\Foundation\Http\FormRequest;

class BaselineReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('master_report_ids') && is_array($this->master_report_ids)) {
            $decodedIds = [];
            foreach ($this->master_report_ids as $id) {
                if (is_numeric($id)) {
                    $decodedIds[] = (int) $id;
                } else {
                    $decodedIds[] = MasterReports::whereSqid($id)->first()?->id;
                }
            }
            $this->merge(['master_report_ids' => $decodedIds]);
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
            'master_report_ids' => ['required', 'array'],
            'master_report_ids.*' => ['required', 'integer', 'exists:master_reports,id'],
            'nilais' => ['required', 'array'],
            'nilais.*' => ['nullable', 'numeric'],
            'nilai_indicators' => ['nullable', 'array'],
            'nilai_indicators.*' => ['nullable', 'integer', 'min:0', 'max:10'],
            'nilai_bobots' => ['nullable', 'array'],
            'nilai_bobots.*' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
