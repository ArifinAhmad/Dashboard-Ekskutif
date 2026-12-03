<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_management_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter');
            $table->unsignedInteger('service_complaints')->default(0);
            $table->unsignedInteger('whistleblowing_system')->default(0);
            $table->unsignedInteger('gratification_control')->default(0);
            $table->unsignedInteger('conflict_of_interest')->default(0);
            $table->unsignedInteger('destination_service')->default(0);
            $table->unsignedInteger('destination_support')->default(0);
            $table->unsignedInteger('destination_administration')->default(0);
            $table->unsignedInteger('media_suggestion_box')->default(0);
            $table->unsignedInteger('media_direct')->default(0);
            $table->unsignedInteger('media_ppid_social')->default(0);
            $table->unsignedInteger('media_upp_link')->default(0);
            $table->unsignedInteger('media_whatsapp')->default(0);
            $table->unsignedInteger('media_jkn_mobile')->default(0);
            $table->unsignedInteger('media_google_review')->default(0);
            $table->unsignedInteger('media_sp4n_lapor')->default(0);
            $table->unsignedInteger('media_qr_wbs')->default(0);
            $table->unsignedInteger('follow_up_required')->default(0);
            $table->unsignedInteger('follow_up_processing')->default(0);
            $table->unsignedInteger('follow_up_completed')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['year', 'quarter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_management_reports');
    }
};
