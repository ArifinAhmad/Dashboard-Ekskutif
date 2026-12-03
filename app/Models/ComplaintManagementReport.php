<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class ComplaintManagementReport extends Model
{
    public const DETAIL_FIELDS = [
        'service_complaints', 'whistleblowing_system', 'gratification_control', 'conflict_of_interest',
        'destination_service', 'destination_support', 'destination_administration',
        'media_suggestion_box', 'media_direct', 'media_ppid_social', 'media_upp_link', 'media_whatsapp',
        'media_jkn_mobile', 'media_google_review', 'media_sp4n_lapor', 'media_qr_wbs',
        'follow_up_required', 'follow_up_processing', 'follow_up_completed',
    ];

    protected $fillable = [
        'year', 'quarter', ...self::DETAIL_FIELDS, 'created_by', 'updated_by',
    ];

    protected $appends = ['period_label', 'complaint_type_total', 'destination_total', 'media_total', 'follow_up_total'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'quarter' => 'integer', ...array_fill_keys(self::DETAIL_FIELDS, 'integer')];
    }

    protected function periodLabel(): Attribute
    {
        return Attribute::get(fn () => 'Triwulan '.$this->quarter);
    }

    protected function complaintTypeTotal(): Attribute
    {
        return Attribute::get(fn () => $this->sumFields(['service_complaints', 'whistleblowing_system', 'gratification_control', 'conflict_of_interest']));
    }

    protected function destinationTotal(): Attribute
    {
        return Attribute::get(fn () => $this->sumFields(['destination_service', 'destination_support', 'destination_administration']));
    }

    protected function mediaTotal(): Attribute
    {
        return Attribute::get(fn () => $this->sumFields(['media_suggestion_box', 'media_direct', 'media_ppid_social', 'media_upp_link', 'media_whatsapp', 'media_jkn_mobile', 'media_google_review', 'media_sp4n_lapor', 'media_qr_wbs']));
    }

    protected function followUpTotal(): Attribute
    {
        return Attribute::get(fn () => $this->sumFields(['follow_up_required', 'follow_up_processing', 'follow_up_completed']));
    }

    private function sumFields(array $fields): int
    {
        return (int) collect($fields)->sum(fn (string $field) => (int) $this->{$field});
    }
}
