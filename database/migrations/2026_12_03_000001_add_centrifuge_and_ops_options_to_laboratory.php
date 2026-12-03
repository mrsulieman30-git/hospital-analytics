<?php

use App\Models\DepartmentForm;
use App\Services\LabInventoryCatalogService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $labForm = DepartmentForm::forSlug('laboratory');
        if (! $labForm) {
            return;
        }

        $options = is_array($labForm->dropdown_options) ? $labForm->dropdown_options : [];
        $opsDefaults = LabInventoryCatalogService::getOperationsOptions($labForm);

        $options['analyzers'] = $opsDefaults['analyzers'];
        $options['delay_reasons'] = $opsDefaults['delay_reasons'];
        $options['incomplete_statuses'] = $opsDefaults['incomplete_statuses'];
        $options['action_required_options'] = $opsDefaults['action_required_options'];
        $options['equipment_issues'] = $opsDefaults['equipment_issues'];
        $options['equipment_actions'] = $opsDefaults['equipment_actions'];

        $labForm->update(['dropdown_options' => $options]);
    }

    public function down(): void
    {
        // Non-destructive catalog enhancement
    }
};
