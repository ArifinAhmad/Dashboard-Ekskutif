<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inovasi_pojok_healing', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('periode', 50)->default('Tahunan');
            $table->unsignedInteger('jumlah_kegiatan')->default(0);
            $table->unsignedInteger('jumlah_sasaran')->default(0);
            $table->unsignedInteger('jk_perempuan')->default(0);
            $table->unsignedInteger('jk_laki_laki')->default(0);
            $table->unsignedInteger('usia_4_11')->default(0);
            $table->unsignedInteger('usia_12_16')->default(0);
            $table->unsignedInteger('usia_17_25')->default(0);
            $table->unsignedInteger('usia_26_35')->default(0);
            $table->unsignedInteger('usia_36_45')->default(0);
            $table->unsignedInteger('usia_46_55')->default(0);
            $table->unsignedInteger('usia_56_65')->default(0);
            $table->unsignedInteger('skrining_depresi')->default(0);
            $table->unsignedInteger('skrining_cemas')->default(0);
            $table->unsignedInteger('skrining_somatik')->default(0);
            $table->unsignedInteger('skrining_kognitif')->default(0);
            $table->unsignedInteger('skrining_energi')->default(0);
            $table->unsignedInteger('skrining_rbd')->default(0);
            $table->unsignedInteger('skrining_napza')->default(0);
            $table->unsignedInteger('skrining_psikotik')->default(0);
            $table->unsignedInteger('skrining_ptsd')->default(0);
            $table->unsignedInteger('skrining_gme')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun', 'periode']);
        });

        Schema::create('inovasi_pgts', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('periode', 50)->default('Tahunan');
            $table->unsignedInteger('jumlah_sekolah')->nullable();
            $table->unsignedInteger('total_siswa')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun', 'periode']);
        });

        Schema::create('inovasi_mutiara_sukma', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('periode', 50)->default('Tahunan');
            $table->unsignedBigInteger('penggunaan_aplikasi')->default(0);
            $table->unsignedBigInteger('penggunaan_pendaftaran_online')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun', 'periode']);
        });

        Schema::create('inovasi_lapor_budir', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('periode', 50)->default('Tahunan');
            $table->unsignedBigInteger('penggunaan_lapor_budir')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun', 'periode']);
        });

        Schema::create('inovasi_si_doireg', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('periode', 50)->default('Tahunan');
            $table->unsignedInteger('total_produk_hukum')->default(0);
            $table->unsignedBigInteger('total_pengakses')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun', 'periode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inovasi_si_doireg');
        Schema::dropIfExists('inovasi_lapor_budir');
        Schema::dropIfExists('inovasi_mutiara_sukma');
        Schema::dropIfExists('inovasi_pgts');
        Schema::dropIfExists('inovasi_pojok_healing');
    }
};
