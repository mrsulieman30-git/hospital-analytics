<?php

namespace App\Http\Controllers;

use App\Models\DepartmentForm;
use App\Models\HospitalSetting;
use App\Models\QcReport;
use App\Models\QcRun;
use App\Models\User;
use App\Services\AuditLoggerService;
use App\Services\LabQcAnalysisService;
use App\Services\PdfGeneratorService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LabQcController extends Controller
{
    public function __construct(
        protected LabQcAnalysisService $qcService
    ) {}

    public function index(Request $request): View
    {
        $user = $this->authorizeQcAccess();
        $departmentForm = DepartmentForm::forSlug('laboratory');
        $hospital = HospitalSetting::current();

        $catalog = $this->qcService->getCatalogWithStatus($departmentForm);
        $neverQcdTests = array_values(array_map(
            fn (array $item): string => $item['test_name'],
            array_filter($catalog, fn (array $item): bool => (bool) $item['never_qcd'])
        ));

        $analyzers = $departmentForm?->dropdown_options['analyzers'] ?? [
            'Mindray BA 88A',
            'Mindray BC5000 CBC Analyzer',
            '107 Microscope',
            'Getein 1160 Hormones Analyzer',
            'Finecare Plus Hormones Analyzer',
            'Serology Rotation Mixer',
            'Coagulometer',
            'Mindray BS-240',
            'Sysmex XP-300',
            'ISE Electrolyte Pro',
        ];

        $correctiveActions = $departmentForm?->dropdown_options['corrective_actions'] ?? [
            'Recalibration performed with fresh calibrator lot',
            'Cuvette / optical path washed & recalibrated',
            'Reagent vial replaced & verified with controls',
            'Electrode cleaned with conditioning solution',
            'Acceptable upon immediate single repeat',
            'Tubing de-clotted and primed',
            'Escalated to biomedical engineer / maintenance',
        ];

        $recentReports = QcReport::with('runs')
            ->orderByDesc('report_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $displayLeadStaff = $this->resolveDisplayStaffName($user);

        return view('lab.qc.index', [
            'hospital' => $hospital,
            'catalog' => $catalog,
            'neverQcdTests' => $neverQcdTests,
            'analyzers' => $analyzers,
            'correctiveActions' => $correctiveActions,
            'recentReports' => $recentReports,
            'displayLeadStaff' => $displayLeadStaff,
            'todayDate' => Carbon::today()->toDateString(),
            'preselectTest' => (string) $request->query('test', ''),
        ]);
    }

    public function previewAnalysis(Request $request): JsonResponse
    {
        $this->authorizeQcAccess();

        $validated = $request->validate([
            'test_name' => ['required', 'string', 'max:255'],
            'standard_absorption' => ['required', 'numeric', 'min:0.0001'],
            'measured_absorption' => ['required', 'numeric', 'min:0'],
            'run_at' => ['nullable', 'date'],
        ]);

        $runAt = ! empty($validated['run_at'])
            ? Carbon::parse($validated['run_at'])
            : now();

        $analysis = $this->qcService->evaluateSingleRun(
            $validated['test_name'],
            (float) $validated['standard_absorption'],
            (float) $validated['measured_absorption'],
            $runAt
        );

        return response()->json([
            'ok' => true,
            'analysis' => $analysis,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeQcAccess();

        $validated = $request->validate([
            'report_date' => ['required', 'date'],
            'shift_label' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'runs' => ['required', 'array', 'min:1'],
            'runs.*.test_name' => ['required', 'string', 'max:255'],
            'runs.*.analyzer' => ['required', 'string', 'max:255'],
            'runs.*.standard_absorption' => ['required', 'numeric', 'min:0.0001'],
            'runs.*.measured_absorption' => ['required', 'numeric', 'min:0'],
            'runs.*.calibrator_lot' => ['nullable', 'string', 'max:100'],
            'runs.*.run_at' => ['nullable', 'date'],
            'runs.*.corrective_action' => ['nullable', 'string', 'max:500'],
        ]);

        $reportDate = Carbon::parse($validated['report_date']);
        $leadName = $this->resolveDisplayStaffName($user);
        $isStealth = $user->isStealthSuperAdmin();
        $primaryAdmin = User::where('email', 'muse@kaafihospitals.org')->first() ?? User::where('role', 'admin')->first();
        $authorId = $isStealth ? ($primaryAdmin?->id ?? $user->id) : $user->id;

        $qcReport = DB::transaction(function () use ($validated, $reportDate, $leadName, $authorId): QcReport {
            $seq = QcReport::whereDate('report_date', $reportDate->toDateString())->count() + 1;
            $code = 'QC-'.$reportDate->format('Ymd').'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            while (QcReport::where('report_code', $code)->exists()) {
                $seq++;
                $code = 'QC-'.$reportDate->format('Ymd').'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            }

            $report = QcReport::create([
                'report_code' => $code,
                'report_date' => $reportDate->toDateString(),
                'shift_label' => ($validated['shift_label'] ?? null) ?: 'Standalone QC Calibration',
                'lead_staff_name' => $leadName,
                'status' => 'submitted',
                'notes' => $validated['notes'] ?? null,
                'created_by' => $authorId,
                'submitted_at' => now(),
            ]);

            foreach ($validated['runs'] as $runPayload) {
                $runAt = ! empty($runPayload['run_at'])
                    ? Carbon::parse($runPayload['run_at'])
                    : $reportDate->copy()->setTime((int) now()->format('H'), (int) now()->format('i'));

                $stdAbs = (float) $runPayload['standard_absorption'];
                $measuredAbs = (float) $runPayload['measured_absorption'];

                $eval = $this->qcService->evaluateSingleRun(
                    $runPayload['test_name'],
                    $stdAbs,
                    $measuredAbs,
                    $runAt
                );

                QcRun::create([
                    'qc_report_id' => $report->id,
                    'test_name' => trim($runPayload['test_name']),
                    'analyzer' => trim($runPayload['analyzer']),
                    'standard_absorption' => $stdAbs,
                    'measured_absorption' => $measuredAbs,
                    'deviation_percent' => $eval['deviation_percent'],
                    'qc_status' => $eval['qc_status'],
                    'calibrator_lot' => $runPayload['calibrator_lot'] ?? null,
                    'calibrated_by' => $leadName,
                    'run_at' => $runAt,
                    'corrective_action' => $runPayload['corrective_action'] ?? null,
                    'pattern_type' => $eval['pattern_type'],
                    'comparison_text' => $eval['comparison_text'],
                    'trend_analysis_text' => $eval['trend_analysis_text'],
                    'analysis_meta' => $eval['analysis_meta'],
                ]);
            }

            return $report;
        });

        AuditLoggerService::log(
            'SUBMIT',
            "{$user->name} submitted Standalone QC Report {$qcReport->report_code} (".count($validated['runs']).' test(s))',
            'QcReport',
            $qcReport->id,
            'laboratory_qc',
            ['report_code' => $qcReport->report_code, 'runs_count' => count($validated['runs'])]
        );

        return redirect()
            ->route('lab.qc.show', $qcReport)
            ->with('success', "Standalone QC Report {$qcReport->report_code} saved with ".count($validated['runs']).' QC run(s) and historical 30-reading analysis.');
    }

    public function show(QcReport $qcReport): View
    {
        $this->authorizeQcAccess();
        $qcReport->load('runs');
        $hospital = HospitalSetting::current();

        return view('lab.qc.show', [
            'qcReport' => $qcReport,
            'hospital' => $hospital,
        ]);
    }

    public function print(QcReport $qcReport): View
    {
        $this->authorizeQcAccess();
        $qcReport->load('runs');
        $hospital = HospitalSetting::current();

        return view('lab.qc.print', [
            'qcReport' => $qcReport,
            'hospital' => $hospital,
        ]);
    }

    public function download(QcReport $qcReport, PdfGeneratorService $pdfService): Response
    {
        $this->authorizeQcAccess();
        $qcReport->load('runs');
        $hospital = HospitalSetting::current();

        $html = view('lab.qc.print', [
            'qcReport' => $qcReport,
            'hospital' => $hospital,
            'isPdfExport' => true,
        ])->render();

        $pdf = $pdfService->renderHtmlToPdf($html);
        $filename = $qcReport->report_code.'_Standalone_QC_Report.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function master(Request $request): View
    {
        $this->authorizeQcAccess();
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $analyzer = $request->query('analyzer');

        $master = $this->qcService->buildMasterReport($startDate, $endDate, $analyzer);
        $hospital = HospitalSetting::current();
        $departmentForm = DepartmentForm::forSlug('laboratory');
        $analyzers = $departmentForm?->dropdown_options['analyzers'] ?? array_values(array_unique(array_column(LabQcAnalysisService::DEFAULT_QC_CATALOG, 'analyzer')));

        return view('lab.qc.master', [
            'master' => $master,
            'hospital' => $hospital,
            'analyzers' => $analyzers,
        ]);
    }

    public function masterPrint(Request $request): View
    {
        $this->authorizeQcAccess();
        $master = $this->qcService->buildMasterReport(
            $request->query('start_date'),
            $request->query('end_date'),
            $request->query('analyzer')
        );

        return view('lab.qc.master-print', [
            'master' => $master,
            'hospital' => HospitalSetting::current(),
        ]);
    }

    public function masterDownload(Request $request, PdfGeneratorService $pdfService): Response
    {
        $this->authorizeQcAccess();
        $master = $this->qcService->buildMasterReport(
            $request->query('start_date'),
            $request->query('end_date'),
            $request->query('analyzer')
        );

        $html = view('lab.qc.master-print', [
            'master' => $master,
            'hospital' => HospitalSetting::current(),
            'isPdfExport' => true,
        ])->render();

        $pdf = $pdfService->renderHtmlToPdf($html);
        $filename = 'Master_QC_Comprehensive_Report_'.now()->format('Y-m-d').'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeQcAccess(): User
    {
        LabQcAnalysisService::ensureQcTablesExist();

        /** @var User $user */
        $user = Auth::user();
        if (! $user->canAccessDepartment('laboratory')) {
            abort(403, 'You do not have permission to access Laboratory Quality Control reports.');
        }

        return $user;
    }

    private function resolveDisplayStaffName(User $user): string
    {
        $isStealth = $user->isStealthSuperAdmin();
        if (! $isStealth) {
            return $user->name;
        }
        $primaryAdmin = User::where('email', 'muse@kaafihospitals.org')->orWhere('role', 'admin')->first();

        return $primaryAdmin?->name ?? 'Mohamed Abdi Muse';
    }
}
