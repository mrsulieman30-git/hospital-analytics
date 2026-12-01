<?php

use App\Models\DepartmentForm;
use App\Services\ReceptionCatalogService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $recForm = DepartmentForm::where('slug', 'reception')->first();
        if (! $recForm) {
            return;
        }

        $options = $recForm->dropdown_options ?? [];

        $options['doctors'] = ReceptionCatalogService::migrateLegacyDoctorNames(
            is_array($options['doctors'] ?? null) ? $options['doctors'] : ReceptionCatalogService::DEFAULT_DOCTORS
        );

        if (empty($options['outside_categories'])) {
            $options['outside_categories'] = ReceptionCatalogService::DEFAULT_OUTSIDE_CATEGORIES;
        }
        if (empty($options['cancellation_reasons'])) {
            $options['cancellation_reasons'] = ReceptionCatalogService::DEFAULT_CANCELLATION_REASONS;
        }
        if (empty($options['bottleneck_issues'])) {
            $options['bottleneck_issues'] = ReceptionCatalogService::DEFAULT_BOTTLENECK_ISSUES;
        }
        if (empty($options['refund_departments'])) {
            $options['refund_departments'] = ReceptionCatalogService::DEFAULT_REFUND_DEPARTMENTS;
        }
        if (empty($options['refund_reasons'])) {
            $options['refund_reasons'] = ReceptionCatalogService::DEFAULT_REFUND_REASONS;
        }

        $options['visit_types'] = ['New OPD Registration', 'Outside Walk-In'];

        $recForm->update(['dropdown_options' => $options]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Forward-only settings normalization.
    }
};
