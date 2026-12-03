<?php

namespace App\Http\Controllers;

use App\Models\DepartmentForm;
use App\Models\HospitalSetting;
use App\Services\AuditLoggerService;
use App\Services\LabInventoryCatalogService;
use App\Services\ReceptionCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class FormBuilderController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        if (! $user->isAdmin()) {
            abort(403, 'Unauthorized access to Form Settings.');
        }

        $departments = DepartmentForm::orderBy('sort_order')->get();
        $hospital = HospitalSetting::current();

        return view('settings.forms.index', compact('departments', 'hospital'));
    }

    public function edit(DepartmentForm $department): View
    {
        $user = Auth::user();
        if (! $user->isAdmin()) {
            abort(403);
        }

        if ($department->slug === 'laboratory') {
            $options = $department->dropdown_options ?? [];
            $opsDefaults = LabInventoryCatalogService::getOperationsOptions($department);
            $options['brands'] = ! empty($options['brands'])
                ? $options['brands']
                : LabInventoryCatalogService::DEFAULT_BRANDS;
            $options['inventory_categories'] = ! empty($options['inventory_categories'])
                ? $options['inventory_categories']
                : LabInventoryCatalogService::DEFAULT_CATEGORIES;
            $options['suppliers'] = ! empty($options['suppliers'])
                ? $options['suppliers']
                : LabInventoryCatalogService::DEFAULT_SUPPLIERS;
            $options['analyzers'] = $opsDefaults['analyzers'];
            $options['delay_reasons'] = $opsDefaults['delay_reasons'];
            $options['incomplete_statuses'] = $opsDefaults['incomplete_statuses'];
            $options['action_required_options'] = $opsDefaults['action_required_options'];
            $options['equipment_issues'] = $opsDefaults['equipment_issues'];
            $options['equipment_actions'] = $opsDefaults['equipment_actions'];
            $department->setAttribute('dropdown_options', $options);
        } elseif ($department->slug === 'reception') {
            $options = $department->dropdown_options ?? [];
            $ctx = ReceptionCatalogService::getContext($department);
            $options['doctors'] = ReceptionCatalogService::migrateLegacyDoctorNames($ctx['doctors']);
            $options['outside_categories'] = $ctx['outside_categories'];
            $options['cancellation_reasons'] = $ctx['cancellation_reasons'];
            $options['bottleneck_issues'] = $ctx['bottleneck_issues'];
            $options['refund_departments'] = $ctx['refund_departments'];
            $options['refund_reasons'] = $ctx['refund_reasons'];
            $department->setAttribute('dropdown_options', $options);
        } elseif ($department->slug === 'pharmacy') {
            $options = $department->dropdown_options ?? [];
            $doctors = ReceptionCatalogService::migrateLegacyDoctorNames(
                is_array($options['doctors'] ?? null) && $options['doctors'] !== []
                    ? $options['doctors']
                    : ReceptionCatalogService::DEFAULT_DOCTORS
            );
            if (! in_array('Dr. Asha', $doctors, true)) {
                array_splice($doctors, max(0, count($doctors) - 1), 0, ['Dr. Asha']);
            }
            $options['doctors'] = $doctors;
            $department->setAttribute('dropdown_options', $options);
        }

        $hospital = HospitalSetting::current();

        return view('settings.forms.edit', compact('department', 'hospital'));
    }

    public function update(Request $request, DepartmentForm $department): RedirectResponse
    {
        $user = Auth::user();
        if (! $user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'name_en' => ['sometimes', 'required', 'string', 'max:255'],
            'name_so' => ['sometimes', 'nullable', 'string', 'max:255'],
            'form_code' => ['sometimes', 'required', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
            'enable_mode_b' => ['nullable', 'boolean'],
            'active_beds_capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'cadence' => ['required', 'in:shift_based,24_hour_daily'],
            'allowed_shifts' => ['nullable', 'array'],
            'dropdown_options' => ['nullable', 'array'],
            'new_option_key' => ['nullable', 'string', 'max:100'],
            'new_option_values' => ['nullable', 'string'],
            'new_option_items' => ['nullable', 'array'],
            'new_option_items.*' => ['nullable', 'string', 'max:255'],
            'delete_options' => ['nullable', 'array'],
        ]);

        $oldData = [
            'name_en' => $department->name_en,
            'name_so' => $department->name_so,
            'form_code' => $department->form_code,
            'is_active' => $department->is_active,
            'cadence' => $department->cadence,
            'allowed_shifts' => $department->allowed_shifts,
            'dropdown_options' => $department->dropdown_options,
        ];

        // Process dropdown options: supports both array CRUD items and legacy comma/newline strings
        $processedOptions = [];
        $rawOptions = $request->input('dropdown_options', []);
        $deleteKeys = $request->input('delete_options', []);

        if (is_array($rawOptions)) {
            foreach ($rawOptions as $key => $values) {
                $cleanKey = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $key)));
                if (empty($cleanKey) || in_array($cleanKey, $deleteKeys, true)) {
                    continue;
                }

                if (is_string($values)) {
                    $items = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $values)), fn ($item) => $item !== ''));
                } elseif (is_array($values)) {
                    $items = array_values(array_filter(array_map('trim', $values), fn ($item) => $item !== ''));
                } else {
                    $items = [];
                }

                if (! empty($items)) {
                    $processedOptions[$cleanKey] = array_values(array_unique($items));
                }
            }
        }

        // Handle dynamically added new option list (supports array CRUD items or comma-separated string)
        if ($request->filled('new_option_key')) {
            $newKey = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $request->input('new_option_key'))));
            if (! empty($newKey)) {
                $newItems = [];
                if (is_array($request->input('new_option_items'))) {
                    $newItems = array_values(array_filter(array_map('trim', $request->input('new_option_items', [])), fn ($item) => $item !== ''));
                } elseif ($request->filled('new_option_values')) {
                    $newItems = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $request->input('new_option_values'))), fn ($item) => $item !== ''));
                }

                if (! empty($newItems)) {
                    $processedOptions[$newKey] = array_values(array_unique($newItems));
                }
            }
        }

        $fieldSettings = is_array($department->field_settings) ? $department->field_settings : [];
        if ($request->has('enable_mode_b')) {
            $fieldSettings['enable_mode_b'] = $request->boolean('enable_mode_b');
        }

        $department->update([
            'name_en' => $validated['name_en'] ?? $department->name_en,
            'name_so' => array_key_exists('name_so', $validated) ? $validated['name_so'] : $department->name_so,
            'form_code' => $validated['form_code'] ?? $department->form_code,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $department->is_active,
            'cadence' => $validated['cadence'],
            'allowed_shifts' => $validated['allowed_shifts'] ?? $department->allowed_shifts,
            'dropdown_options' => $processedOptions,
            'field_settings' => $fieldSettings,
        ]);

        if ($department->slug === 'inpatient' && ! empty($validated['active_beds_capacity'])) {
            $hospital = HospitalSetting::current();
            $extraMetadata = $hospital->extra_metadata ?? [];
            $extraMetadata['active_beds_capacity'] = (int) $validated['active_beds_capacity'];
            $hospital->update(['extra_metadata' => $extraMetadata]);
        }

        AuditLoggerService::log(
            'UPDATE',
            "{$user->name} updated form settings and selectable option lists for {$department->name_en}",
            'DepartmentForm',
            $department->id,
            $department->slug,
            ['before' => $oldData, 'after' => [
                'cadence' => $department->cadence,
                'dropdown_options' => $processedOptions,
            ]]
        );

        return redirect()->route('settings.forms.index')->with('success', "Form configuration and selectable options for {$department->name_en} updated successfully.");
    }
}
