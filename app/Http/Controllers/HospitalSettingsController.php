<?php

namespace App\Http\Controllers;

use App\Models\DepartmentForm;
use App\Models\HospitalSetting;
use App\Services\AuditLoggerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HospitalSettingsController extends Controller
{
    public function edit(): View
    {
        $user = Auth::user();
        if (! $user->isAdmin()) {
            abort(403);
        }

        $hospital = HospitalSetting::current();
        $departments = DepartmentForm::orderBy('sort_order')->get();

        return view('settings.hospital.edit', compact('hospital', 'departments'));
    }

    public function update(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user->isAdmin()) {
            abort(403);
        }

        $hospital = HospitalSetting::current();

        $validated = $request->validate([
            'hospital_name' => ['required', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'currency' => ['required', 'string', 'max:10'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'submission_deadline' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'active_beds_capacity' => ['required', 'integer', 'min:1', 'max:10000'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'enable_mode_b' => ['nullable', 'array'],
        ]);

        $oldData = $hospital->toArray();

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('images', 'public');
            $validated['logo_path'] = 'storage/'.$path;
        }

        $extraMetadata = $hospital->extra_metadata ?? [];
        $extraMetadata['active_beds_capacity'] = (int) $validated['active_beds_capacity'];
        $validated['extra_metadata'] = $extraMetadata;

        $modeBInput = $request->input('enable_mode_b');
        unset($validated['logo'], $validated['active_beds_capacity'], $validated['enable_mode_b']);

        $hospital->update($validated);

        if (is_array($modeBInput)) {
            foreach (DepartmentForm::all() as $dept) {
                $fieldSettings = is_array($dept->field_settings) ? $dept->field_settings : [];
                $fieldSettings['enable_mode_b'] = filter_var($modeBInput[$dept->slug] ?? false, FILTER_VALIDATE_BOOLEAN);
                $dept->update(['field_settings' => $fieldSettings]);
            }
        }

        AuditLoggerService::log(
            'UPDATE',
            "{$user->name} updated Hospital Profile and Branding Colors",
            'HospitalSetting',
            $hospital->id,
            null,
            ['before' => $oldData, 'after' => $validated]
        );

        return back()->with('success', 'Hospital branding, colors, and configuration updated successfully.');
    }
}
