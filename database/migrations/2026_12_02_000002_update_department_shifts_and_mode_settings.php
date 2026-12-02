<?php

use App\Models\DepartmentForm;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $allDepartments = DepartmentForm::all();
        foreach ($allDepartments as $dept) {
            $fieldSettings = is_array($dept->field_settings) ? $dept->field_settings : [];
            if (! array_key_exists('enable_mode_b', $fieldSettings)) {
                $fieldSettings['enable_mode_b'] = false;
            }

            $updates = ['field_settings' => $fieldSettings];

            if ($dept->slug === 'emergency') {
                $updates['allowed_shifts'] = ['Shift A', 'Shift B', '24-Hour Daily Summary'];
            } elseif ($dept->slug === 'inpatient') {
                $updates['allowed_shifts'] = ['24-Hour Daily Summary', 'Shift A', 'Shift B'];
            }

            $dept->update($updates);
        }
    }

    public function down(): void
    {
        // Non-destructive configuration migration
    }
};
