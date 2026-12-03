<?php

namespace App\Http\Requests;

use App\Models\ServiceQualityPerceptionSurvey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceQualityPerceptionSurveyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('quality-indicator.manage') ?? false;
    }

    public function rules(): array
    {
        $survey = $this->route('spkpSurvey');

        return [
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'quarter' => [
                'required', 'integer', Rule::in([1, 2, 3, 4]),
                Rule::unique(ServiceQualityPerceptionSurvey::class, 'quarter')
                    ->where(fn ($query) => $query->where('year', $this->integer('year')))
                    ->ignore($survey?->id),
            ],
            'achievement_100' => ['required', 'numeric', 'min:0', 'max:100'],
            'respondents' => ['required', 'integer', 'min:0', 'max:10000000'],
        ];
    }
}
