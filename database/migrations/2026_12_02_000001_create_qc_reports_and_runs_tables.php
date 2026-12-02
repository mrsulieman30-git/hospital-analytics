<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qc_reports')) {
            Schema::create('qc_reports', function (Blueprint $table) {
                $table->id();
                $table->string('report_code')->unique();
                $table->date('report_date')->index();
                $table->string('shift_label')->default('Routine QC Calibration');
                $table->string('lead_staff_name');
                $table->string('status')->default('submitted');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('qc_runs')) {
            Schema::create('qc_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('qc_report_id')->constrained('qc_reports')->cascadeOnDelete();
                $table->string('test_name')->index();
                $table->string('analyzer');
                $table->decimal('standard_absorption', 10, 4);
                $table->decimal('measured_absorption', 10, 4);
                $table->decimal('deviation_percent', 8, 2)->default(0);
                $table->string('qc_status')->default('passed'); // passed, drift, failed
                $table->string('calibrator_lot')->nullable();
                $table->string('calibrated_by')->nullable();
                $table->timestamp('run_at')->index();
                $table->text('corrective_action')->nullable();
                $table->string('pattern_type')->default('insufficient_baseline'); // insufficient_baseline, stable, fixed_pattern, skewing, deviating
                $table->text('comparison_text')->nullable();
                $table->text('trend_analysis_text')->nullable();
                $table->json('analysis_meta')->nullable();
                $table->timestamps();

                $table->index(['test_name', 'run_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_runs');
        Schema::dropIfExists('qc_reports');
    }
};
