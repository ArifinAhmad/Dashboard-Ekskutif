<?php

namespace App\Http\Requests;

use App\Services\InnovationCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class InnovationRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) ($user?->hasPermission('innovation.manage') || $user?->hasPermission('quality-indicator.manage'));
    }

    protected function prepareForValidation(): void
    {
        $type = (string) $this->route('type');
        $definition = app(InnovationCatalog::class)->findOrFail($type);
        $periode = trim((string) $this->input('periode', ''));
        $normalized = [
            'periode' => $periode !== '' ? $periode : 'Tahunan',
        ];

        foreach ($definition['numericFields'] as $field) {
            $raw = $this->input($field);
            $nullable = in_array($field, $definition['nullableFields'], true);
            if ($raw === null || (is_string($raw) && trim($raw) === '')) {
                $normalized[$field] = $nullable ? null : 0;

                continue;
            }
            if (is_string($raw)) {
                $trimmed = trim($raw);
                if (preg_match('/^\d{1,3}(?:[.,\s]\d{3})+$/', $trimmed) === 1 || preg_match('/^\d+$/', $trimmed) === 1) {
                    $normalized[$field] = (int) preg_replace('/[^\d]/', '', $trimmed);
                }
            }
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = (string) $this->route('type');
        $definition = app(InnovationCatalog::class)->findOrFail($type);

        $rules = [
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'periode' => ['required', 'string', 'max:50'],
        ];

        foreach ($definition['numericFields'] as $field) {
            $nullable = in_array($field, $definition['nullableFields'], true);
            $rules[$field] = [$nullable ? 'nullable' : 'required', 'integer', 'min:0'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tahun.required' => 'Tahun wajib diisi.',
            'tahun.integer' => 'Tahun harus berupa angka 4 digit (YYYY).',
            'tahun.min' => 'Tahun minimal 2000.',
            'tahun.max' => 'Tahun maksimal 2100.',
            'periode.max' => 'Keterangan periode maksimal 50 karakter.',
            '*.integer' => 'Nilai :attribute harus berupa bilangan bulat murni.',
            '*.min' => 'Nilai :attribute tidak boleh kurang dari 0.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = (string) $this->route('type');
            $definition = app(InnovationCatalog::class)->findOrFail($type);
            $modelClass = $definition['model'];
            $recordId = $this->route('record');
            $tahun = (int) $this->input('tahun');
            $periode = trim((string) $this->input('periode', 'Tahunan'));

            if ($tahun > 0 && $periode !== '') {
                $duplicate = $modelClass::query()
                    ->where('tahun', $tahun)
                    ->whereRaw('LOWER(TRIM(periode)) = ?', [mb_strtolower($periode, 'UTF-8')])
                    ->when($recordId, fn ($query) => $query->where('id', '!=', (int) $recordId))
                    ->exists();

                if ($duplicate) {
                    $validator->errors()->add(
                        'periode',
                        "Data untuk Tahun {$tahun} periode \"{$periode}\" sudah tercatat. Silakan gunakan tombol Edit pada baris yang sudah ada."
                    );
                }
            }

            if ($type === 'pojok-healing' && ! $validator->errors()->hasAny(['jumlah_sasaran', 'jk_perempuan', 'jk_laki_laki'])) {
                $sasaran = (int) $this->input('jumlah_sasaran', 0);
                $genderTotal = (int) $this->input('jk_perempuan', 0) + (int) $this->input('jk_laki_laki', 0);

                if ($genderTotal !== $sasaran) {
                    $validator->errors()->add(
                        'jk_perempuan',
                        "Total Jenis Kelamin ({$genderTotal}) harus sama persis dengan Jumlah Sasaran ({$sasaran})."
                    );
                }

                $ageTotal = (int) $this->input('usia_4_11', 0)
                    + (int) $this->input('usia_12_16', 0)
                    + (int) $this->input('usia_17_25', 0)
                    + (int) $this->input('usia_26_35', 0)
                    + (int) $this->input('usia_36_45', 0)
                    + (int) $this->input('usia_46_55', 0)
                    + (int) $this->input('usia_56_65', 0);

                if ($ageTotal !== $sasaran) {
                    $validator->errors()->add(
                        'usia_4_11',
                        "Total Kelompok Usia ({$ageTotal}) harus sama persis dengan Jumlah Sasaran ({$sasaran})."
                    );
                }
            }
        });
    }
}
