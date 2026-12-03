<?php

namespace App\Http\Requests;

use App\Models\ComplaintManagementReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ComplaintManagementReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('quality-indicator.manage') ?? false;
    }

    public function rules(): array
    {
        $report = $this->route('uppReport');
        $rules = [
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'quarter' => [
                'required', 'integer', Rule::in([1, 2, 3, 4]),
                Rule::unique(ComplaintManagementReport::class, 'quarter')
                    ->where(fn ($query) => $query->where('year', $this->integer('year')))
                    ->ignore($report?->id),
            ],
        ];
        foreach (ComplaintManagementReport::DETAIL_FIELDS as $field) {
            $rules[$field] = ['required', 'integer', 'min:0', 'max:10000000'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $groups = [
                ['service_complaints', 'whistleblowing_system', 'gratification_control', 'conflict_of_interest'],
                ['destination_service', 'destination_support', 'destination_administration'],
                ['media_suggestion_box', 'media_direct', 'media_ppid_social', 'media_upp_link', 'media_whatsapp', 'media_jkn_mobile', 'media_google_review', 'media_sp4n_lapor', 'media_qr_wbs'],
            ];
            $totals = collect($groups)->map(fn (array $fields) => collect($fields)->sum(fn (string $field) => $this->integer($field)));

            if ($totals->unique()->count() !== 1) {
                $validator->errors()->add('balance', 'Total Jenis Aduan, Tujuan, dan Media harus seimbang.');
            }
        }];
    }
}
