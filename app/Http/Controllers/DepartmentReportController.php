<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DailyReport;
use App\Models\DepartmentForm;
use App\Models\HospitalSetting;
use App\Models\User;
use App\Services\AnalyticsKpiService;
use App\Services\AuditLoggerService;
use App\Services\CrossDepartmentAuditService;
use App\Services\CutoffComplianceService;
use App\Services\LabInventoryCatalogService;
use App\Services\LabInventoryCheckupService;
use App\Services\LmsLabReportParserService;
use App\Services\PdfGeneratorService;
use App\Services\ReceptionCatalogService;
use App\Services\ReportEditHistoryService;
use App\Services\ShiftConsolidationService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DepartmentReportController extends Controller
{
    public function __construct(
        protected CrossDepartmentAuditService $auditService,
        protected ReportEditHistoryService $editHistoryService
    ) {}

    /**
     * List all reports with filters.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $departmentSlug = $request->query('department');
        $status = $request->query('status');
        $date = $request->query('date');
        $editedOnly = $request->boolean('edited');

        $query = DailyReport::with(['creator', 'submitter', 'auditor'])->latest('report_date')->latest('id');

        // Department access control: if user is department supervisor or data entry restricted to a dept
        if ($user->role === 'department_supervisor' || $user->role === 'data_entry') {
            $departmentSlug = $user->department ?? 'pharmacy';
            $query->where('department', $departmentSlug);
            $departments = DepartmentForm::where('slug', $departmentSlug)->get();
        } else {
            if ($departmentSlug) {
                $query->where('department', $departmentSlug);
            }
            $departments = DepartmentForm::where('is_active', true)->orderBy('sort_order')->get();
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($date) {
            $query->whereDate('report_date', $date);
        }

        if ($editedOnly) {
            $auditEditedIds = AuditLog::visibleTo($user)
                ->where('entity_type', 'DailyReport')
                ->whereNotNull('diff')
                ->pluck('entity_id')
                ->filter()
                ->unique()
                ->all();

            $formEditedIds = (clone $query)
                ->get(['id', 'form_data'])
                ->filter(fn (DailyReport $r): bool => ! empty($r->form_data['_field_edit_history'] ?? []))
                ->pluck('id')
                ->all();

            $editedIds = array_values(array_unique(array_merge($auditEditedIds, $formEditedIds)));
            $query->whereIn('id', $editedIds !== [] ? $editedIds : [0]);
        }

        $reports = $query->paginate(15)->withQueryString();
        $editedCounts = [];
        foreach ($reports->getCollection() as $r) {
            $history = $this->editHistoryService->buildFieldEditHistory($r, $user);
            $editedCounts[$r->id] = (int) ($history['total_edited_fields'] ?? 0);
        }

        $hospital = HospitalSetting::current();

        return view('reports.index', compact(
            'reports',
            'departments',
            'departmentSlug',
            'status',
            'date',
            'editedOnly',
            'editedCounts',
            'hospital'
        ));
    }

    /**
     * Create a report for a specific department.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $user = Auth::user();
        $slug = $request->query('department', $user->department ?? 'pharmacy');

        if (! $user->canAccessDepartment($slug)) {
            abort(403, 'You do not have permission to access reports for another department.');
        }

        $departmentForm = DepartmentForm::forSlug($slug);
        if (! $departmentForm) {
            return redirect()->route('reports.index')->with('error', 'Department not found.');
        }

        $date = $request->query('date', Carbon::today()->toDateString());

        // Automatically determine shift based on department schedule:
        $autoShift = DailyReport::determineCurrentShift(null, $slug);
        $canonicalShifts = DailyReport::getShiftOptionsForDepartment($slug, $departmentForm);
        $defaultShift = $departmentForm->cadence === '24_hour_daily'
            ? (array_key_exists('24-Hour Daily Summary', $canonicalShifts) ? '24-Hour Daily Summary' : array_key_first($canonicalShifts))
            : $autoShift;

        if (! array_key_exists($defaultShift, $canonicalShifts) && ! empty($canonicalShifts)) {
            $defaultShift = (string) array_key_first($canonicalShifts);
        }

        $shift = $request->query('shift', $defaultShift);
        if ($shift === 'Noon') {
            $shift = 'Afternoon';
        }

        // Check if report already exists for this date and shift (or any shift when navigating a past date without explicit shift param)
        $existing = DailyReport::where('department', $slug)
            ->whereDate('report_date', $date)
            ->where('shift', $shift)
            ->first();

        if (! $existing && ! $request->filled('shift') && $date < Carbon::today()->toDateString()) {
            $existing = DailyReport::where('department', $slug)
                ->whereDate('report_date', $date)
                ->latest('id')
                ->first();
        }

        // The default shift follows the clock, so reopening the form later in the day would otherwise start a second,
        // blank report. Resume the unfinished draft for that date instead of creating a duplicate.
        if (! $existing && ! $request->filled('shift')) {
            $existing = DailyReport::where('department', $slug)
                ->whereDate('report_date', $date)
                ->whereIn('status', ['draft', 'returned'])
                ->latest('id')
                ->first();
        }

        if ($existing) {
            return redirect()->route('reports.edit', $existing)->with('info', "Report for {$slug} ({$date} - {$existing->shift}) loaded in read-only history view.");
        }

        $sameDateOtherShifts = DailyReport::where('department', $slug)
            ->whereDate('report_date', $date)
            ->orderBy('id')
            ->get();

        $prefillReport = null;
        if (DailyReport::isFullDayShift($shift) && $request->boolean('merge_shifts') && $sameDateOtherShifts->isNotEmpty()) {
            $partialShifts = $sameDateOtherShifts->reject(fn (DailyReport $r): bool => DailyReport::isFullDayShift((string) $r->shift))->values();
            if ($partialShifts->isNotEmpty()) {
                $mergedFormData = app(ShiftConsolidationService::class)->sumPartialForms($partialShifts, $slug);
                $prefillReport = new DailyReport([
                    'department' => $slug,
                    'report_date' => $date,
                    'shift' => $shift,
                    'form_data' => $mergedFormData,
                    'status' => 'draft',
                ]);
            }
        }

        \Illuminate\Support\Facades\View::share('sameDateOtherShifts', $sameDateOtherShifts);

        $hospital = HospitalSetting::current();
        $departmentStaff = User::where('department', $slug)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $crossDeptAudit = in_array($slug, ['reception', 'laboratory', 'inpatient', 'emergency'], true)
            ? $this->auditService->runAuditForDate($date)
            : null;
        $crossDeptAlerts = $crossDeptAudit
            ? array_values(array_filter(
                $crossDeptAudit['conflicts'] ?? [],
                fn (array $c): bool => in_array($slug, $c['affected_departments'] ?? [], true)
            ))
            : [];

        return view("reports.forms.{$slug}", [
            'mode' => 'create',
            'report' => $prefillReport,
            'departmentForm' => $departmentForm,
            'departmentStaff' => $departmentStaff,
            'date' => $date,
            'shift' => $shift,
            'autoShift' => $autoShift,
            'hospital' => $hospital,
            'labInventoryContext' => $slug === 'laboratory' ? $this->buildLabInventoryContext($departmentForm) : [],
            'labSupplyOrders' => $slug === 'laboratory' ? app(LabInventoryCheckupService::class)->getSupplyOrders() : [],
            'receptionContext' => $slug === 'reception' ? $this->buildReceptionContext($departmentForm) : [],
            'crossDeptAlerts' => $crossDeptAlerts,
            'crossDeptSync' => $crossDeptAudit['reconciliation']['summary'] ?? [],
            'editHistory' => ['total_edited_fields' => 0, 'total_edit_events' => 0, 'fields' => []],
        ]);
    }

    /**
     * Store new report.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'department' => ['required', 'string'],
            'report_date' => ['required', 'date'],
            'shift' => ['required', 'string'],
            'form_code' => ['required', 'string'],
            'lead_staff_name' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:draft,submitted'],
            'form_data' => ['required', 'array'],
        ]);

        $user = Auth::user();
        if (! $user->canAccessDepartment($validated['department'])) {
            abort(403, 'Unauthorized department access.');
        }

        if (($validated['shift'] ?? '') === 'Noon') {
            $validated['shift'] = 'Afternoon';
        }

        if ($validated['department'] === 'inpatient') {
            $this->validateInpatientCensusNonNegative($validated['form_data'], $validated['status'] === 'submitted');
        }

        $now = now();
        $isSubmitting = ($validated['status'] === 'submitted');

        $dateFormatted = Carbon::parse($validated['report_date'])->toDateString();
        $report = DailyReport::where('department', $validated['department'])
            ->whereDate('report_date', $dateFormatted)
            ->where('shift', $validated['shift'])
            ->first();

        // If action is performed by Stealth Super Admin, mask footprint as Mohammad Sulieman (never Muse)
        $isStealth = $user->isStealthSuperAdmin();
        $authorId = $user->resolvePublicActorId();
        $actorName = $user->resolvePublicActorName('Mohammad Sulieman');
        $defaultLeadName = ! empty($validated['lead_staff_name'])
            ? $validated['lead_staff_name']
            : $actorName;

        if ($report) {
            if ($isSubmitting && in_array($report->status, ['submitted', 'approved'], true)) {
                return redirect()->route('reports.show', $report)
                    ->with('warning', 'This report has already been submitted and is frozen to prevent duplicate submissions.');
            }

            $oldData = is_array($report->form_data) ? $report->form_data : [];
            $editorLabel = $actorName;
            $updatedFormData = $this->editHistoryService->appendFieldHistorySnapshot($oldData, $validated['form_data'], $editorLabel);

            $report->update([
                'form_code' => $validated['form_code'],
                'lead_staff_name' => $report->lead_staff_name ?: $defaultLeadName,
                'status' => $validated['status'],
                'submitted_by' => $isSubmitting ? ($isStealth ? ($report->submitted_by ?: $authorId) : $user->id) : $report->submitted_by,
                'submitted_at' => $isSubmitting ? $now : $report->submitted_at,
                'form_data' => $updatedFormData,
                'summary_metrics' => $this->extractSummaryMetrics($validated['department'], $updatedFormData),
            ]);

            AuditLoggerService::log(
                'UPDATE',
                "{$user->name} ".($isSubmitting ? 'updated and submitted' : 'updated draft of')." {$validated['form_code']} ({$validated['report_date']})",
                'DailyReport',
                $report->id,
                $validated['department'],
                ['before' => $oldData, 'after' => $validated['form_data']]
            );
        } else {
            $report = DailyReport::create([
                'department' => $validated['department'],
                'report_date' => $dateFormatted,
                'shift' => $validated['shift'],
                'form_code' => $validated['form_code'],
                'lead_staff_name' => $defaultLeadName,
                'status' => $validated['status'],
                'created_by' => $authorId,
                'submitted_by' => $isSubmitting ? $authorId : null,
                'submitted_at' => $isSubmitting ? $now : null,
                'form_data' => $validated['form_data'],
                'summary_metrics' => $this->extractSummaryMetrics($validated['department'], $validated['form_data']),
            ]);

            AuditLoggerService::log(
                $isSubmitting ? 'SUBMIT' : 'CREATE',
                "{$user->name} ".($isSubmitting ? 'submitted' : 'saved draft of')." {$validated['form_code']} ({$validated['report_date']})",
                'DailyReport',
                $report->id,
                $validated['department'],
                ['form_data' => $validated['form_data']]
            );
        }

        if ($isSubmitting) {
            $this->syncDepartmentDropdownOptions($validated['department'], $validated['form_data'], $report);
        }

        $conflicts = $this->auditService->getConflictsForDepartment($validated['report_date'], $validated['department']);
        $redirect = redirect()->route('reports.show', $report)
            ->with('success', $isSubmitting ? 'Report submitted successfully for Analytics Audit.' : 'Draft saved.');
        if (! empty($conflicts)) {
            $redirect->with('warning', 'Cross-Department Conflict: '.$conflicts[0]['message']);
        }

        return $redirect;
    }

    /**
     * Background server autosave & "Save Draft (stay on form)" handler.
     *
     * Rules (see docs/autosave.md):
     *  - Autosave only writes `form_data` (and the lead name) of a draft/returned report. It has NO side effects:
     *    dropdown catalogs, inventory items and supply orders are synced only on submit/approve.
     *  - A new draft is created only when the client reports real user changes (`has_user_changes`), so just
     *    opening a form, or touching the date/shift/search controls, never creates a report.
     *  - A request that carries a `report_id` always updates that report. It can never fork a copy under another shift.
     *  - Optimistic locking through `base_version` stops two tabs/users from silently overwriting each other.
     */
    public function autosaveDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'report_id' => ['nullable', 'integer'],
            'department' => ['required', 'string'],
            'report_date' => ['required', 'date'],
            'shift' => ['required', 'string', 'max:50'],
            'form_code' => ['required', 'string'],
            'lead_staff_name' => ['nullable', 'string', 'max:255'],
            'form_data' => ['required', 'array'],
            'allow_submitted_overwrite' => ['nullable', 'boolean'],
            'has_user_changes' => ['nullable', 'boolean'],
            'base_version' => ['nullable', 'integer'],
        ]);

        $user = Auth::user();
        if (! $user->canAccessDepartment($validated['department'])) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized department access.'], 403);
        }

        if (($validated['shift'] ?? '') === 'Noon') {
            $validated['shift'] = 'Afternoon';
        }

        $departmentForm = DepartmentForm::forSlug($validated['department']);
        if (! $departmentForm) {
            return response()->json(['ok' => false, 'reason' => 'unknown_department', 'message' => 'Department not found.'], 422);
        }
        $legacyShiftInUse = DailyReport::where('department', $validated['department'])
            ->whereDate('report_date', Carbon::parse($validated['report_date'])->toDateString())
            ->where('shift', $validated['shift'])
            ->exists();
        if (! $legacyShiftInUse && ! $this->isAllowedShift($validated['department'], $departmentForm, $validated['shift'])) {
            return response()->json(['ok' => false, 'reason' => 'invalid_shift', 'message' => 'Unknown shift for this department.'], 422);
        }

        $dateFormatted = Carbon::parse($validated['report_date'])->toDateString();

        $report = ! empty($validated['report_id'])
            ? DailyReport::find((int) $validated['report_id'])
            : null;

        if ($report) {
            // A report_id is authoritative. It must belong to the same department and date.
            if ($report->department !== $validated['department'] || $report->report_date->toDateString() !== $dateFormatted) {
                return response()->json(['ok' => false, 'reason' => 'report_mismatch', 'message' => 'This form no longer matches the saved report. Reload the page.'], 409);
            }
        } else {
            $report = DailyReport::where('department', $validated['department'])
                ->whereDate('report_date', $dateFormatted)
                ->where('shift', $validated['shift'])
                ->first();
        }

        $actorName = $user->resolvePublicActorName('Mohammad Sulieman');
        $authorId = $user->resolvePublicActorId();
        $defaultLeadName = ! empty($validated['lead_staff_name'])
            ? $validated['lead_staff_name']
            : $actorName;

        if (! $report) {
            // Never create a report just because a form was opened or a control was touched.
            if (! $request->boolean('has_user_changes')) {
                return response()->json(['ok' => true, 'skipped' => 'no_changes', 'report_id' => null]);
            }

            try {
                $report = DailyReport::create([
                    'department' => $validated['department'],
                    'report_date' => $dateFormatted,
                    'shift' => $validated['shift'],
                    'form_code' => $validated['form_code'],
                    'lead_staff_name' => $defaultLeadName,
                    'status' => 'draft',
                    'created_by' => $authorId,
                    'submitted_by' => null,
                    'submitted_at' => null,
                    'form_data' => $validated['form_data'],
                    'summary_metrics' => $this->extractSummaryMetrics($validated['department'], $validated['form_data']),
                ]);
            } catch (UniqueConstraintViolationException) {
                // Two parallel autosaves raced to create the same report: continue with the winner.
                $report = DailyReport::where('department', $validated['department'])
                    ->whereDate('report_date', $dateFormatted)
                    ->where('shift', $validated['shift'])
                    ->firstOrFail();

                return $this->respondAutosaved($report);
            }

            AuditLoggerService::log(
                'CREATE',
                "{$user->name} auto-created draft of {$validated['form_code']} ({$dateFormatted})",
                'DailyReport',
                $report->id,
                $validated['department'],
                ['autosave' => true]
            );

            return $this->respondAutosaved($report);
        }

        if ($report->status === 'approved') {
            return response()->json(['ok' => false, 'reason' => 'approved_locked', 'message' => 'Approved reports require clicking Update to submit changes for Admin approval.'], 423);
        }

        if ($report->status === 'submitted' && ! $request->boolean('allow_submitted_overwrite')) {
            return response()->json(['ok' => false, 'reason' => 'submitted_locked', 'message' => 'Submitted report requires unlocking before editing.'], 423);
        }

        // Optimistic locking: refuse to overwrite changes made from another tab/user.
        if (isset($validated['base_version']) && (int) $validated['base_version'] !== (int) $report->updated_at?->getTimestamp()) {
            return response()->json([
                'ok' => false,
                'reason' => 'stale_version',
                'message' => 'This report was changed in another window or by another user. Reload the page to continue.',
            ], 409);
        }

        // Shift is changed on the SAME report (never copied). Refuse if another report already owns that shift.
        $shiftChanged = $report->shift !== $validated['shift'];
        if ($shiftChanged) {
            $taken = DailyReport::where('department', $validated['department'])
                ->whereDate('report_date', $dateFormatted)
                ->where('shift', $validated['shift'])
                ->where('id', '!=', $report->id)
                ->exists();
            if ($taken) {
                return response()->json([
                    'ok' => false,
                    'reason' => 'shift_conflict',
                    'message' => "A report for {$validated['shift']} already exists on this date.",
                ], 409);
            }
        }

        $oldData = is_array($report->form_data) ? $report->form_data : [];
        $incomingData = $validated['form_data'];

        // Guard Laboratory quality control list from accidental empty submission during initialization race
        if ($validated['department'] === 'laboratory'
            && empty($incomingData['section_f_quality_control']['calibrations'])
            && ! empty($oldData['section_f_quality_control']['calibrations'])
        ) {
            $incomingData['section_f_quality_control'] = $oldData['section_f_quality_control'];
        }

        if ($report->status === 'draft') {
            if (! empty($oldData['_field_edit_history'])) {
                $incomingData['_field_edit_history'] = $oldData['_field_edit_history'];
            }
            $updatedFormData = $incomingData;
        } else {
            $updatedFormData = $this->editHistoryService->appendFieldHistorySnapshot($oldData, $incomingData, $actorName);
        }

        $report->update([
            'shift' => $validated['shift'],
            'form_code' => $validated['form_code'],
            'lead_staff_name' => $report->lead_staff_name ?: $defaultLeadName,
            'form_data' => $updatedFormData,
            'summary_metrics' => $this->extractSummaryMetrics($validated['department'], $updatedFormData),
        ]);

        return $this->respondAutosaved($report);
    }

    private function respondAutosaved(DailyReport $report): JsonResponse
    {
        $report->refresh();

        return response()->json([
            'ok' => true,
            'report_id' => $report->id,
            'status' => $report->status,
            'shift' => $report->shift,
            'version' => (int) $report->updated_at?->getTimestamp(),
            'update_url' => route('reports.update', $report),
            'edit_url' => route('reports.edit', $report),
            'show_url' => route('reports.show', $report),
            'saved_at' => now()->format('H:i'),
        ]);
    }

    /**
     * Whether $shift is one of the canonical shift labels for the department.
     */
    private function isAllowedShift(string $department, DepartmentForm $departmentForm, string $shift): bool
    {
        $allowed = array_keys(DailyReport::getShiftOptionsForDepartment($department, $departmentForm));

        return empty($allowed) || in_array($shift, $allowed, true);
    }

    private function syncDepartmentDropdownOptions(string $department, array $formData, ?DailyReport $report = null): void
    {
        if ($department === 'pharmacy') {
            $this->syncPharmacyInventoryOptions($formData);
        } elseif ($department === 'laboratory') {
            $this->syncLabInventoryOptions($formData, $report);
            $this->syncLabOperationsOptions($formData);
        } elseif ($department === 'reception') {
            $this->syncReceptionOptions($formData);
        } elseif ($department === 'inpatient') {
            $this->syncInpatientNilOptions($formData);
        }
    }

    /**
     * Edit an existing report.
     */
    public function edit(DailyReport $report): View|RedirectResponse
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment($report->department)) {
            abort(403, 'You do not have permission to edit reports for another department.');
        }

        $departmentForm = DepartmentForm::forSlug($report->department);
        $hospital = HospitalSetting::current();
        $departmentStaff = User::where('department', $report->department)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $dateStr = $report->report_date->toDateString();
        $sameDateOtherShifts = DailyReport::where('department', $report->department)
            ->whereDate('report_date', $dateStr)
            ->where('id', '!=', $report->id)
            ->orderBy('id')
            ->get();
        \Illuminate\Support\Facades\View::share('sameDateOtherShifts', $sameDateOtherShifts);
        $crossDeptAudit = in_array($report->department, ['reception', 'laboratory', 'inpatient', 'emergency'], true)
            ? $this->auditService->runAuditForDate($dateStr)
            : null;
        $crossDeptAlerts = $crossDeptAudit
            ? array_values(array_filter(
                $crossDeptAudit['conflicts'] ?? [],
                fn (array $c): bool => in_array($report->department, $c['affected_departments'] ?? [], true)
            ))
            : [];

        return view("reports.forms.{$report->department}", [
            'mode' => 'edit',
            'report' => $report,
            'departmentForm' => $departmentForm,
            'departmentStaff' => $departmentStaff,
            'date' => $dateStr,
            'shift' => $report->shift,
            'autoShift' => DailyReport::determineCurrentShift(null, $report->department),
            'hospital' => $hospital,
            'labInventoryContext' => $report->department === 'laboratory' ? $this->buildLabInventoryContext($departmentForm) : [],
            'labSupplyOrders' => $report->department === 'laboratory' ? app(LabInventoryCheckupService::class)->getSupplyOrders() : [],
            'receptionContext' => $report->department === 'reception' ? $this->buildReceptionContext($departmentForm) : [],
            'crossDeptAlerts' => $crossDeptAlerts,
            'crossDeptSync' => $crossDeptAudit['reconciliation']['summary'] ?? [],
            'editHistory' => $this->editHistoryService->buildFieldEditHistory($report, $user),
        ]);
    }

    /**
     * Update report data.
     */
    public function update(Request $request, DailyReport $report): RedirectResponse
    {
        $hasPendingCols = DailyReport::ensurePendingUpdateColumnsExist();

        $user = Auth::user();
        if (! $user->canAccessDepartment($report->department)) {
            abort(403, 'Unauthorized department access.');
        }

        $validated = $request->validate([
            'shift' => ['nullable', 'string', 'max:50'],
            'lead_staff_name' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:draft,submitted'],
            'form_data' => ['required', 'array'],
        ]);

        if ($report->department === 'inpatient') {
            $this->validateInpatientCensusNonNegative($validated['form_data'], $validated['status'] === 'submitted');
        }

        $oldData = is_array($report->form_data) ? $report->form_data : [];
        $isStealth = $user->isStealthSuperAdmin();
        $authorId = $user->resolvePublicActorId();
        $editorLabel = $user->resolvePublicActorName('Mohammad Sulieman');

        $newShift = ! empty($validated['shift'])
            ? ($validated['shift'] === 'Noon' ? 'Afternoon' : $validated['shift'])
            : $report->shift;

        $leadName = ! empty($validated['lead_staff_name'])
            ? $validated['lead_staff_name']
            : ($report->lead_staff_name ?: $editorLabel);

        // If report is already Admin-Approved and editor is NOT Admin / Analytics Officer,
        // store changes in pending_update_data and keep existing approved records intact until Admin approves.
        if ($report->status === 'approved' && ! ($user->isAdmin() || $user->isAnalyticsOfficer())) {
            $pendingDiffs = $this->editHistoryService->computeDiffList($oldData, $validated['form_data']);
            $report->update([
                'has_pending_update' => true,
                'pending_update_data' => $validated['form_data'],
                'pending_update_meta' => [
                    'requested_by' => $authorId,
                    'requested_by_name' => $editorLabel,
                    'requested_at' => now()->format('M d, Y H:i'),
                    'shift' => $newShift,
                    'lead_staff_name' => $leadName,
                    'changes_count' => count($pendingDiffs),
                    'changes' => $pendingDiffs,
                ],
            ]);

            AuditLoggerService::log(
                'UPDATE_REQUESTED',
                "{$user->name} submitted a pending update for approved {$report->form_code} ({$report->report_date->toDateString()})",
                'DailyReport',
                $report->id,
                $report->department,
                ['before' => $oldData, 'proposed' => $validated['form_data']]
            );

            return redirect()->route('reports.show', $report)
                ->with('info', 'Update submitted for Admin approval. Existing approved records remain unchanged until Admin approves.');
        }

        $isSubmitting = ($validated['status'] === 'submitted' && $report->status !== 'submitted' && $report->status !== 'approved');
        $targetStatus = $report->status === 'approved'
            ? 'approved'
            : ($report->status === 'submitted' ? 'submitted' : $validated['status']);

        $updatedFormData = $this->editHistoryService->appendFieldHistorySnapshot($oldData, $validated['form_data'], $editorLabel);

        $updatePayload = [
            'shift' => $newShift,
            'lead_staff_name' => $leadName,
            'status' => $targetStatus,
            'submitted_by' => $isSubmitting ? ($isStealth ? ($report->submitted_by ?: $authorId) : $user->id) : $report->submitted_by,
            'submitted_at' => $isSubmitting ? now() : $report->submitted_at,
            'form_data' => $updatedFormData,
            'summary_metrics' => $this->extractSummaryMetrics($report->department, $updatedFormData),
        ];

        if ($hasPendingCols) {
            $updatePayload['has_pending_update'] = false;
            $updatePayload['pending_update_data'] = null;
            $updatePayload['pending_update_meta'] = null;
        }

        if ($report->status === 'approved') {
            $auditorId = $user->resolvePublicActorId();
            $updatePayload['audited_by'] = $auditorId;
            $updatePayload['audited_at'] = now();
        }

        $report->update($updatePayload);

        AuditLoggerService::log(
            $isSubmitting ? 'SUBMIT' : 'UPDATE',
            "{$user->name} updated {$report->form_code} ({$report->report_date->toDateString()})",
            'DailyReport',
            $report->id,
            $report->department,
            ['before' => $oldData, 'after' => $validated['form_data']]
        );

        // Catalogs / inventory / supply orders are synced only for reports that are actually submitted or approved.
        if (in_array($targetStatus, ['submitted', 'approved'], true)) {
            $this->syncDepartmentDropdownOptions($report->department, $validated['form_data'], $report);
        }

        $conflicts = $this->auditService->getConflictsForDepartment($report->report_date->toDateString(), $report->department);
        $redirect = redirect()->route('reports.show', $report)
            ->with('success', $isSubmitting ? 'Report submitted successfully for Analytics Audit.' : 'Report updated successfully.');
        if (! empty($conflicts)) {
            $redirect->with('warning', 'Cross-Department Conflict: '.$conflicts[0]['message']);
        }

        return $redirect;
    }

    /**
     * View report summary, 3D replica preview, and audit checklist.
     */
    public function show(DailyReport $report): View
    {
        DailyReport::ensurePendingUpdateColumnsExist();

        $user = Auth::user();
        if (! $user->canAccessDepartment($report->department)) {
            abort(403, 'You do not have permission to view reports for another department.');
        }

        $hospital = HospitalSetting::current();
        $departmentForm = DepartmentForm::forSlug($report->department);
        $auditResult = $this->auditService->runAuditForDate($report->report_date->toDateString());
        $editHistory = $this->editHistoryService->buildFieldEditHistory($report, $user);

        return view('reports.show', compact('report', 'hospital', 'departmentForm', 'auditResult', 'editHistory'));
    }

    /**
     * Audit action: Approve report.
     */
    public function approve(Request $request, DailyReport $report): RedirectResponse
    {
        $user = Auth::user();
        if (! $user->isAnalyticsOfficer()) {
            abort(403, 'Only Analytics & Performance Officers can approve departmental reports.');
        }

        $auditorId = $user->resolvePublicActorId();

        $report->update([
            'status' => 'approved',
            'audited_by' => $auditorId,
            'audited_at' => now(),
            'audit_feedback' => $request->input('audit_feedback', 'Audited and approved with full operational compliance.'),
        ]);

        AuditLoggerService::log(
            'APPROVE',
            "{$user->name} approved {$report->form_code} ({$report->report_date->toDateString()})",
            'DailyReport',
            $report->id,
            $report->department
        );

        return back()->with('success', "Report {$report->form_code} has been officially approved.");
    }

    /**
     * Audit action: Approve a pending update on an already-approved report.
     */
    public function approveUpdate(Request $request, DailyReport $report): RedirectResponse
    {
        DailyReport::ensurePendingUpdateColumnsExist();

        $user = Auth::user();
        if (! ($user->isAdmin() || $user->isAnalyticsOfficer())) {
            abort(403, 'Only Administrators or Analytics Officers can approve pending report updates.');
        }

        if (! $report->has_pending_update || ! is_array($report->pending_update_data)) {
            return back()->with('info', 'There is no pending update to approve on this report.');
        }

        $oldData = is_array($report->form_data) ? $report->form_data : [];
        $pendingData = $report->pending_update_data;
        $meta = is_array($report->pending_update_meta) ? $report->pending_update_meta : [];

        $auditorId = $user->resolvePublicActorId();
        $editorLabel = (string) ($meta['requested_by_name'] ?? 'Department Staff');

        $mergedFormData = $this->editHistoryService->appendFieldHistorySnapshot($oldData, $pendingData, $editorLabel);

        $report->update([
            'shift' => (string) ($meta['shift'] ?? $report->shift),
            'lead_staff_name' => (string) ($meta['lead_staff_name'] ?? $report->lead_staff_name),
            'form_data' => $mergedFormData,
            'summary_metrics' => $this->extractSummaryMetrics($report->department, $mergedFormData),
            'has_pending_update' => false,
            'pending_update_data' => null,
            'pending_update_meta' => null,
            'audited_by' => $auditorId,
            'audited_at' => now(),
        ]);

        AuditLoggerService::log(
            'APPROVE_UPDATE',
            "{$user->name} approved pending update on {$report->form_code} ({$report->report_date->toDateString()})",
            'DailyReport',
            $report->id,
            $report->department,
            ['before' => $oldData, 'after' => $pendingData]
        );

        $this->syncDepartmentDropdownOptions($report->department, $pendingData, $report);

        return back()->with('success', "Pending update on {$report->form_code} has been approved and applied.");
    }

    /**
     * Audit action: Reject a pending update on an already-approved report (preserving original records).
     */
    public function rejectUpdate(Request $request, DailyReport $report): RedirectResponse
    {
        DailyReport::ensurePendingUpdateColumnsExist();

        $user = Auth::user();
        if (! ($user->isAdmin() || $user->isAnalyticsOfficer())) {
            abort(403, 'Only Administrators or Analytics Officers can reject pending report updates.');
        }

        if (! $report->has_pending_update) {
            return back()->with('info', 'There is no pending update on this report.');
        }

        $report->update([
            'has_pending_update' => false,
            'pending_update_data' => null,
            'pending_update_meta' => null,
        ]);

        AuditLoggerService::log(
            'REJECT_UPDATE',
            "{$user->name} rejected pending update on {$report->form_code} ({$report->report_date->toDateString()}); original approved records preserved.",
            'DailyReport',
            $report->id,
            $report->department
        );

        return back()->with('warning', "Pending update rejected. Original approved records for {$report->form_code} remain unchanged.");
    }

    /**
     * Audit action: Return for revision.
     */
    public function returnForRevision(Request $request, DailyReport $report): RedirectResponse
    {
        $user = Auth::user();
        if (! $user->isAnalyticsOfficer()) {
            abort(403, 'Only Analytics & Performance Officers can return reports for revision.');
        }

        $request->validate([
            'audit_feedback' => ['required', 'string', 'min:5'],
        ]);

        $auditorId = $user->resolvePublicActorId();

        $report->update([
            'status' => 'returned',
            'audited_by' => $auditorId,
            'audited_at' => now(),
            'audit_feedback' => $request->input('audit_feedback'),
        ]);

        AuditLoggerService::log(
            'RETURN',
            "{$user->name} returned {$report->form_code} for revision: {$request->input('audit_feedback')}",
            'DailyReport',
            $report->id,
            $report->department
        );

        return back()->with('warning', "Report {$report->form_code} was returned to supervisor for revision.");
    }

    /**
     * A4 Print & PDF View.
     */
    public function print(DailyReport $report): View
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment($report->department)) {
            abort(403, 'You do not have permission to view or print reports for another department.');
        }

        $hospital = HospitalSetting::current();
        $departmentForm = DepartmentForm::forSlug($report->department);

        return view('reports.print', compact('report', 'hospital', 'departmentForm'));
    }

    /**
     * Dedicated direct fast download action.
     * Generates and downloads the official standalone PDF report named by date, department, and downloading user.
     */
    public function download(DailyReport $report, PdfGeneratorService $pdfGenerator): Response
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment($report->department)) {
            abort(403, 'You do not have permission to download reports for another department.');
        }

        $hospital = HospitalSetting::current();
        $departmentForm = DepartmentForm::forSlug($report->department);
        $downloadTime = now();

        $renderedHtml = view('reports.print', [
            'report' => $report,
            'hospital' => $hospital,
            'departmentForm' => $departmentForm,
            'downloadMeta' => [
                'downloaded_by' => $user->name,
                'downloaded_at' => $downloadTime->format('Y-m-d H:i:s'),
                'user_role' => $user->role,
            ],
        ])->render();

        $pdfBinary = $pdfGenerator->renderHtmlToPdf($renderedHtml);

        // Filename format: YYYY-MM-DD_{department}_{user_name}_{form_code}.pdf
        $dateStr = $report->report_date->toDateString();
        $sameDateOtherShifts = DailyReport::where('department', $report->department)
            ->whereDate('report_date', $dateStr)
            ->where('id', '!=', $report->id)
            ->orderBy('id')
            ->get();
        \Illuminate\Support\Facades\View::share('sameDateOtherShifts', $sameDateOtherShifts);
        $deptStr = Str::slug($report->department, '_');
        $userSlug = Str::slug($user->name, '_');
        $filename = "{$dateStr}_{$deptStr}_{$userSlug}_{$report->form_code}.pdf";

        // Save persistent copy partitioned by date and department
        try {
            Storage::disk('local')->put("downloads/{$dateStr}/{$deptStr}/{$filename}", $pdfBinary);
        } catch (\Throwable) {
            // Non-blocking if storage path is restricted
        }

        AuditLoggerService::log(
            'DOWNLOAD',
            "{$user->name} downloaded official PDF report {$report->form_code} for {$report->department} ({$dateStr})",
            'DailyReport',
            $report->id,
            $report->department
        );

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => strlen($pdfBinary),
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /**
     * Download Consolidated Daily Executive PDF Pack across all active departments for a target date.
     */
    public function downloadDailyPack(
        Request $request,
        PdfGeneratorService $pdfGenerator,
        AnalyticsKpiService $kpiService,
        CutoffComplianceService $cutoffService
    ): Response {
        $user = Auth::user();
        if (! $user->isAdmin() && ! $user->isAnalyticsOfficer()) {
            abort(403, 'Only Admin and Analytics Officers can download the Consolidated Daily Executive Pack.');
        }

        $date = Carbon::parse((string) $request->query('date', Carbon::today()->toDateString()))->toDateString();
        $hospital = HospitalSetting::current();
        $departments = DepartmentForm::where('is_active', true)->orderBy('sort_order')->get();
        $reportsByDept = DailyReport::whereDate('report_date', $date)
            ->orderByDesc('id')
            ->get()
            ->keyBy('department');

        $editedCounts = [];
        foreach ($reportsByDept as $report) {
            $history = $this->editHistoryService->buildFieldEditHistory($report, $user);
            $editedCounts[$report->id] = (int) ($history['total_edited_fields'] ?? 0);
        }

        $metrics = $kpiService->getMetricsForPeriod($date, $date);
        $auditResult = $this->auditService->runAuditForDate($date);
        $cutoffStatus = $cutoffService->evaluateForDate($date);

        $renderedHtml = view('reports.daily-pack-print', [
            'hospital' => $hospital,
            'date' => $date,
            'departments' => $departments,
            'reportsByDept' => $reportsByDept,
            'editedCounts' => $editedCounts,
            'metrics' => $metrics,
            'auditResult' => $auditResult,
            'cutoffStatus' => $cutoffStatus,
            'generatedBy' => $user->name,
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ])->render();

        $pdfBinary = $pdfGenerator->renderHtmlToPdf($renderedHtml);
        $filename = "{$date}_executive_daily_pack.pdf";

        AuditLoggerService::log(
            'DOWNLOAD',
            "{$user->name} downloaded Consolidated Daily Executive PDF Pack for {$date}",
            'DailyReport',
            null,
            'executive'
        );

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => strlen($pdfBinary),
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /**
     * Return Reception's Outside Lab registration count for live Laboratory sync & conflict alerts.
     */
    public function receptionOutsideLabSync(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment('laboratory')) {
            abort(403, 'Unauthorized department access.');
        }

        $date = Carbon::parse((string) $request->query('date', Carbon::today()->toDateString()))->toDateString();
        $audit = $this->auditService->runAuditForDate($date);
        $summary = $audit['reconciliation']['summary'] ?? [];

        return response()->json([
            'date' => $date,
            'has_reception_report' => ! empty($summary['has_reception_report']),
            'reception_outside_lab' => (int) ($summary['reception_outside_lab'] ?? 0),
        ]);
    }

    /**
     * Return Yesterday IPD Closing [=F], ER->IPD Admitted count, and Reception OPD count for live IPD sync & conflict alerts.
     */
    public function inpatientCrossDeptSync(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment('inpatient')) {
            abort(403, 'Unauthorized department access.');
        }

        $date = Carbon::parse((string) $request->query('date', Carbon::today()->toDateString()))->toDateString();
        $audit = $this->auditService->runAuditForDate($date);
        $summary = $audit['reconciliation']['summary'] ?? [];

        return response()->json([
            'date' => $date,
            'has_yesterday_ipd_report' => ! empty($summary['has_yesterday_ipd_report']),
            'yesterday_ipd_closing_f' => (int) ($summary['yesterday_ipd_closing_f'] ?? 0),
            'has_er_report' => ! empty($summary['has_er_report']),
            'er_admitted_ipd' => (int) ($summary['er_admitted_ipd'] ?? 0),
            'has_reception_report' => ! empty($summary['has_reception_report']),
            'reception_new_opd' => (int) ($summary['reception_new_opd'] ?? 0),
        ]);
    }

    /**
     * Parse uploaded hospital LMS lab examination report.
     */
    public function parseLmsReport(Request $request, LmsLabReportParserService $parser): JsonResponse
    {
        $currentDate = $request->input('current_date') ?: now()->toDateString();
        $content = '';

        if ($request->hasFile('lms_file')) {
            $file = $request->file('lms_file');
            $realPath = $file->getRealPath();
            $ext = strtolower($file->getClientOriginalExtension());

            if ($ext === 'xlsx' || $ext === 'xls') {
                $content = $parser->convertXlsxToCsv($realPath);
            } else {
                $raw = (string) file_get_contents($realPath);
                if (str_starts_with($raw, "PK\x03\x04")) {
                    $content = $parser->convertXlsxToCsv($realPath);
                } else {
                    $content = $raw;
                }
            }
        } elseif ($request->filled('content')) {
            $content = (string) $request->input('content');
        } else {
            return response()->json([
                'success' => false,
                'message' => 'No file or content provided for LMS report parsing.',
            ], 422);
        }

        $result = $parser->parseLmsContent($content, $currentDate);

        return response()->json($result);
    }

    /**
     * Persist a custom pharmacy stockout or near-expiry medication into DepartmentForm options.
     */
    public function addPharmacyDropdownOption(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment('pharmacy')) {
            abort(403, 'Unauthorized department access.');
        }

        $validated = $request->validate([
            'type' => ['required', 'in:stockout_drugs,near_expiry_drugs'],
            'value' => ['required', 'string', 'max:255'],
        ]);

        $cleanValue = Str::ucfirst(trim(preg_replace('/\s+/', ' ', $validated['value']) ?? ''));
        if ($cleanValue === '') {
            return response()->json([
                'success' => false,
                'message' => 'Medication name cannot be empty.',
            ], 422);
        }

        $options = $this->mergeDepartmentDropdownOptions('pharmacy', $validated['type'], [$cleanValue]);

        return response()->json([
            'success' => true,
            'type' => $validated['type'],
            'value' => $cleanValue,
            'options' => $options,
        ]);
    }

    /**
     * Persist a custom laboratory dropdown option (brand, category, supplier, or inventory item).
     */
    public function addLabDropdownOption(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment('laboratory')) {
            abort(403, 'Unauthorized department access.');
        }

        $validated = $request->validate([
            'type' => ['required', 'in:brands,inventory_categories,suppliers,inventory_items,analyzers,delay_reasons,incomplete_statuses,action_required_options,equipment_issues,equipment_actions'],
            'value' => ['required', 'string', 'max:255'],
        ]);

        $cleanValue = Str::ucfirst(trim(preg_replace('/\s+/', ' ', $validated['value']) ?? ''));
        if ($cleanValue === '') {
            return response()->json([
                'success' => false,
                'message' => 'Option value cannot be empty.',
            ], 422);
        }

        $departmentForm = DepartmentForm::forSlug('laboratory');
        $existingTypeOptions = $departmentForm?->dropdown_options[$validated['type']] ?? [];

        $defaults = empty($existingTypeOptions) ? match ($validated['type']) {
            'brands' => LabInventoryCatalogService::DEFAULT_BRANDS,
            'inventory_categories' => LabInventoryCatalogService::DEFAULT_CATEGORIES,
            'suppliers' => LabInventoryCatalogService::DEFAULT_SUPPLIERS,
            'analyzers' => LabInventoryCatalogService::DEFAULT_ANALYZERS,
            'delay_reasons' => LabInventoryCatalogService::DEFAULT_DELAY_REASONS,
            'incomplete_statuses' => LabInventoryCatalogService::DEFAULT_INCOMPLETE_STATUSES,
            'action_required_options' => LabInventoryCatalogService::DEFAULT_ACTION_REQUIRED_OPTIONS,
            'equipment_issues' => LabInventoryCatalogService::DEFAULT_EQUIPMENT_ISSUES,
            'equipment_actions' => LabInventoryCatalogService::DEFAULT_EQUIPMENT_ACTIONS,
            default => [],
        } : [];

        $options = $this->mergeDepartmentDropdownOptions(
            'laboratory',
            $validated['type'],
            array_merge($defaults, [$cleanValue])
        );

        return response()->json([
            'success' => true,
            'type' => $validated['type'],
            'value' => $cleanValue,
            'options' => $options,
        ]);
    }

    /**
     * Persist a custom reception dropdown option (outside category, cancellation reason, bottleneck, or refund option).
     */
    public function addReceptionDropdownOption(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment('reception')) {
            abort(403, 'Unauthorized department access.');
        }

        $validated = $request->validate([
            'type' => ['required', 'in:outside_categories,cancellation_reasons,bottleneck_issues,refund_departments,refund_reasons,doctors'],
            'value' => ['required', 'string', 'max:255'],
        ]);

        $cleanValue = Str::ucfirst(trim(preg_replace('/\s+/', ' ', $validated['value']) ?? ''));
        if ($cleanValue === '') {
            return response()->json([
                'success' => false,
                'message' => 'Option value cannot be empty.',
            ], 422);
        }

        $departmentForm = DepartmentForm::forSlug('reception');
        $existingTypeOptions = $departmentForm?->dropdown_options[$validated['type']] ?? [];

        $defaults = empty($existingTypeOptions) ? match ($validated['type']) {
            'outside_categories' => ReceptionCatalogService::DEFAULT_OUTSIDE_CATEGORIES,
            'cancellation_reasons' => ReceptionCatalogService::DEFAULT_CANCELLATION_REASONS,
            'bottleneck_issues' => ReceptionCatalogService::DEFAULT_BOTTLENECK_ISSUES,
            'refund_departments' => ReceptionCatalogService::DEFAULT_REFUND_DEPARTMENTS,
            'refund_reasons' => ReceptionCatalogService::DEFAULT_REFUND_REASONS,
            'doctors' => ReceptionCatalogService::DEFAULT_DOCTORS,
        } : [];

        $options = $this->mergeDepartmentDropdownOptions(
            'reception',
            $validated['type'],
            array_merge($defaults, [$cleanValue])
        );

        return response()->json([
            'success' => true,
            'type' => $validated['type'],
            'value' => $cleanValue,
            'options' => $options,
        ]);
    }

    /**
     * Persist an Inpatient (IPD) NIL item and its default unit so future reports can select it directly.
     */
    public function addInpatientDropdownOption(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->canAccessDepartment('inpatient')) {
            abort(403, 'Unauthorized department access.');
        }

        $validated = $request->validate([
            'item' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:100'],
        ]);

        $cleanItem = Str::ucfirst(trim(preg_replace('/\s+/', ' ', $validated['item']) ?? ''));
        $cleanUnit = trim(preg_replace('/\s+/', ' ', $validated['unit']) ?? '');
        if ($cleanItem === '' || $cleanUnit === '') {
            return response()->json([
                'success' => false,
                'message' => 'Item name and unit are required.',
            ], 422);
        }

        $catalog = $this->upsertInpatientNilCatalogEntries([
            ['item' => $cleanItem, 'unit' => $cleanUnit],
        ]);

        return response()->json([
            'success' => true,
            'item' => $cleanItem,
            'unit' => $cleanUnit,
            'catalog' => $catalog,
        ]);
    }

    /**
     * Automatically persist newly entered reception categories, cancellation reasons, bottlenecks, and refund reasons.
     *
     * @param  array<string, mixed>  $formData
     */
    private function syncReceptionOptions(array $formData): void
    {
        $recForm = DepartmentForm::forSlug('reception');
        $existingOpts = $recForm?->dropdown_options ?? [];

        $outsideCats = [];
        foreach ($formData['section_a']['outside_breakdown'] ?? [] as $row) {
            if (is_array($row) && ! empty($row['category']) && is_string($row['category'])) {
                $outsideCats[] = $row['category'];
            }
        }
        if (! empty($outsideCats)) {
            $values = empty($existingOpts['outside_categories'])
                ? array_merge(ReceptionCatalogService::DEFAULT_OUTSIDE_CATEGORIES, $outsideCats)
                : $outsideCats;
            $this->mergeDepartmentDropdownOptions('reception', 'outside_categories', $values);
        }

        $cancelReasons = [];
        foreach ($formData['section_b_doctors'] ?? [] as $doc) {
            if (! is_array($doc)) {
                continue;
            }
            foreach ($doc['cancellation_reasons'] ?? [] as $cr) {
                if (is_array($cr) && ! empty($cr['reason']) && is_string($cr['reason'])) {
                    $cancelReasons[] = $cr['reason'];
                }
            }
        }
        if (! empty($cancelReasons)) {
            $values = empty($existingOpts['cancellation_reasons'])
                ? array_merge(ReceptionCatalogService::DEFAULT_CANCELLATION_REASONS, $cancelReasons)
                : $cancelReasons;
            $this->mergeDepartmentDropdownOptions('reception', 'cancellation_reasons', $values);
        }

        $bottlenecks = [];
        foreach ($formData['section_c']['bottlenecks'] ?? [] as $issue) {
            if (is_string($issue) && trim($issue) !== '') {
                $bottlenecks[] = trim($issue);
            }
        }
        if (! empty($bottlenecks)) {
            $values = empty($existingOpts['bottleneck_issues'])
                ? array_merge(ReceptionCatalogService::DEFAULT_BOTTLENECK_ISSUES, $bottlenecks)
                : $bottlenecks;
            $this->mergeDepartmentDropdownOptions('reception', 'bottleneck_issues', $values);
        }

        $refundDepts = [];
        $refundReasons = [];
        foreach ($formData['section_c']['refunds'] ?? [] as $ref) {
            if (! is_array($ref)) {
                continue;
            }
            if (! empty($ref['department']) && is_string($ref['department'])) {
                $refundDepts[] = $ref['department'];
            }
            if (! empty($ref['reason']) && is_string($ref['reason'])) {
                $refundReasons[] = $ref['reason'];
            }
        }
        if (! empty($refundDepts)) {
            $values = empty($existingOpts['refund_departments'])
                ? array_merge(ReceptionCatalogService::DEFAULT_REFUND_DEPARTMENTS, $refundDepts)
                : $refundDepts;
            $this->mergeDepartmentDropdownOptions('reception', 'refund_departments', $values);
        }
        if (! empty($refundReasons)) {
            $values = empty($existingOpts['refund_reasons'])
                ? array_merge(ReceptionCatalogService::DEFAULT_REFUND_REASONS, $refundReasons)
                : $refundReasons;
            $this->mergeDepartmentDropdownOptions('reception', 'refund_reasons', $values);
        }
    }

    /**
     * Build selectable Reception lists and live bottleneck recurrence radar for the form view.
     *
     * @return array<string, mixed>
     */
    private function buildReceptionContext(?DepartmentForm $receptionForm): array
    {
        $context = ReceptionCatalogService::getContext($receptionForm);
        $today = Carbon::today();
        $curStart = $today->copy()->subDays(6)->toDateString();
        $curEnd = $today->toDateString();
        $prevStart = $today->copy()->subDays(13)->toDateString();
        $prevEnd = $today->copy()->subDays(7)->toDateString();

        $curReports = DailyReport::where('department', 'reception')
            ->whereBetween('report_date', [$curStart, $curEnd])
            ->get(['form_data', 'report_date']);
        $prevReports = DailyReport::where('department', 'reception')
            ->whereBetween('report_date', [$prevStart, $prevEnd])
            ->get(['form_data', 'report_date']);

        $countIssues = function ($reports): array {
            $counts = [];
            foreach ($reports as $rep) {
                $issues = $rep->form_data['section_c']['bottlenecks'] ?? [];
                if (is_array($issues)) {
                    foreach (array_unique(array_filter(array_map('strval', $issues))) as $issue) {
                        $trimmed = trim($issue);
                        if ($trimmed !== '') {
                            $counts[$trimmed] = ($counts[$trimmed] ?? 0) + 1;
                        }
                    }
                }
            }

            return $counts;
        };

        $curCounts = $countIssues($curReports);
        $prevCounts = $countIssues($prevReports);
        $allIssues = array_unique(array_merge(array_keys($curCounts), array_keys($prevCounts)));

        $trends = [];
        foreach ($allIssues as $issue) {
            $cur = $curCounts[$issue] ?? 0;
            $prev = $prevCounts[$issue] ?? 0;
            if ($cur === 0) {
                continue;
            }
            $delta = $cur - $prev;
            $trend = $delta > 0 ? 'increasing' : ($delta < 0 ? 'decreasing' : 'stable');
            $trends[] = [
                'issue' => $issue,
                'current_count' => $cur,
                'previous_count' => $prev,
                'delta' => $delta,
                'trend' => $trend,
                'is_recurring' => $cur >= 2 || $trend === 'increasing',
            ];
        }

        usort($trends, fn (array $a, array $b): int => [$b['is_recurring'], $b['current_count'], $b['delta']] <=> [$a['is_recurring'], $a['current_count'], $a['delta']]);

        $context['bottleneckTrends'] = $trends;

        return $context;
    }

    /**
     * Automatically persist newly added Inpatient (IPD) NIL items and their units for quick reuse.
     *
     * @param  array<string, mixed>  $formData
     */
    private function syncInpatientNilOptions(array $formData): void
    {
        $items = $formData['section_d_nil_items']['items'] ?? [];
        if (! is_array($items) || empty($items)) {
            return;
        }

        $entries = [];
        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['item'] ?? ($row['item_name'] ?? '')));
            $unit = trim((string) ($row['unit'] ?? ''));
            if ($name !== '' && $unit !== '') {
                $entries[] = ['item' => $name, 'unit' => $unit];
            }
        }

        if (! empty($entries)) {
            $this->upsertInpatientNilCatalogEntries($entries);
        }
    }

    /**
     * Upsert {item, unit} pairs into IPD dropdown_options['nil_items_catalog'] preserving order and updating unit.
     *
     * @param  array<int, array{item: string, unit: string}>  $entries
     * @return array<int, array{item: string, unit: string}>
     */
    private function upsertInpatientNilCatalogEntries(array $entries): array
    {
        $departmentForm = DepartmentForm::forSlug('inpatient');
        if (! $departmentForm) {
            return [];
        }

        $options = $departmentForm->dropdown_options ?? [];
        $catalog = is_array($options['nil_items_catalog'] ?? null)
            ? array_values(array_filter($options['nil_items_catalog'], fn ($e): bool => is_array($e) && ! empty($e['item'])))
            : [];

        $changed = false;
        foreach ($entries as $entry) {
            $cleanItem = Str::ucfirst(trim(preg_replace('/\s+/', ' ', (string) ($entry['item'] ?? '')) ?? ''));
            $cleanUnit = trim(preg_replace('/\s+/', ' ', (string) ($entry['unit'] ?? '')) ?? '');
            if ($cleanItem === '' || $cleanUnit === '') {
                continue;
            }

            $lower = mb_strtolower($cleanItem);
            $foundIdx = null;
            foreach ($catalog as $idx => $existingRow) {
                if (mb_strtolower(trim((string) ($existingRow['item'] ?? ''))) === $lower) {
                    $foundIdx = $idx;
                    break;
                }
            }

            if ($foundIdx !== null) {
                if (($catalog[$foundIdx]['unit'] ?? '') !== $cleanUnit) {
                    $catalog[$foundIdx]['unit'] = $cleanUnit;
                    $changed = true;
                }
            } else {
                $catalog[] = [
                    'item' => $cleanItem,
                    'unit' => $cleanUnit,
                ];
                $changed = true;
            }
        }

        if ($changed) {
            $options['nil_items_catalog'] = $catalog;
            $departmentForm->update(['dropdown_options' => $options]);
        }

        return $catalog;
    }

    /**
     * Automatically persist any newly added pharmacy inventory items from a report submission.
     *
     * @param  array<string, mixed>  $formData
     */
    private function syncPharmacyInventoryOptions(array $formData): void
    {
        $inventory = $formData['section_e_inventory'] ?? [];
        if (! is_array($inventory)) {
            return;
        }

        if (! empty($inventory['out_of_stock_drugs']) && is_array($inventory['out_of_stock_drugs'])) {
            $this->mergeDepartmentDropdownOptions('pharmacy', 'stockout_drugs', $inventory['out_of_stock_drugs']);
        }

        if (! empty($inventory['near_expiry_drugs']) && is_array($inventory['near_expiry_drugs'])) {
            $this->mergeDepartmentDropdownOptions('pharmacy', 'near_expiry_drugs', $inventory['near_expiry_drugs']);
        }
    }

    /**
     * Automatically persist newly used lab inventory items, brands, categories, and suppliers.
     *
     * @param  array<string, mixed>  $formData
     */
    private function syncLabInventoryOptions(array $formData, ?DailyReport $report = null): void
    {
        $nilItems = $formData['section_d_nil_items']['items'] ?? [];
        if (is_array($nilItems) && ! empty($nilItems)) {
            app(LabInventoryCheckupService::class)->syncFromNilItems($nilItems, $report, Auth::id());
        }

        $received = $formData['section_g_inventory_supplies']['received_items'] ?? [];
        if (! is_array($received) || empty($received)) {
            return;
        }

        $items = [];
        $brands = [];
        $categories = [];
        $suppliers = [];

        foreach ($received as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (! empty($row['item_name']) && is_string($row['item_name'])) {
                $items[] = $row['item_name'];
            }
            if (! empty($row['brand']) && is_string($row['brand'])) {
                $brands[] = $row['brand'];
            }
            if (! empty($row['category']) && is_string($row['category'])) {
                $categories[] = $row['category'];
            }
            if (! empty($row['supplier_name']) && is_string($row['supplier_name'])) {
                $suppliers[] = $row['supplier_name'];
            }
        }

        $labForm = DepartmentForm::forSlug('laboratory');
        $existingOpts = $labForm?->dropdown_options ?? [];

        if (! empty($items)) {
            $this->mergeDepartmentDropdownOptions('laboratory', 'inventory_items', $items);
        }
        if (! empty($brands)) {
            $brandValues = empty($existingOpts['brands'])
                ? array_merge(LabInventoryCatalogService::DEFAULT_BRANDS, $brands)
                : $brands;
            $this->mergeDepartmentDropdownOptions('laboratory', 'brands', $brandValues);
        }
        if (! empty($categories)) {
            $catValues = empty($existingOpts['inventory_categories'])
                ? array_merge(LabInventoryCatalogService::DEFAULT_CATEGORIES, $categories)
                : $categories;
            $this->mergeDepartmentDropdownOptions('laboratory', 'inventory_categories', $catValues);
        }
        if (! empty($suppliers)) {
            $supValues = empty($existingOpts['suppliers'])
                ? array_merge(LabInventoryCatalogService::DEFAULT_SUPPLIERS, $suppliers)
                : $suppliers;
            $this->mergeDepartmentDropdownOptions('laboratory', 'suppliers', $supValues);
        }

        app(LabInventoryCheckupService::class)->syncFromReceivedSupplies($received, Auth::id());
    }

    /**
     * Automatically persist custom Lab Operations statuses, actions required, delay reasons, instruments, and error issues.
     *
     * @param  array<string, mixed>  $formData
     */
    private function syncLabOperationsOptions(array $formData): void
    {
        $ops = $formData['section_e_lab_operations'] ?? [];
        if (! is_array($ops) || empty($ops)) {
            return;
        }

        $labForm = DepartmentForm::forSlug('laboratory');
        $existingOpts = $labForm?->dropdown_options ?? [];

        $lists = [
            'delay_reasons' => LabInventoryCatalogService::DEFAULT_DELAY_REASONS,
            'incomplete_statuses' => LabInventoryCatalogService::DEFAULT_INCOMPLETE_STATUSES,
            'action_required_options' => LabInventoryCatalogService::DEFAULT_ACTION_REQUIRED_OPTIONS,
            'analyzers' => LabInventoryCatalogService::DEFAULT_ANALYZERS,
            'equipment_issues' => LabInventoryCatalogService::DEFAULT_EQUIPMENT_ISSUES,
            'equipment_actions' => LabInventoryCatalogService::DEFAULT_EQUIPMENT_ACTIONS,
        ];

        $collected = array_fill_keys(array_keys($lists), []);

        foreach ($ops['incomplete_tests'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (! empty($row['reason']) && is_string($row['reason'])) {
                $collected['delay_reasons'][] = $row['reason'];
            }
            if (! empty($row['status']) && is_string($row['status'])) {
                $collected['incomplete_statuses'][] = $row['status'];
            }
            if (! empty($row['action_required']) && is_string($row['action_required'])) {
                $collected['action_required_options'][] = $row['action_required'];
            }
        }

        foreach ($ops['equipment_troubleshooting'] ?? [] as $eq) {
            if (! is_array($eq)) {
                continue;
            }
            if (! empty($eq['equipment_name']) && is_string($eq['equipment_name'])) {
                $collected['analyzers'][] = $eq['equipment_name'];
            }
            if (! empty($eq['issue_description']) && is_string($eq['issue_description'])) {
                $collected['equipment_issues'][] = $eq['issue_description'];
            }
            if (! empty($eq['troubleshooting_action']) && is_string($eq['troubleshooting_action'])) {
                $collected['equipment_actions'][] = $eq['troubleshooting_action'];
            }
        }

        foreach ($lists as $key => $defaults) {
            if (! empty($collected[$key])) {
                $values = empty($existingOpts[$key])
                    ? array_merge($defaults, $collected[$key])
                    : $collected[$key];
                $this->mergeDepartmentDropdownOptions('laboratory', $key, $values);
            }
        }
    }

    /**
     * Merge new values into a DepartmentForm dropdown_options list without case-insensitive duplicates.
     *
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function mergeDepartmentDropdownOptions(string $slug, string $type, array $values): array
    {
        $departmentForm = DepartmentForm::forSlug($slug);
        if (! $departmentForm) {
            return [];
        }

        $options = $departmentForm->dropdown_options ?? [];
        $existing = is_array($options[$type] ?? null) ? array_values($options[$type]) : [];
        $seenLower = array_map(fn (string $item): string => mb_strtolower(trim($item)), $existing);
        $changed = false;

        foreach ($values as $raw) {
            if (! is_string($raw)) {
                continue;
            }
            $clean = Str::ucfirst(trim(preg_replace('/\s+/', ' ', $raw) ?? ''));
            if ($clean === '') {
                continue;
            }
            $lower = mb_strtolower($clean);
            if (! in_array($lower, $seenLower, true)) {
                $existing[] = $clean;
                $seenLower[] = $lower;
                $changed = true;
            }
        }

        if ($changed) {
            $options[$type] = $existing;
            $departmentForm->update(['dropdown_options' => $options]);
        }

        return $existing;
    }

    /**
     * Build the catalog, configurable lists, and historical autofill data for Laboratory Inventory (Section G).
     *
     * @return array{
     *     catalog: array<int, array<string, mixed>>,
     *     categories: array<int, string>,
     *     brands: array<int, string>,
     *     suppliers: array<int, string>,
     *     lastByItem: array<string, array<string, mixed>>,
     *     supplierLastRep: array<string, string>,
     *     recentReps: array<int, string>,
     *     recentInvoices: array<int, string>
     * }
     */
    private function buildLabInventoryContext(?DepartmentForm $labForm): array
    {
        $data = LabInventoryCatalogService::getContext($labForm);
        $recentReports = DailyReport::where('department', 'laboratory')
            ->orderByDesc('report_date')
            ->orderByDesc('id')
            ->limit(60)
            ->get(['form_data', 'report_date', 'id']);

        $lastByItem = [];
        $supplierLastRep = [];
        $recentReps = [];
        $seenRepsLower = [];
        $recentInvoices = [];
        $seenInvoicesUpper = [];

        $catalogNamesLower = array_map(
            fn (array $entry): string => mb_strtolower((string) ($entry['item_name'] ?? '')),
            $data['catalog']
        );

        foreach ($recentReports as $pastReport) {
            $received = $pastReport->form_data['section_g_inventory_supplies']['received_items'] ?? [];
            if (! is_array($received) || empty($received)) {
                continue;
            }

            foreach (array_reverse($received) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $itemName = trim((string) ($row['item_name'] ?? ''));
                $supplierName = trim((string) ($row['supplier_name'] ?? ''));
                $repName = trim(preg_replace('/\s+/', ' ', (string) ($row['supplier_representative'] ?? '')) ?? '');
                $invoiceRef = mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($row['invoice_po_ref'] ?? '')) ?? ''));

                if ($repName !== '') {
                    $repLower = mb_strtolower($repName);
                    if (! in_array($repLower, $seenRepsLower, true) && count($recentReps) < 40) {
                        $recentReps[] = $repName;
                        $seenRepsLower[] = $repLower;
                    }
                    if ($supplierName !== '') {
                        $supKey = mb_strtolower($supplierName);
                        if (! isset($supplierLastRep[$supKey])) {
                            $supplierLastRep[$supKey] = $repName;
                        }
                    }
                }

                if ($invoiceRef !== '') {
                    if (! in_array($invoiceRef, $seenInvoicesUpper, true) && count($recentInvoices) < 40) {
                        $recentInvoices[] = $invoiceRef;
                        $seenInvoicesUpper[] = $invoiceRef;
                    }
                }

                if ($itemName !== '') {
                    $itemKey = mb_strtolower($itemName);
                    $resolvedCategory = trim((string) ($row['category'] ?? ''));
                    if ($resolvedCategory === '') {
                        $resolvedCategory = LabInventoryCatalogService::inferCategory($itemName);
                    }

                    if (! isset($lastByItem[$itemKey])) {
                        $lastByItem[$itemKey] = [
                            'item_name' => $itemName,
                            'category' => $resolvedCategory,
                            'brand' => trim((string) ($row['brand'] ?? '')),
                            'quantity' => (float) ($row['quantity'] ?? 1) ?: 1,
                            'unit' => trim((string) ($row['unit'] ?? 'Kit')) ?: 'Kit',
                            'storage_condition' => trim((string) ($row['storage_condition'] ?? '')) ?: 'Cold Chain (2°C - 8°C)',
                            'package_condition' => trim((string) ($row['package_condition'] ?? '')) ?: 'Intact & Cold Chain Maintained',
                            'supplier_name' => $supplierName,
                            'supplier_representative' => $repName,
                            'acceptance_status' => trim((string) ($row['acceptance_status'] ?? '')) ?: 'Accepted & Stocked',
                        ];
                    }

                    if (! in_array($itemKey, $catalogNamesLower, true)) {
                        $catalogNamesLower[] = $itemKey;
                        $data['catalog'][] = [
                            'item_name' => $itemName,
                            'category' => $resolvedCategory,
                            'default_brand' => trim((string) ($row['brand'] ?? '')) ?: ($data['brands'][0] ?? 'Mindray'),
                            'default_unit' => trim((string) ($row['unit'] ?? 'Kit')) ?: 'Kit',
                            'default_storage' => trim((string) ($row['storage_condition'] ?? '')) ?: 'Cold Chain (2°C - 8°C)',
                            'related_tests' => ['Previously Ordered'],
                        ];
                    }
                }
            }
        }

        return [
            'catalog' => $data['catalog'],
            'categories' => $data['categories'],
            'brands' => $data['brands'],
            'suppliers' => $data['suppliers'],
            'lastByItem' => $lastByItem,
            'supplierLastRep' => $supplierLastRep,
            'recentReps' => $recentReps,
            'recentInvoices' => $recentInvoices,
        ];
    }

    /**
     * Quick metric extraction for indexing.
     */
    private function extractSummaryMetrics(string $department, array $data): array
    {
        return match ($department) {
            'pharmacy' => [
                'total_served_rx' => $data['section_a']['total_served_rx'] ?? 0,
                'total_unserved_patients' => $data['section_a']['total_unserved_patients'] ?? 0,
                'fill_rate' => (($data['section_a']['total_served_rx'] ?? 0) + ($data['section_a']['total_unserved_patients'] ?? 0)) > 0
                    ? round((($data['section_a']['total_served_rx'] ?? 0) / (($data['section_a']['total_served_rx'] ?? 0) + ($data['section_a']['total_unserved_patients'] ?? 0))) * 100, 1)
                    : 0,
            ],
            'emergency' => [
                'total_er_cases' => $data['section_a']['total_er_cases'] ?? 0,
                'admitted_to_ipd' => $data['section_a']['disposition_admitted_ipd'] ?? 0,
            ],
            'inpatient' => [
                'current_admissions' => $data['section_a_census']['current_admissions_f'] ?? 0,
                'discharged' => $data['section_a_census']['total_discharged_c'] ?? 0,
                'deliveries_total' => ($data['section_c_maternity']['nvd_normal_delivery'] ?? 0) + ($data['section_c_maternity']['c_section_delivery'] ?? 0),
                'ot_surgeries_total' => ($data['section_c_maternity']['c_section_delivery'] ?? 0)
                    + ($data['section_c_maternity']['general_surgery'] ?? 0)
                    + ($data['section_c_maternity']['ophthalmology_surgery'] ?? 0)
                    + ($data['section_c_maternity']['orthopedic_surgery'] ?? 0)
                    + ($data['section_c_maternity']['gynecology_operation'] ?? 0),
                'live_births_total' => ($data['section_c_maternity']['newborn_male'] ?? ($data['section_c_maternity']['live_births_male'] ?? 0))
                    + ($data['section_c_maternity']['newborn_female'] ?? ($data['section_c_maternity']['live_births_female'] ?? 0)),
                'nicu_admissions' => $data['section_c_maternity']['nicu_admissions'] ?? ($data['section_c_maternity']['neonatal_icu_admissions'] ?? 0),
                'total_ot_and_maternity' => ($data['section_c_maternity']['nvd_normal_delivery'] ?? 0)
                    + ($data['section_c_maternity']['c_section_delivery'] ?? 0)
                    + ($data['section_c_maternity']['nicu_admissions'] ?? ($data['section_c_maternity']['neonatal_icu_admissions'] ?? 0))
                    + ($data['section_c_maternity']['newborn_male'] ?? ($data['section_c_maternity']['live_births_male'] ?? 0))
                    + ($data['section_c_maternity']['newborn_female'] ?? ($data['section_c_maternity']['live_births_female'] ?? 0))
                    + ($data['section_c_maternity']['general_surgery'] ?? 0)
                    + ($data['section_c_maternity']['ophthalmology_surgery'] ?? 0)
                    + ($data['section_c_maternity']['orthopedic_surgery'] ?? 0)
                    + ($data['section_c_maternity']['gynecology_operation'] ?? 0),
                'nil_items_count' => count($data['section_d_nil_items']['items'] ?? []),
            ],
            'laboratory' => [
                'total_patients' => $data['section_a_volume']['total_patients'] ?? 0,
                'total_tests' => $data['section_a_volume']['total_tests'] ?? 0,
                'incomplete_tests_count' => count($data['section_e_lab_operations']['incomplete_tests'] ?? []),
                'equipment_issues_count' => count($data['section_e_lab_operations']['equipment_troubleshooting'] ?? []),
                'calibrated_tests_count' => count($data['section_f_quality_control']['calibrations'] ?? []),
                'supplies_received_count' => count($data['section_g_inventory_supplies']['received_items'] ?? []),
                'ordered_tests_count' => count(array_filter($data['section_c_benches_and_quality']['tests'] ?? [], fn ($t) => ($t['count'] ?? 0) > 0)),
            ],
            'reception' => [
                'total_footfall' => $data['section_a']['total_footfall'] ?? 0,
                'new_opd_registrations' => $data['section_a']['new_opd_registrations'] ?? 0,
                'outside_walkins' => $data['section_a']['outside_walkins'] ?? ($data['section_a']['direct_lab_pharmacy_walkins'] ?? 0),
                'total_consultations' => collect($data['section_b_doctors'] ?? [])->sum(fn ($d): int => (int) ($d['completed'] ?? max(0, ($d['booked'] ?? 0) - ($d['noshow'] ?? 0)))),
                'total_noshows' => collect($data['section_b_doctors'] ?? [])->sum(fn ($d): int => (int) ($d['noshow'] ?? 0)),
                'bottlenecks_count' => count($data['section_c']['bottlenecks'] ?? []),
                'total_refunds' => collect($data['section_c']['refunds'] ?? [])->sum(fn ($r): int => (int) ($r['count'] ?? 0)),
            ],
            default => [],
        };
    }

    /**
     * Ensure all Inpatient patient counts are >= 0, Current Admissions (7:30 AM Shift Handover) never drops below 0,
     * and all 4 Audit Source & Cross-Check confirmations are checked before submitting an official report.
     *
     * @param  array<string, mixed>  $formData
     *
     * @throws ValidationException
     */
    private function validateInpatientCensusNonNegative(array $formData, bool $isSubmitting = false): void
    {
        $census = is_array($formData['section_a_census'] ?? null) ? $formData['section_a_census'] : [];
        $maternity = is_array($formData['section_c_maternity'] ?? null) ? $formData['section_c_maternity'] : [];
        $errors = [];

        $censusLabels = [
            'previous_admissions_a' => 'Previous Admissions [A]',
            'newly_admitted_from_er' => 'Newly Admitted from ER',
            'newly_admitted_from_opd' => 'Newly Admitted from OPD',
            'newly_admitted_b' => 'Total Newly Admitted [B]',
            'discharged_recovered_c1' => 'Discharged Recovered [C1]',
            'discharged_dama_c2' => 'Discharged DAMA [C2]',
            'total_discharged_c' => 'Total Discharged [C]',
            'referred_out_d' => 'Referred Out [D]',
            'deaths_today_e' => 'Deaths Today [E]',
            'current_admissions_f' => 'Current Admissions (7:30 AM Shift Handover) [F]',
            'total_patient_bed_days' => 'Total Patient Bed-Days',
        ];

        foreach ($censusLabels as $key => $label) {
            if (array_key_exists($key, $census) && is_numeric($census[$key]) && (int) $census[$key] < 0) {
                $errors["form_data.section_a_census.{$key}"] = "{$label} cannot be less than 0.";
            }
        }

        foreach ($maternity as $key => $value) {
            if (is_numeric($value) && (int) $value < 0) {
                $errors["form_data.section_c_maternity.{$key}"] = 'Maternity & OT patient counts cannot be less than 0.';
            }
        }

        $a = (int) ($census['previous_admissions_a'] ?? 0);
        $b = isset($census['newly_admitted_b'])
            ? (int) $census['newly_admitted_b']
            : ((int) ($census['newly_admitted_from_er'] ?? 0) + (int) ($census['newly_admitted_from_opd'] ?? 0));
        $c = isset($census['total_discharged_c'])
            ? (int) $census['total_discharged_c']
            : ((int) ($census['discharged_recovered_c1'] ?? 0) + (int) ($census['discharged_dama_c2'] ?? 0));
        $d = (int) ($census['referred_out_d'] ?? 0);
        $e = (int) ($census['deaths_today_e'] ?? 0);
        $computedF = $a + $b - $c - $d - $e;
        $submittedF = isset($census['current_admissions_f']) ? (int) $census['current_admissions_f'] : $computedF;

        if ($computedF < 0 || $submittedF < 0) {
            $errors['form_data.section_a_census.current_admissions_f'] = "Current Admissions (7:30 AM Shift Handover) cannot be less than 0 (calculated: {$computedF}).";
        }

        $nvdCount = (int) ($maternity['nvd_normal_delivery'] ?? 0);
        $csCount = (int) ($maternity['c_section_delivery'] ?? 0);
        $deliveriesTotal = $nvdCount + $csCount;
        $nbMaleCount = (int) ($maternity['newborn_male'] ?? ($maternity['live_births_male'] ?? 0));
        $nbFemaleCount = (int) ($maternity['newborn_female'] ?? ($maternity['live_births_female'] ?? 0));
        $newbornTotal = $nbMaleCount + $nbFemaleCount;

        if ($newbornTotal !== $deliveriesTotal) {
            $msg = "Newborn Male + Newborn Female ({$newbornTotal}) must strictly equal Total Deliveries (NVD + C-Section = {$deliveriesTotal}).";
            $errors['form_data.section_c_maternity.newborn_male'] = $msg;
            $errors['form_data.section_c_maternity.newborn_female'] = $msg;
        }

        if ($isSubmitting) {
            $auditChecks = is_array($census['audit_checks'] ?? null) ? $census['audit_checks'] : [];
            $requiredAuditChecks = [
                'previous_handover_verified' => "Verified from yesterday's 7:30 AM handover register [A]",
                'admissions_slips_crosschecked' => 'Cross-checked against Emergency & OPD admission slips [+B]',
                'discharge_summaries_signed' => 'Physician discharge summaries signed & verified [-C]',
                'mortality_certificates_logged' => 'Clinical death certificates completed & logged [-E]',
            ];

            $missingLabels = [];
            foreach ($requiredAuditChecks as $checkKey => $checkLabel) {
                if (! filter_var($auditChecks[$checkKey] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $errors["form_data.section_a_census.audit_checks.{$checkKey}"] = "Please confirm: {$checkLabel}.";
                    $missingLabels[] = $checkLabel;
                }
            }

            if ($missingLabels !== []) {
                $errors['form_data.section_a_census.audit_checks'] = 'All 4 Audit Source & Cross-Check confirmation boxes must be checked before submitting the Inpatient report.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
