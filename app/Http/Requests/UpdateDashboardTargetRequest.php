<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDashboardTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('admin.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'target_month' => ['required', 'date_format:Y-m'],
            'ralan_target' => ['required', 'integer', 'min:0', 'max:10000000'],
            'ranap_target' => ['required', 'integer', 'min:0', 'max:10000000'],
            'igd_target' => ['required', 'integer', 'min:0', 'max:10000000'],
        ];
    }
}
