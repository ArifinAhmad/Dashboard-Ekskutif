<?php

namespace App\Http\Requests;

use App\Models\NationalQualityIndicator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QualityIndicatorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('quality-indicator.manage') ?? false;
    }

    public function rules(): array
    {
        $indicator = $this->route('qualityIndicator');

        return [
            'period' => ['required', 'date_format:Y-m'],
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique(NationalQualityIndicator::class, 'code')
                    ->where(fn ($query) => $query->whereDate('period', $this->input('period').'-01'))
                    ->ignore($indicator?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'numerator' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'denominator' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'target' => ['required', 'numeric', 'min:0', 'max:100'],
            'target_direction' => ['required', Rule::in(['minimum', 'maximum'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
        ]);
    }
}
