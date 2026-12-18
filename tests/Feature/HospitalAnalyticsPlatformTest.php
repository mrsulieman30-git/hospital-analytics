<?php

namespace Tests\Feature;

use App\Models\DailyReport;
use App\Models\DepartmentForm;
use App\Models\HospitalSetting;
use App\Models\LabInventoryCheckup;
use App\Models\LabInventoryItem;
use App\Models\LabInventorySupplyOrder;
use App\Models\QcReport;
use App\Models\QcRun;
use App\Models\User;
use App\Services\AnalyticsKpiService;
use App\Services\CrossDepartmentAuditService;
use App\Services\CutoffComplianceService;
use App\Services\LabInventoryCatalogService;
use App\Services\LmsLabReportParserService;
use App\Services\PdfGeneratorService;
use App\Services\ReportEditHistoryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HospitalAnalyticsPlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_login_page_renders_successfully(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('Kaafi Hospitals');
    }

    public function test_quick_switch_rejects_guests(): void
    {
        $response = $this->post('/quick-switch', [
            'email' => 'superadmin@kaafi.org',
        ]);

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_quick_switch_rejects_non_super_admin_users(): void
    {
        $admin = User::where('email', 'muse@kaafihospitals.org')->first();

        $this->actingAs($admin)
            ->post('/quick-switch', ['email' => 'superadmin@kaafi.org'])
            ->assertForbidden();

        $this->assertSame($admin->id, auth()->id());
    }

    public function test_quick_switch_allows_authenticated_super_admin(): void
    {
        $superAdmin = User::where('email', 'superadmin@kaafi.org')->first();

        $response = $this->actingAs($superAdmin)->post('/quick-switch', [
            'email' => 'muse@kaafihospitals.org',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertSame('muse@kaafihospitals.org', auth()->user()->email);
    }

    public function test_seeder_does_not_use_hard_coded_passwords(): void
    {
        $source = file_get_contents(database_path('seeders/DatabaseSeeder.php'));

        $this->assertStringNotContainsString("Hash::make('", $source);
        $this->assertStringNotContainsString('Hash::make("', $source);
    }

    public function test_dashboard_loads_with_kpis_and_audit_engine(): void
    {
        $admin = User::where('email', 'muse@kaafihospitals.org')->first();
        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertStatus(200);
        $response->assertSee('Executive Analytics Center');
        $response->assertSee('4-Point Cross-Departmental Audit Engine');
        $response->assertSee('Pharmacy');
        $response->assertSee('Laboratory');
        $response->assertSee('Emergency (E.R)');
        $response->assertSee('Inpatient (IPD)');
        $response->assertSee('Reception');
    }

    public function test_restricted_department_user_dashboard_shows_only_department_workspace(): void
    {
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);
        $response = $this->actingAs($pharmacyUser)->get('/dashboard');

        $response->assertStatus(200);
        // Should see department workspace
        $response->assertSee('Pharmacy Department Operational Station');
        $response->assertSee('Station Operations & Quick Links', false);
        $response->assertSee('Recent Submissions History');

        // Should NOT see hospital-wide executive suite
        $response->assertDontSee('Executive Analytics Center');
        $response->assertDontSee('4-Point Cross-Departmental Audit Engine');
        $response->assertDontSee('Department Operational Stations');

        // Test Emergency User
        $erUser = User::factory()->create(['department' => 'emergency', 'role' => 'department_supervisor']);
        $erResponse = $this->actingAs($erUser)->get('/dashboard');

        $erResponse->assertStatus(200);
        $erResponse->assertSee('Emergency Department (E.R) Operational Station');
        $erResponse->assertSee('Total Emergency Cases');
        $erResponse->assertDontSee('Executive Analytics Center');
        $erResponse->assertDontSee('4-Point Cross-Departmental Audit Engine');
    }

    public function test_admin_report_show_view_renders_clean_organized_clinical_tables_without_code_blocks(): void
    {
        $admin = User::where('email', 'muse@kaafihospitals.org')->first();
        $report = DailyReport::where('department', 'pharmacy')->where('status', 'submitted')->first();
        if (! $report) {
            $report = DailyReport::create([
                'department' => 'pharmacy',
                'form_code' => 'ANL-PHM-01',
                'report_date' => now()->toDateString(),
                'shift' => 'Full Day',
                'lead_staff_name' => 'Ahmed Warsame',
                'status' => 'submitted',
                'created_by' => $admin->id,
                'submitted_by' => $admin->id,
                'form_data' => [
                    'section_a' => [
                        'total_served_rx' => 120,
                        'total_unserved_patients' => 10,
                        'internal_hospital_rx' => 90,
                        'external_walkin_rx' => 30,
                    ],
                    'section_b' => ['antibiotics_dispensed' => 45],
                ],
            ]);
        }

        $response = $this->actingAs($admin)->get("/reports/{$report->id}");

        $response->assertStatus(200);
        // Clean clinical presentation
        $response->assertSee('Pharmacy Daily Clinical Report');
        $response->assertSee('Section A — Prescription Volume &amp; Dispensing Throughput', false);
        $response->assertSee('Unserved Patients Breakdown');
        $response->assertSee('Financials &amp; Credit Ledger', false);
        $response->assertSee('Audit &amp; Approve', false);

        // Raw code block with "Audited Clinical Form Data" must be gone
        $response->assertDontSee('Audited Clinical Form Data');
        $response->assertDontSee('JSON Integrity Check: Passed');
    }

    public function test_department_form_editor_loads_with_dual_mode_support(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);

        // Default: Mode B (Guided Form) is disabled unless explicitly enabled per department in Admin Settings
        $response = $this->actingAs($pharmacyUser)->get('/reports/create?department=pharmacy');
        $response->assertStatus(200);
        $response->assertSee('ANL-PHM-01');
        $response->assertDontSee('Mode B: Guided Form');

        // Admin enables Mode B for Pharmacy in Hospital Settings
        $this->actingAs($admin)->put(route('settings.hospital.update'), [
            'hospital_name' => 'Kaafi Hospitals',
            'tagline' => 'Specialized Hospital & Clinical Analytics Center',
            'primary_color' => '#124E78',
            'secondary_color' => '#1E293B',
            'accent_color' => '#C81D25',
            'currency' => '$',
            'submission_deadline' => '08:30',
            'active_beds_capacity' => 60,
            'enable_mode_b' => [
                'pharmacy' => '1',
                'laboratory' => '0',
                'emergency' => '0',
                'inpatient' => '0',
                'reception' => '0',
            ],
        ])->assertRedirect();

        $enabledResponse = $this->actingAs($pharmacyUser)->get('/reports/create?department=pharmacy');
        $enabledResponse->assertStatus(200);
        $enabledResponse->assertSee('Mode A: Paper-Replica');
        $enabledResponse->assertSee('Mode B: Guided Form');
    }

    public function test_cross_department_audit_service_executes_4_checks(): void
    {
        $auditService = app(CrossDepartmentAuditService::class);
        $result = $auditService->runAuditForDate(now()->toDateString());

        $this->assertArrayHasKey('overall_status', $result);
        $this->assertArrayHasKey('checks', $result);
        $this->assertCount(4, $result['checks']);
    }

    public function test_cross_department_audit_handles_array_structured_nil_items_and_stockouts(): void
    {
        $admin = User::where('email', 'muse@kaafihospitals.org')->first();
        $date = '2026-12-01';

        DailyReport::create([
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $date,
            'submitted_by' => $admin->id,
            'status' => 'approved',
            'form_data' => [
                'section_d_nil_items' => [
                    'items' => [
                        [
                            'item_name' => 'CBC Diluent / Lyse Reagent',
                            'bench' => 'Hematology',
                            'reason' => 'Stockout at supplier',
                            'expected_restock' => '2026-11-01',
                        ],
                    ],
                ],
            ],
        ]);

        $auditService = app(CrossDepartmentAuditService::class);
        $result = $auditService->runAuditForDate($date);

        $this->assertArrayHasKey('checks', $result);
        $this->assertSame('passed', $result['checks']['check_4_stockout_persistence']['status']);
    }

    public function test_superadmin_secret_ai_endpoint_is_invisible_to_normal_admin(): void
    {
        $normalAdmin = User::where('email', 'muse@kaafihospitals.org')->first();
        $response = $this->actingAs($normalAdmin)->get('/superadmin/deepseek');

        // Stealth 404 to hide route existence from normal admins
        $response->assertStatus(404);
    }

    public function test_superadmin_secret_ai_endpoint_is_accessible_to_stealth_superadmin(): void
    {
        $superAdmin = User::where('email', 'superadmin@kaafi.org')->first();
        $response = $this->actingAs($superAdmin)->get('/superadmin/deepseek');

        $response->assertStatus(200);
        $response->assertSee('DeepSeek AI Executive Analyst');
    }

    public function test_department_supervisor_is_strictly_isolated_from_other_departments(): void
    {
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);

        // 1. Cannot open creation form for other departments
        $forbiddenCreate = $this->actingAs($pharmacyUser)->get('/reports/create?department=emergency');
        $forbiddenCreate->assertStatus(403);

        // 2. Cannot view or edit another department's existing report
        $erReport = DailyReport::where('department', 'emergency')->first();
        if ($erReport) {
            $forbiddenShow = $this->actingAs($pharmacyUser)->get(route('reports.show', $erReport));
            $forbiddenShow->assertStatus(403);

            $forbiddenEdit = $this->actingAs($pharmacyUser)->get(route('reports.edit', $erReport));
            $forbiddenEdit->assertStatus(403);

            $forbiddenPrint = $this->actingAs($pharmacyUser)->get(route('reports.print', $erReport));
            $forbiddenPrint->assertStatus(403);
        }

        // 3. Reports index only lists their own department's reports
        $reportsIndex = $this->actingAs($pharmacyUser)->get(route('reports.index'));
        $reportsIndex->assertStatus(200);
        $reportsIndex->assertSee('Pharmacy');
        $reportsIndex->assertDontSee('ANL-ERD-02');
    }

    public function test_duty_lead_is_selectable_and_only_lists_department_staff(): void
    {
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);
        User::factory()->create(['name' => 'Ahmed Warsame (PharmD Lead)', 'department' => 'pharmacy', 'role' => 'department_supervisor', 'is_active' => true]);
        User::factory()->create(['name' => 'Sahra Yusuf (Senior Dispensing Pharmacist)', 'department' => 'pharmacy', 'role' => 'data_entry', 'is_active' => true]);
        User::factory()->create(['name' => 'Dr. Hassan Ali (Emergency Clinical Lead)', 'department' => 'emergency', 'role' => 'department_supervisor', 'is_active' => true]);

        $response = $this->actingAs($pharmacyUser)->get('/reports/create?department=pharmacy');
        $response->assertStatus(200);

        // Department staff should be selectable
        $response->assertSee('Ahmed Warsame (PharmD Lead)');
        $response->assertSee('Sahra Yusuf (Senior Dispensing Pharmacist)');

        // Staff from other departments must NOT appear in this department's duty person list
        $response->assertDontSee('Dr. Hassan Ali (Emergency Clinical Lead)');
    }

    public function test_laboratory_form_loads_with_operations_qc_and_inventory_modules(): void
    {
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);
        $newDate = '2026-11-20';
        $response = $this->actingAs($labUser)->get("/reports/create?department=laboratory&date={$newDate}");

        $response->assertStatus(200);
        $response->assertSee('ANL-LAB-04');
        $response->assertSee('SECTION E — LAB OPERATIONS', false);
        $response->assertSee('Quality Control (Separate)', false);
        $response->assertSee('ANL-QC-01', false);
        $response->assertSee('SECTION G — LABORATORY INVENTORY', false);
        $response->assertSee('Open Standalone QC Register');

        // New day must be clean and empty (all counts zero, dynamic lists empty)
        $response->assertSee('opdPts: 0');
        $response->assertSee('opdTests: 0');
        $response->assertSee('partners: []');
        $response->assertSee('incompleteTests: []');
        $response->assertSee('receivedSupplies: []');

        // Verify ID conventions (P- for patient, RL- for sample, and floor sync helper)
        $response->assertSee('Patient ID (P#)');
        $response->assertSee('Sample ID (RL#)');
        $response->assertSee('= Use Pt ID');

        // Verify Calendar Navigation to existing day loads that day's saved numbers
        $editableReport = DailyReport::create([
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => '2026-11-10',
            'shift' => '24-Hour Daily Summary',
            'lead_staff_name' => $labUser->name,
            'status' => 'draft',
            'created_by' => $labUser->id,
            'form_data' => [
                'section_a_volume' => ['opd_patients' => 42, 'opd_tests' => 99, 'total_patients' => 42, 'total_tests' => 99],
                'section_e_lab_operations' => ['incomplete_tests' => []],
                'section_f_quality_control' => ['calibrations' => []],
                'section_g_inventory_supplies' => ['received_items' => []],
            ],
            'summary_metrics' => ['total_patients' => 42, 'total_tests' => 99],
        ]);

        $navResponse = $this->actingAs($labUser)->get('/reports/create?department=laboratory&date=2026-11-10');
        $navResponse->assertRedirect(route('reports.edit', $editableReport));

        $editResponse = $this->actingAs($labUser)->get(route('reports.edit', $editableReport));
        $editResponse->assertStatus(200);
        $editResponse->assertSee('opdPts: 42');
        $editResponse->assertSee('opdTests: 99');
        $editResponse->assertSee('Saved Draft');
    }

    public function test_laboratory_report_stores_and_indexes_operational_qc_and_inventory_data(): void
    {
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);
        $testDate = '2026-11-01';
        DailyReport::where('department', 'laboratory')->whereDate('report_date', $testDate)->delete();

        $payload = [
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $testDate,
            'shift' => '24-Hour Daily Summary',
            'lead_staff_name' => $labUser->name,
            'status' => 'submitted',
            'form_data' => [
                'section_a_volume' => [
                    'opd_patients' => 50,
                    'opd_tests' => 120,
                    'er_patients' => 15,
                    'er_tests' => 45,
                    'ipd_patients' => 20,
                    'ipd_tests' => 60,
                    'outside_walkin_pts' => 10,
                    'outside_partner_pts' => 15,
                    'outside_patients' => 25,
                    'outside_tests' => 55,
                    'total_patients' => 110,
                    'total_tests' => 280,
                    'tests_per_patient_ratio' => 2.55,
                ],
                'section_b_partners' => [
                    ['partner' => 'Al-Shifa Clinic', 'patients' => 8, 'tests' => 19],
                ],
                'section_c_benches_and_quality' => [
                    'hematology' => 90,
                    'biochemistry' => 80,
                    'serology_immunology' => 50,
                    'microbiology_parasitology' => 30,
                    'hormones_special' => 20,
                    'blood_bank' => 10,
                    'sample_rejections' => 2,
                    'delayed_tests_tat' => 3,
                    'critical_values_reported' => 4,
                ],
                'section_d_nil_items' => [
                    'items' => ['Electrolyte ISE Calibrant Pack'],
                ],
                'section_e_lab_operations' => [
                    'incomplete_tests' => [
                        [
                            'patient_id' => 'P-9901',
                            'sample_id' => 'RL-9901',
                            'patient_name' => 'Amina Nur',
                            'test_name' => 'Urine Culture & Sensitivity',
                            'bench' => 'Microbiology',
                            'reason' => 'Incubation in progress',
                            'status' => 'In Incubation',
                            'action_required' => 'Read sensitivity tomorrow',
                        ],
                    ],
                    'equipment_troubleshooting' => [
                        [
                            'equipment_name' => 'Mindray BS-240',
                            'issue_description' => 'Probe clot',
                            'troubleshooting_action' => 'De-clotted with wash solution',
                            'status' => 'Resolved & Online',
                            'engineer_notified' => 'No',
                        ],
                    ],
                    'shift_handover' => [
                        'shift_notes' => 'Handover to night shift completed smoothly.',
                        'incoming_staff' => 'Mohamed Omar',
                        'manager_notes' => 'Approved by Lab Director.',
                        'urgency_level' => 'routine',
                    ],
                ],
                'section_f_quality_control' => [
                    'calibrations' => [
                        [
                            'test_name' => 'Blood Glucose (Fasting / Random)',
                            'analyzer' => 'Mindray BS-240',
                            'standard_absorption' => 0.385,
                            'measured_absorption' => 0.383,
                            'calibrator_lot' => 'GLU-26-09',
                            'qc_status' => 'passed',
                            'calibrated_by' => $labUser->name,
                            'calibration_date' => $testDate.' 07:30',
                            'corrective_action' => 'Target CV < 2%',
                        ],
                    ],
                ],
                'section_g_inventory_supplies' => [
                    'received_items' => [
                        [
                            'item_name' => 'CBC Diluent (20L Pack)',
                            'category' => 'Hematology Reagent',
                            'brand' => 'Sysmex',
                            'quantity' => 2,
                            'unit' => 'Box',
                            'lot_number' => 'LOT-26-01',
                            'expiry_date' => '2027-12-31',
                            'storage_condition' => 'Controlled Room Temp (15-25°C)',
                            'package_condition' => 'Intact',
                            'who_received' => $labUser->name,
                            'received_date' => $testDate.' 10:00',
                            'supplier_name' => 'Mogadishu Medical',
                            'supplier_representative' => 'Abdirahman Farah',
                            'invoice_po_ref' => 'PO-900',
                            'acceptance_status' => 'Accepted & Stocked',
                        ],
                    ],
                ],
            ],
        ];

        $storeResponse = $this->actingAs($labUser)->post(route('reports.store'), $payload);
        $storeResponse->assertSessionHasNoErrors();
        $storeResponse->assertRedirect();

        // Check if report was created
        $savedReport = DailyReport::latest('id')->first();
        $this->assertNotNull($savedReport);
        $this->assertEquals('laboratory', $savedReport->department);
        $this->assertEquals(1, $savedReport->summary_metrics['incomplete_tests_count']);
        $this->assertEquals(1, $savedReport->summary_metrics['equipment_issues_count']);
        $this->assertEquals(1, $savedReport->summary_metrics['calibrated_tests_count']);
        $this->assertEquals(1, $savedReport->summary_metrics['supplies_received_count']);

        // Check show page renders operational & inventory cards without mixing Section F QC into daily report
        $showResponse = $this->actingAs($labUser)->get(route('reports.show', $savedReport));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Amina Nur');
        $showResponse->assertSee('Urine Culture &amp; Sensitivity', false);
        $showResponse->assertSee('Mindray BS-240');
        $showResponse->assertSee('CBC Diluent (20L Pack)');
        $showResponse->assertSee('Abdirahman Farah');
        $showResponse->assertDontSee('Quality Control (QC) &amp; Calibration Register', false);

        // Check print page renders A4 layout without Section F QC
        $printResponse = $this->actingAs($labUser)->get(route('reports.print', $savedReport));
        $printResponse->assertStatus(200);
        $printResponse->assertSee('Section E.1 — Incomplete &amp; Delayed Tests Logbook', false);
        $printResponse->assertSee('Section G — Laboratory Inventory &amp; Supplies Received Log', false);
        $printResponse->assertDontSee('Section F — Quality Control (QC) &amp; Calibration Register', false);
    }

    public function test_admin_can_update_department_form_selectable_dropdown_options(): void
    {
        $admin = User::where('role', 'admin')->first();
        $dept = DepartmentForm::where('slug', 'laboratory')->first();

        $response = $this->actingAs($admin)->put(route('settings.forms.update', $dept), [
            'cadence' => '24_hour_daily',
            'dropdown_options' => [
                'analyzers' => "Mindray BA 88A, Mindray BC5000 CBC Analyzer, 107 Microscope, Getein 1160 Hormones Analyzer, Finecare Plus Hormones Analyzer, Serology Rotation Mixer, Coagulometer\nCustom Lab Machine",
            ],
            'new_option_key' => 'quality_officers',
            'new_option_values' => 'Officer Mukhtar, Officer Deeq, Officer Sahra',
        ]);

        $response->assertRedirect(route('settings.forms.index'));
        $response->assertSessionHas('success');

        $dept->refresh();
        $this->assertContains('Mindray BA 88A', $dept->dropdown_options['analyzers']);
        $this->assertContains('107 Microscope', $dept->dropdown_options['analyzers']);
        $this->assertContains('Coagulometer', $dept->dropdown_options['analyzers']);
        $this->assertContains('Custom Lab Machine', $dept->dropdown_options['analyzers']);
        $this->assertContains('Officer Mukhtar', $dept->dropdown_options['quality_officers']);
    }

    public function test_qc_page_renders_selectable_analyzers_and_fluid_layout(): void
    {
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'data_entry']);
        $response = $this->actingAs($labUser)->get(route('lab.qc.index'));

        $response->assertStatus(200);
        // Verify all 7 requested analyzers are rendered
        $response->assertSee('Mindray BA 88A');
        $response->assertSee('Mindray BC5000 CBC Analyzer');
        $response->assertSee('107 Microscope');
        $response->assertSee('Getein 1160 Hormones Analyzer');
        $response->assertSee('Finecare Plus Hormones Analyzer');
        $response->assertSee('Serology Rotation Mixer');
        $response->assertSee('Coagulometer');

        // Verify frozen catalog lock & standalone QC datalists
        $response->assertSee('QC Entry Locked / Frozen', false);
        $response->assertSee('id="qc-corrective-datalist"', false);
        $response->assertSee('ANL-QC-01');
    }

    public function test_all_department_print_views_render_comprehensive_a4_details_without_fallback(): void
    {
        $admin = User::where('role', 'admin')->first();
        $departments = ['reception', 'pharmacy', 'emergency', 'inpatient', 'laboratory'];

        foreach ($departments as $dept) {
            $report = DailyReport::where('department', $dept)->first();
            if (! $report) {
                $report = DailyReport::create([
                    'department' => $dept,
                    'form_code' => 'ANL-'.strtoupper(substr($dept, 0, 3)).'-01',
                    'report_date' => now()->toDateString(),
                    'shift' => 'Full Day',
                    'lead_staff_name' => 'Dr. Lead',
                    'status' => 'approved',
                    'created_by' => $admin->id,
                    'submitted_by' => $admin->id,
                    'form_data' => [
                        'section_a' => ['total_footfall' => 50, 'total_served_rx' => 40, 'total_attendance' => 20, 'admissions_total' => 5, 'opd_patients' => 30],
                        'section_b' => ['cash_usd' => 100],
                        'section_c' => ['registration_complaints' => 0],
                        'section_a_volume' => ['total_tests' => 50, 'opd_patients' => 20],
                        'section_e_lab_operations' => [
                            'incomplete_tests' => [
                                ['patient_id' => 'P-101', 'patient_name' => 'Fartun Ali', 'test_name' => 'Blood Culture', 'bench' => 'Microbiology', 'reason' => 'Incubation', 'status' => 'In Incubation'],
                            ],
                        ],
                    ],
                ]);
            }
            $this->assertNotNull($report, "DailyReport for {$dept} must exist.");

            $response = $this->actingAs($admin)->get(route('reports.print', $report));
            $response->assertStatus(200);

            // Must NOT render the low-information fallback block
            $response->assertDontSee('Summary Clinical Operations Data');

            if ($dept === 'reception') {
                $response->assertSee('Section A — Patient Registration &amp; Reception Footfall Throughput', false);
                $response->assertSee('Section B — Physician Outpatient Clinic Queue &amp; Consultations', false);
                $response->assertSee('Section C — Operational Bottlenecks, Incidents &amp; Departmental Refunds', false);
            } elseif ($dept === 'pharmacy') {
                $response->assertSee('Section A — Prescription Volume &amp; Dispensing (Pharmacy Footfall)', false);
                $response->assertSee('Section C — Root Causes for Unserved Prescriptions', false);
                $response->assertSee('Section D — Financial Adjustments, Refunds &amp; Credit Reconciliation', false);
            } elseif ($dept === 'emergency') {
                $response->assertSee('Section A — Emergency Department Triage &amp; Clinical Throughput', false);
                $response->assertSee('Emergency Disposition &amp; Inpatient Admission Yield', false);
                $response->assertSee('Section B &amp; E — Demographics, Triage Classifications &amp; Mortality Audit', false);
            } elseif ($dept === 'inpatient') {
                $response->assertSee('Section A — Self-Balancing Daily Bed Census Reconciliation', false);
                $response->assertSee('Section B &amp; C — Maternity, Surgical Deliveries &amp; Ward Distribution', false);
            } elseif ($dept === 'laboratory') {
                $response->assertSee('Section A — Laboratory Diagnostic Volume by Source', false);
                $response->assertSee('Section E.1 — Incomplete &amp; Delayed Tests Logbook', false);
            }
        }
    }

    public function test_dedicated_direct_download_generates_and_streams_official_pdf_with_audit_trail(): void
    {
        $admin = User::where('role', 'admin')->first();
        $report = DailyReport::where('department', 'laboratory')->first();
        if (! $report) {
            $report = DailyReport::create([
                'department' => 'laboratory',
                'form_code' => 'ANL-LAB-04',
                'report_date' => now()->toDateString(),
                'shift' => '24-Hour Daily Summary',
                'lead_staff_name' => 'Lab Lead',
                'status' => 'approved',
                'created_by' => $admin->id,
                'submitted_by' => $admin->id,
                'form_data' => [
                    'section_a_volume' => ['total_tests' => 120, 'opd_patients' => 45],
                    'section_c_benches_and_quality' => ['hematology' => 40, 'biochemistry' => 30],
                ],
            ]);
        }
        $this->assertNotNull($report);

        $response = $this->actingAs($admin)->get(route('reports.download', $report));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment; filename=', $disposition);
        $this->assertStringContainsString('.pdf', $disposition);
        $this->assertStringContainsString($report->report_date->toDateString(), $disposition);
        $this->assertStringContainsString('laboratory', $disposition);

        // Content must be valid PDF starting with %PDF-
        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);

        // Audit log must exist
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'DOWNLOAD',
            'entity_type' => 'DailyReport',
            'entity_id' => $report->id,
            'department' => 'laboratory',
        ]);
    }

    public function test_pharmacy_urgent_logistics_uses_custom_autofocus_modal_instead_of_browser_prompt(): void
    {
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);
        $response = $this->actingAs($pharmacyUser)->get('/reports/create?department=pharmacy');

        $response->assertStatus(200);
        $response->assertSee('customEntryTitle');
        $response->assertSee('x-ref="customEntryInput"', false);
        $response->assertSee('@keydown.enter.prevent="saveCustomEntry()"', false);
        $response->assertSee('smartFilterDrugs');
        $response->assertSee('x-ref="searchInput"', false);
        $response->assertDontSee('prompt(', false);
    }

    public function test_custom_pharmacy_stockout_and_near_expiry_drugs_persist_to_dropdown_options(): void
    {
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);

        // 1. Direct AJAX endpoint auto-capitalizes first letter and avoids case-insensitive duplicates
        $res1 = $this->actingAs($pharmacyUser)->postJson(route('reports.pharmacy.dropdown-options'), [
            'type' => 'stockout_drugs',
            'value' => 'acetic acid treatment',
        ]);
        $res1->assertOk()->assertJson(['success' => true, 'value' => 'Acetic acid treatment']);

        $resDup = $this->actingAs($pharmacyUser)->postJson(route('reports.pharmacy.dropdown-options'), [
            'type' => 'stockout_drugs',
            'value' => 'ACETIC ACID TREATMENT',
        ]);
        $resDup->assertOk();

        $pharmacyForm = DepartmentForm::forSlug('pharmacy');
        $this->assertContains('Acetic acid treatment', $pharmacyForm->dropdown_options['stockout_drugs']);
        $this->assertCount(1, array_filter(
            $pharmacyForm->dropdown_options['stockout_drugs'],
            fn (string $d): bool => mb_strtolower($d) === 'acetic acid treatment'
        ));

        // 2a. Saving only a DRAFT must not touch the shared catalogs
        $this->actingAs($pharmacyUser)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => '2026-11-27',
            'shift' => 'Morning',
            'status' => 'draft',
            'form_data' => [
                'section_a' => ['total_served_rx' => 10, 'total_unserved_patients' => 1],
                'section_e_inventory' => [
                    'out_of_stock_drugs' => ['Half Typed Drug'],
                ],
            ],
        ])->assertRedirect();
        $pharmacyForm->refresh();
        $this->assertNotContains('Half Typed Drug', $pharmacyForm->dropdown_options['stockout_drugs']);

        // 2b. Submitting a pharmacy report auto-merges any new inventory drugs into DepartmentForm
        $this->actingAs($pharmacyUser)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => '2026-11-28',
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['total_served_rx' => 10, 'total_unserved_patients' => 1],
                'section_e_inventory' => [
                    'out_of_stock_drugs' => ['Custom Stockout Med X'],
                    'near_expiry_drugs' => ['Custom Near Expiry Med Y'],
                ],
            ],
        ])->assertRedirect();

        $pharmacyForm->refresh();
        $this->assertContains('Custom Stockout Med X', $pharmacyForm->dropdown_options['stockout_drugs']);
        $this->assertContains('Custom Near Expiry Med Y', $pharmacyForm->dropdown_options['near_expiry_drugs']);

        // 3. Other department supervisors cannot modify pharmacy dropdown options
        $erUser = User::factory()->create(['department' => 'emergency', 'role' => 'department_supervisor']);
        $this->actingAs($erUser)->postJson(route('reports.pharmacy.dropdown-options'), [
            'type' => 'stockout_drugs',
            'value' => 'Unauthorized Med',
        ])->assertStatus(403);
    }

    public function test_admin_can_update_hospital_bed_capacity_and_manage_department_crud_lists(): void
    {
        $admin = User::where('role', 'admin')->first();

        // 1. Update hospital active bed capacity from Hospital Settings
        $hospitalRes = $this->actingAs($admin)->put(route('settings.hospital.update'), [
            'hospital_name' => 'Kaafi Hospitals',
            'tagline' => 'Specialized Hospital',
            'primary_color' => '#124E78',
            'secondary_color' => '#1E293B',
            'accent_color' => '#C81D25',
            'currency' => '$',
            'submission_deadline' => '08:30',
            'active_beds_capacity' => 85,
        ]);
        $hospitalRes->assertRedirect();

        $dashboard = $this->actingAs($admin)->get(route('dashboard'));
        $dashboard->assertOk()->assertSee('85 beds');

        $ipdCreate = $this->actingAs($admin)->get(route('reports.create', ['department' => 'inpatient', 'date' => '2026-11-29']));
        $ipdCreate->assertOk()->assertSee('activeBeds: 85');

        // 2. Department Settings edit page uses interactive CRUD list inputs (no comma-separated textareas)
        $pharmacyDept = DepartmentForm::forSlug('pharmacy');
        $editView = $this->actingAs($admin)->get(route('settings.forms.edit', $pharmacyDept));
        $editView->assertOk();
        $editView->assertSee("dropdown_options[' + listKey + '][]", false);
        $editView->assertDontSee('<textarea', false);

        // 3. Updating Inpatient department via CRUD arrays & bed capacity works end-to-end
        $ipdDept = DepartmentForm::forSlug('inpatient');
        $this->actingAs($admin)->put(route('settings.forms.update', $ipdDept), [
            'name_en' => 'Inpatient Wards (IPD)',
            'form_code' => 'ANL-IPD-03',
            'is_active' => '1',
            'active_beds_capacity' => 92,
            'cadence' => '24_hour_daily',
            'dropdown_options' => [
                'rooms' => ['Room 101', 'Room 102', 'ICU Bed 1'],
            ],
            'new_option_key' => 'wards_list',
            'new_option_items' => ['Surgical Ward', 'Medical Ward'],
        ])->assertRedirect(route('settings.forms.index'));

        $ipdDept->refresh();
        $this->assertSame('Inpatient Wards (IPD)', $ipdDept->name_en);
        $this->assertSame(['Room 101', 'Room 102', 'ICU Bed 1'], $ipdDept->dropdown_options['rooms']);
        $this->assertSame(['Surgical Ward', 'Medical Ward'], $ipdDept->dropdown_options['wards_list']);
        $this->assertSame(92, HospitalSetting::current()->extra_metadata['active_beds_capacity']);
    }

    public function test_laboratory_inventory_catalog_autofill_settings_and_custom_persistence(): void
    {
        $admin = User::where('role', 'admin')->first();
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);

        // 1. Catalog service exposes all 6 required categories, required brands, and auto-categorization
        $catalogData = LabInventoryCatalogService::getContext(DepartmentForm::forSlug('laboratory'));
        foreach (['Hematology', 'Clinical Chemistry', 'Microbiology', 'Hormones', 'Serology', 'Consumable'] as $cat) {
            $this->assertContains($cat, $catalogData['categories']);
        }
        foreach (['Mindray', 'Getein', 'Finecare', 'Topcheck', 'Spinreact'] as $brand) {
            $this->assertContains($brand, $catalogData['brands']);
        }
        $this->assertGreaterThanOrEqual(70, count($catalogData['catalog']));
        $this->assertSame('Hormones', LabInventoryCatalogService::inferCategory('Finecare Plus TSH Kit'));
        $this->assertSame('Hematology', LabInventoryCatalogService::inferCategory('Mindray BC5000 CBC Diluent 20L'));
        $this->assertSame('Consumable', LabInventoryCatalogService::inferCategory('Vacutainer K2-EDTA Purple Top Tubes'));

        // 2. Admin Settings page for laboratory exposes brands, categories & suppliers CRUD lists
        $labDept = DepartmentForm::forSlug('laboratory');
        $settingsView = $this->actingAs($admin)->get(route('settings.forms.edit', $labDept));
        $settingsView->assertOk();
        $settingsView->assertSee('Mindray');
        $settingsView->assertSee('Topcheck');
        $settingsView->assertSee('Spinreact');
        $settingsView->assertSee('Clinical Chemistry');

        // 3. Lab dropdown option endpoint auto-capitalizes, persists, deduplicates, and enforces department auth
        $brandRes = $this->actingAs($labUser)->postJson(route('reports.lab.dropdown-options'), [
            'type' => 'brands',
            'value' => 'biomerieux diagnostics',
        ]);
        $brandRes->assertOk()->assertJson([
            'success' => true,
            'value' => 'Biomerieux diagnostics',
        ]);

        $dupRes = $this->actingAs($labUser)->postJson(route('reports.lab.dropdown-options'), [
            'type' => 'brands',
            'value' => 'BIOMERIEUX DIAGNOSTICS',
        ]);
        $dupRes->assertOk();

        $labDept->refresh();
        $this->assertContains('Biomerieux diagnostics', $labDept->dropdown_options['brands']);
        $this->assertCount(1, array_filter(
            $labDept->dropdown_options['brands'],
            fn (string $b): bool => mb_strtolower($b) === 'biomerieux diagnostics'
        ));

        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);
        $this->actingAs($pharmacyUser)->postJson(route('reports.lab.dropdown-options'), [
            'type' => 'brands',
            'value' => 'Unauthorized Brand',
        ])->assertStatus(403);

        // 4. Saving a lab report syncs custom options and feeds historical auto-fill into subsequent lab reports
        $this->actingAs($labUser)->post(route('reports.store'), [
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => '2026-11-28',
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a_volume' => ['total_patients' => 12, 'total_tests' => 28],
                'section_g_inventory_supplies' => [
                    'received_items' => [
                        [
                            'item_name' => 'Glucose HK Liquid Kit',
                            'category' => 'Clinical Chemistry',
                            'brand' => 'Topcheck',
                            'quantity' => 6,
                            'unit' => 'Kit',
                            'lot_number' => 'LOT-GLU-991',
                            'expiry_date' => '2027-08-31',
                            'storage_condition' => 'Cold Chain (2°C - 8°C)',
                            'supplier_name' => 'Horn of Africa Diagnostic Distributors',
                            'supplier_representative' => 'Hassan Warsame',
                            'invoice_po_ref' => 'INV-LAB-2026-77',
                            'acceptance_status' => 'Accepted & Stocked',
                        ],
                    ],
                ],
            ],
        ])->assertRedirect();

        $labDept->refresh();
        $this->assertContains('Glucose HK Liquid Kit', $labDept->dropdown_options['inventory_items']);
        $this->assertContains('Topcheck', $labDept->dropdown_options['brands']);

        $nextDayCreate = $this->actingAs($labUser)->get(route('reports.create', ['department' => 'laboratory', 'date' => '2026-11-29']));
        $nextDayCreate->assertOk();
        $nextDayCreate->assertSee('Glucose HK Liquid Kit');
        $nextDayCreate->assertSee('Hassan Warsame');
        $nextDayCreate->assertSee('INV-LAB-2026-77');
        $nextDayCreate->assertSee('openSupplyComposer()', false);
        $nextDayCreate->assertSee('Add Received Supply');
        $nextDayCreate->assertSee('Save & Add to List', false);
        $nextDayCreate->assertSee('toggleHandoverTag(');
        $nextDayCreate->assertSee('selectIncomingStaff(');
        $nextDayCreate->assertSee('selectManagerPreset(');
        $nextDayCreate->assertSee('addIncompletePreset(');
        $nextDayCreate->assertSee('addEquipmentPreset(');
    }

    public function test_reception_redesign_section_a_outside_auto_consults_bottlenecks_and_refunds(): void
    {
        $admin = User::where('role', 'admin')->first();
        $recUser = User::factory()->create(['department' => 'reception', 'role' => 'department_supervisor']);

        // 1. Reception form shows updated doctors, New OPD + Outside (no Follow-up, ER walkin, or Pharmacy walkin)
        $createRes = $this->actingAs($recUser)->get(route('reports.create', ['department' => 'reception', 'date' => '2026-11-28']));
        $createRes->assertOk();
        $createRes->assertSee('Dr. Ahmed');
        $createRes->assertSee('Dr. Abdilqafar');
        $createRes->assertSee('Dr. M. Salih');
        $createRes->assertDontSee('Dr. Safiyo');
        $createRes->assertDontSee('Dr. Hatem');
        $createRes->assertDontSee('Dr. Jama');
        $createRes->assertSee('1. New OPD Registration');
        $createRes->assertSee('2. Outside');
        $createRes->assertDontSee('Follow-Up OPD Visits');
        $createRes->assertDontSee('Emergency Walk-Ins Routed to E.R');
        $createRes->assertDontSee('Direct Lab / Pharmacy Walk-In Tickets');
        $createRes->assertSee('Circumcision');

        // 2. Reception dropdown API persists custom categories/reasons and forbids non-reception staff
        $this->actingAs($recUser)->postJson(route('reports.reception.dropdown-options'), [
            'type' => 'outside_categories',
            'value' => 'ecg screening',
        ])->assertOk()->assertJson([
            'success' => true,
            'value' => 'Ecg screening',
        ]);

        $this->actingAs($recUser)->postJson(route('reports.reception.dropdown-options'), [
            'type' => 'refund_reasons',
            'value' => 'patient traveled early',
        ])->assertOk()->assertJson([
            'success' => true,
            'value' => 'Patient traveled early',
        ]);

        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);
        $this->actingAs($labUser)->postJson(route('reports.reception.dropdown-options'), [
            'type' => 'outside_categories',
            'value' => 'Unauthorized',
        ])->assertStatus(403);

        // Added Outside category is immediately present on Reception form & Settings
        $reloadedCreate = $this->actingAs($recUser)->get(route('reports.create', ['department' => 'reception', 'date' => '2026-11-29']));
        $reloadedCreate->assertOk()->assertSee('Ecg screening');

        // 3. Submit reports across previous & current periods to verify bottleneck recurrence & trend direction
        $prevDate = now()->subDays(9)->toDateString();
        $curDate1 = now()->subDays(2)->toDateString();
        $curDate2 = now()->subDay()->toDateString();

        // Previous period: 1 printer outage, 1 waiting bottleneck
        $this->actingAs($recUser)->post(route('reports.store'), [
            'department' => 'reception',
            'form_code' => 'ANL-REC-05',
            'report_date' => $prevDate,
            'shift' => 'Full Day',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['new_opd_registrations' => 20, 'outside_walkins' => 5, 'total_footfall' => 25],
                'section_b_doctors' => [
                    ['doctor' => 'Dr. Ahmed', 'booked' => 10, 'noshow' => 2, 'completed' => 8],
                ],
                'section_c' => [
                    'bottlenecks' => ['Thermal ticket / receipt printer malfunction', 'Power / UPS interruption at front desk'],
                    'refunds' => [],
                ],
            ],
        ])->assertRedirect();

        // Current period Day 1 & Day 2: 2x printer malfunction (increasing!), 0 power (decreasing!), multi-reason refunds
        foreach ([$curDate1, $curDate2] as $idx => $d) {
            $this->actingAs($recUser)->post(route('reports.store'), [
                'department' => 'reception',
                'form_code' => 'ANL-REC-05',
                'report_date' => $d,
                'shift' => 'Full Day',
                'status' => 'submitted',
                'form_data' => [
                    'section_a' => [
                        'new_opd_registrations' => 30,
                        'outside_walkins' => 12,
                        'total_footfall' => 42,
                        'outside_breakdown' => [
                            ['category' => 'Lab', 'count' => 5],
                            ['category' => 'X-ray', 'count' => 3],
                            ['category' => 'Circumcision', 'count' => 1],
                            ['category' => 'Ultrasound', 'count' => 2],
                            ['category' => 'Ecg screening', 'count' => 1],
                        ],
                    ],
                    'section_b_doctors' => [
                        [
                            'doctor' => 'Dr. Abdilqafar',
                            'booked' => 15,
                            'noshow' => 3,
                            'completed' => 12,
                            'cancellation_reasons' => [
                                ['reason' => 'Long waiting time', 'count' => 2],
                                ['reason' => 'Personal / family issues', 'count' => 1],
                            ],
                        ],
                    ],
                    'section_c' => [
                        'bottlenecks' => ['Thermal ticket / receipt printer malfunction'],
                        'refunds' => [
                            ['department' => 'Lab', 'reason' => 'Service or test unavailable today', 'count' => 2],
                            ['department' => 'Lab', 'reason' => 'Duplicate payment / billing error', 'count' => 1],
                            ['department' => 'Ultrasound', 'reason' => 'Equipment or machine downtime', 'count' => 1],
                        ],
                        'total_refunds' => 4,
                    ],
                ],
            ])->assertRedirect();
        }

        // Verify KPI service recurrence & increasing/decreasing bottleneck comparison
        $kpiService = app(AnalyticsKpiService::class);
        $metrics = $kpiService->getMetricsForPeriod(now()->subDays(6)->toDateString(), now()->toDateString());
        $this->assertSame(84, $metrics['reception']['total_footfall']);
        $this->assertSame(24, $metrics['reception']['outside_walkins']);
        $this->assertSame(2, $metrics['reception']['outside_breakdown']['Ecg screening']);
        $this->assertSame(24, $metrics['reception']['total_consultations']);
        $this->assertSame(8, $metrics['reception']['total_refunds']);
        $this->assertSame(6, $metrics['reception']['refunds_by_department']['Lab']['count']);

        $trendsByIssue = collect($metrics['reception']['bottlenecks'])->keyBy('issue');
        $this->assertSame('increasing', $trendsByIssue['Thermal ticket / receipt printer malfunction']['trend']);
        $this->assertTrue($trendsByIssue['Thermal ticket / receipt printer malfunction']['is_recurring']);
        $this->assertSame('decreasing', $trendsByIssue['Power / UPS interruption at front desk']['trend']);

        // Verify modernized show, print, download, and dashboard render cleanly
        $latestRecReport = DailyReport::where('department', 'reception')->latest('id')->first();
        $this->actingAs($admin)->get(route('reports.show', $latestRecReport))
            ->assertOk()
            ->assertSee('Outside Walk-Ins')
            ->assertSee('Personal / family issues')
            ->assertSee('Service or test unavailable today');

        $this->actingAs($admin)->get(route('reports.print', $latestRecReport))
            ->assertOk()
            ->assertSee('Section C — Operational Bottlenecks, Incidents &amp; Departmental Refunds', false)
            ->assertSee('Equipment or machine downtime');

        $this->actingAs($recUser)->get(route('dashboard', ['filter' => '7_days']))
            ->assertOk()
            ->assertSee('Outside Walk-ins')
            ->assertSee('Increasing');
    }

    public function test_ipd_census_6am_handover_ot_register_and_cross_department_conflict_alerts(): void
    {
        $admin = User::where('role', 'admin')->first();
        $analyticsUser = User::factory()->create(['role' => 'analytics_officer']);
        $ipdUser = User::factory()->create(['department' => 'inpatient', 'role' => 'department_supervisor']);
        $recUser = User::factory()->create(['department' => 'reception', 'role' => 'department_supervisor']);
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);

        // 1. IPD form hides [D] Referred Out, shows 7:30 AM Handover & DAMA hover alt text, and Section C & OT
        $ipdForm = $this->actingAs($ipdUser)->get(route('reports.create', ['department' => 'inpatient', 'date' => '2026-11-28']));
        $ipdForm->assertOk();
        $ipdForm->assertDontSee('Referred Out to External Specialized Centers');
        $ipdForm->assertSee('7:30 AM Shift Handover');
        $ipdForm->assertSee('Discharged Against Medical Advice');
        $ipdForm->assertSee('SECTION C — MATERNITY, LABOR, NEWBORN DELIVERY &amp; OT REGISTER', false);
        $ipdForm->assertSee('General Surgery');
        $ipdForm->assertSee('Ophthalmology Surgery');
        $ipdForm->assertSee('Orthopedic Surgery');
        $ipdForm->assertSee('Gynecology Operation');
        $ipdForm->assertSee('openSectionCModal()');

        // 2. Submitting IPD with zeroed Section C stores & renders 0 across show & print
        $targetDate = now()->toDateString();
        DailyReport::where('report_date', $targetDate)->delete();

        $this->actingAs($ipdUser)->post(route('reports.store'), [
            'department' => 'inpatient',
            'form_code' => 'ANL-IPD-03',
            'report_date' => $targetDate,
            'shift' => '24-Hour Daily Summary',
            'status' => 'submitted',
            'form_data' => [
                'header' => ['total_active_beds' => 60],
                'section_a_census' => [
                    'previous_admissions_a' => 12,
                    'newly_admitted_from_er' => 2,
                    'newly_admitted_from_opd' => 1,
                    'newly_admitted_b' => 3,
                    'discharged_recovered_c1' => 1,
                    'discharged_dama_c2' => 1,
                    'total_discharged_c' => 2,
                    'deaths_today_e' => 0,
                    'current_admissions_f' => 13,
                    'total_patient_bed_days' => 24,
                    'audit_checks' => [
                        'previous_handover_verified' => true,
                        'admissions_slips_crosschecked' => true,
                        'discharge_summaries_signed' => true,
                        'mortality_certificates_logged' => true,
                    ],
                ],
                'section_c_maternity' => [
                    'nvd_normal_delivery' => 0,
                    'c_section_delivery' => 0,
                    'general_surgery' => 0,
                    'ophthalmology_surgery' => 0,
                    'orthopedic_surgery' => 0,
                    'gynecology_operation' => 0,
                    'newborn_male' => 0,
                    'newborn_female' => 0,
                    'nicu_admissions' => 0,
                    'total_maternity_and_ot' => 0,
                ],
            ],
        ])->assertRedirect();

        $ipdReport = DailyReport::where('department', 'inpatient')->whereDate('report_date', $targetDate)->first();
        $this->assertNotNull($ipdReport);
        $this->actingAs($ipdUser)->get(route('reports.show', $ipdReport))
            ->assertOk()
            ->assertSee('General Surgery (OT)')
            ->assertSee('7:30 AM Shift Handover');
        $this->actingAs($ipdUser)->get(route('reports.print', $ipdReport))
            ->assertOk()
            ->assertSee('7:30 AM Shift Handover')
            ->assertSee('General Surgery (OT)');

        // 3. Reception registers 10 patients (8 New OPD + 2 Outside Lab), while Lab logs 1 Outside & Doctor queue logs 7 -> Conflicts!
        $this->actingAs($recUser)->post(route('reports.store'), [
            'department' => 'reception',
            'form_code' => 'ANL-REC-05',
            'report_date' => $targetDate,
            'shift' => 'Full Day',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'new_opd_registrations' => 8,
                    'outside_walkins' => 2,
                    'total_footfall' => 10,
                    'outside_breakdown' => [
                        ['category' => 'Lab', 'count' => 2],
                    ],
                ],
                'section_b_doctors' => [
                    ['doctor' => 'Dr. Ahmed', 'booked' => 7, 'noshow' => 0, 'completed' => 7],
                ],
                'section_c' => ['bottlenecks' => [], 'refunds' => []],
            ],
        ])->assertRedirect();

        $this->actingAs($labUser)->post(route('reports.store'), [
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $targetDate,
            'shift' => '24-Hour Daily Summary',
            'status' => 'submitted',
            'form_data' => [
                'section_a_volume' => [
                    'opd_patients' => 5,
                    'outside_walkin_pts' => 1,
                    'outside_patients' => 1,
                    'total_patients' => 6,
                    'total_tests' => 14,
                ],
            ],
        ])->assertRedirect()->assertSessionHas('warning');

        // Verify AuditService catches BOTH Reception<->Lab conflict & Total count conflict
        $audit = app(CrossDepartmentAuditService::class)->runAuditForDate($targetDate);
        $conflictCodes = collect($audit['conflicts'])->pluck('code')->all();
        $this->assertContains('RECEPTION_LAB_OUTSIDE_MISMATCH', $conflictCodes);
        $this->assertContains('RECEPTION_TOTAL_DEPARTMENT_MISMATCH', $conflictCodes);

        // Both affected departments, Admin & Analytics Officer see the conflict alert on dashboard
        $this->actingAs($recUser)->get(route('dashboard', ['audit_date' => $targetDate]))
            ->assertOk()
            ->assertSee('Reception vs Laboratory Outside Walk-In Conflict');
        $this->actingAs($labUser)->get(route('dashboard', ['audit_date' => $targetDate]))
            ->assertOk()
            ->assertSee('Reception vs Laboratory Outside Walk-In Conflict');
        $this->actingAs($admin)->get(route('dashboard', ['audit_date' => $targetDate]))
            ->assertOk()
            ->assertSee('Reception vs Laboratory Outside Walk-In Conflict');
        $this->actingAs($analyticsUser)->get(route('dashboard', ['audit_date' => $targetDate]))
            ->assertOk()
            ->assertSee('Reception vs Laboratory Outside Walk-In Conflict');
    }

    public function test_ipd_census_rejects_negative_inputs_and_negative_ending_census(): void
    {
        $admin = User::where('role', 'admin')->first();
        $ipdUser = User::factory()->create(['department' => 'inpatient', 'role' => 'department_supervisor']);
        $targetDate = now()->subDay()->toDateString();
        DailyReport::where('department', 'inpatient')->whereDate('report_date', $targetDate)->delete();

        $this->actingAs($ipdUser)
            ->get(route('reports.create', ['department' => 'inpatient', 'date' => $targetDate]))
            ->assertOk()
            ->assertSee('setCensusValue', false)
            ->assertSee('stepCensusValue', false)
            ->assertSee('cannot be less than 0', false);

        // 1. Negative individual patient input must be rejected
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => 'Morning',
                'lead_staff_name' => 'Sr. Maryan Ali',
                'status' => 'submitted',
                'form_data' => [
                    'section_a_census' => [
                        'previous_admissions_a' => 5,
                        'newly_admitted_from_er' => -2,
                        'newly_admitted_from_opd' => 0,
                        'newly_admitted_b' => -2,
                        'discharged_recovered_c1' => 0,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 0,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => 3,
                    ],
                ],
            ])
            ->assertSessionHasErrors('form_data.section_a_census.newly_admitted_from_er');

        // 2. Positive inputs that cause [A] + [B] - [C] - [E] < 0 must be rejected
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => 'Morning',
                'lead_staff_name' => 'Sr. Maryan Ali',
                'status' => 'submitted',
                'form_data' => [
                    'section_a_census' => [
                        'previous_admissions_a' => 4,
                        'newly_admitted_from_er' => 1,
                        'newly_admitted_from_opd' => 0,
                        'newly_admitted_b' => 1,
                        'discharged_recovered_c1' => 6,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 6,
                        'deaths_today_e' => 1,
                        'current_admissions_f' => -2,
                    ],
                ],
            ])
            ->assertSessionHasErrors('form_data.section_a_census.current_admissions_f');

        // 3. Boundary: ending census === 0 is valid
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => 'Morning',
                'lead_staff_name' => 'Sr. Maryan Ali',
                'status' => 'submitted',
                'form_data' => [
                    'section_a_census' => [
                        'previous_admissions_a' => 4,
                        'newly_admitted_from_er' => 1,
                        'newly_admitted_from_opd' => 0,
                        'newly_admitted_b' => 1,
                        'discharged_recovered_c1' => 4,
                        'discharged_dama_c2' => 1,
                        'total_discharged_c' => 5,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => 0,
                        'audit_checks' => [
                            'previous_handover_verified' => true,
                            'admissions_slips_crosschecked' => true,
                            'discharge_summaries_signed' => true,
                            'mortality_certificates_logged' => true,
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $report = DailyReport::where('department', 'inpatient')
            ->whereDate('report_date', $targetDate)
            ->firstOrFail();

        // 4. Update endpoint also blocks negative ending census
        $this->actingAs($admin)
            ->put(route('reports.update', $report), [
                'shift' => 'Morning',
                'lead_staff_name' => 'Sr. Maryan Ali',
                'status' => 'submitted',
                'form_data' => [
                    'section_a_census' => [
                        'previous_admissions_a' => 2,
                        'newly_admitted_from_er' => 0,
                        'newly_admitted_from_opd' => 0,
                        'newly_admitted_b' => 0,
                        'discharged_recovered_c1' => 3,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 3,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => -1,
                        'audit_checks' => [
                            'previous_handover_verified' => true,
                            'admissions_slips_crosschecked' => true,
                            'discharge_summaries_signed' => true,
                            'mortality_certificates_logged' => true,
                        ],
                    ],
                ],
            ])
            ->assertSessionHasErrors('form_data.section_a_census.current_admissions_f');
    }

    public function test_ipd_section_c_sum_total_and_required_audit_cross_checks(): void
    {
        $ipdUser = User::factory()->create(['department' => 'inpatient', 'role' => 'department_supervisor']);
        $targetDate = now()->subDays(2)->toDateString();
        DailyReport::where('department', 'inpatient')->whereDate('report_date', $targetDate)->delete();

        // 1. Form renders audit confirmation checkboxes & Section C helpers
        $this->actingAs($ipdUser)
            ->get(route('reports.create', ['department' => 'inpatient', 'date' => $targetDate]))
            ->assertOk()
            ->assertSee('stepSectionCValue', false)
            ->assertSee('setSectionCValue', false)
            ->assertSee('allAuditChecksConfirmed', false)
            ->assertSee("Verified from yesterday's 7:30 AM handover register", false);

        // 2. Submitting without checking all 4 Audit Source & Cross-Check boxes is blocked
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => '24-Hour Daily Summary',
                'status' => 'submitted',
                'form_data' => [
                    'section_a_census' => [
                        'previous_admissions_a' => 8,
                        'newly_admitted_from_er' => 2,
                        'newly_admitted_from_opd' => 1,
                        'newly_admitted_b' => 3,
                        'discharged_recovered_c1' => 1,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 1,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => 10,
                        'audit_checks' => [
                            'previous_handover_verified' => true,
                            'admissions_slips_crosschecked' => false,
                            'discharge_summaries_signed' => true,
                            'mortality_certificates_logged' => false,
                        ],
                    ],
                ],
            ])
            ->assertSessionHasErrors('form_data.section_a_census.audit_checks');

        // 3. Draft with unconfirmed checks succeeds, and print/show do NOT fabricate Verified text
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => '24-Hour Daily Summary',
                'status' => 'draft',
                'form_data' => [
                    'section_a_census' => [
                        'previous_admissions_a' => 8,
                        'newly_admitted_from_er' => 2,
                        'newly_admitted_from_opd' => 1,
                        'newly_admitted_b' => 3,
                        'discharged_recovered_c1' => 1,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 1,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => 10,
                        'audit_checks' => [
                            'previous_handover_verified' => false,
                            'admissions_slips_crosschecked' => false,
                            'discharge_summaries_signed' => false,
                            'mortality_certificates_logged' => false,
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $draftReport = DailyReport::where('department', 'inpatient')->whereDate('report_date', $targetDate)->firstOrFail();
        $this->actingAs($ipdUser)->get(route('reports.print', $draftReport))
            ->assertOk()
            ->assertSee('Not Confirmed by Staff')
            ->assertDontSee("Confirmed: Verified from yesterday's 7:30 AM handover register", false);

        // 4. Submitting with all 4 checks + full Section C data (deliveries + newborn/NICU + OT surgeries) sums all 9 fields (= 14)
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => '24-Hour Daily Summary',
                'status' => 'submitted',
                'form_data' => [
                    'header' => ['total_active_beds' => 60],
                    'section_a_census' => [
                        'previous_admissions_a' => 8,
                        'newly_admitted_from_er' => 2,
                        'newly_admitted_from_opd' => 2,
                        'newly_admitted_b' => 4,
                        'discharged_recovered_c1' => 2,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 2,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => 10,
                        'total_patient_bed_days' => 20,
                        'audit_checks' => [
                            'previous_handover_verified' => true,
                            'admissions_slips_crosschecked' => true,
                            'discharge_summaries_signed' => true,
                            'mortality_certificates_logged' => true,
                        ],
                    ],
                    'section_c_maternity' => [
                        'nvd_normal_delivery' => 2,
                        'c_section_delivery' => 1,
                        'nicu_admissions' => 1,
                        'newborn_male' => 2,
                        'newborn_female' => 1,
                        'general_surgery' => 3,
                        'ophthalmology_surgery' => 1,
                        'orthopedic_surgery' => 2,
                        'gynecology_operation' => 1,
                        'total_maternity_and_ot' => 14,
                    ],
                ],
            ])
            ->assertRedirect();

        $submittedReport = $draftReport->fresh();
        $this->assertSame(14, $submittedReport->summary_metrics['total_ot_and_maternity']);
        $this->assertSame(3, $submittedReport->summary_metrics['deliveries_total']);
        $this->assertSame(8, $submittedReport->summary_metrics['ot_surgeries_total']);
        $this->assertSame(3, $submittedReport->summary_metrics['live_births_total']);
        $this->assertSame(1, $submittedReport->summary_metrics['nicu_admissions']);

        $this->actingAs($ipdUser)->get(route('reports.show', $submittedReport))
            ->assertOk()
            ->assertSee('Sum Total: 14 (Deliveries: 3 &bull; OT Surgeries: 8 &bull; Births &amp; NICU: 4)', false)
            ->assertSee("Confirmed: Verified from yesterday's 7:30 AM handover register", false);

        $this->actingAs($ipdUser)->get(route('reports.print', $submittedReport))
            ->assertOk()
            ->assertSee('Sum Total: 14 (Deliveries: 3 &bull; OT: 8 &bull; Births &amp; NICU: 4)', false)
            ->assertSee('Confirmed:</strong> Verified from yesterday', false);

        $kpis = app(AnalyticsKpiService::class)->getMetricsForPeriod($targetDate, $targetDate);
        $this->assertSame(3, $kpis['inpatient']['total_deliveries']);
        $this->assertSame(8, $kpis['inpatient']['total_ot_surgeries']);
        $this->assertSame(3, $kpis['inpatient']['total_live_births']);
        $this->assertSame(1, $kpis['inpatient']['total_nicu_admissions']);
        $this->assertSame(14, $kpis['inpatient']['total_section_c_sum']);

        // 5. Newborn Male + Female must strictly equal NVD + C-Section (mismatch is rejected)
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => '24-Hour Daily Summary',
                'status' => 'submitted',
                'form_data' => [
                    'section_a_census' => [
                        'previous_admissions_a' => 8,
                        'newly_admitted_from_er' => 2,
                        'newly_admitted_from_opd' => 2,
                        'newly_admitted_b' => 4,
                        'discharged_recovered_c1' => 2,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 2,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => 10,
                        'audit_checks' => [
                            'previous_handover_verified' => true,
                            'admissions_slips_crosschecked' => true,
                            'discharge_summaries_signed' => true,
                            'mortality_certificates_logged' => true,
                        ],
                    ],
                    'section_c_maternity' => [
                        'nvd_normal_delivery' => 10,
                        'c_section_delivery' => 5,
                        'newborn_male' => 10,
                        'newborn_female' => 4,
                    ],
                ],
            ])
            ->assertSessionHasErrors(['form_data.section_c_maternity.newborn_male', 'form_data.section_c_maternity.newborn_female']);
    }

    public function test_pharmacy_section_a_doctors_and_long_waiting_root_cause(): void
    {
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);
        $targetDate = now()->subDays(3)->toDateString();
        DailyReport::where('department', 'pharmacy')->whereDate('report_date', $targetDate)->delete();

        $createRes = $this->actingAs($pharmacyUser)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $targetDate]));
        $createRes->assertOk();
        $createRes->assertSee('1. Total Prescriptions (OPD / IPD / ER)');
        $createRes->assertDontSee('1. Hospital Prescriptions (OPD / IPD / ER)');
        $createRes->assertDontSee('Items Dispensed');
        $createRes->assertSee('5. Long Waiting');
        $createRes->assertDontSee('5. Unknown Reason');
        $createRes->assertSee('Dr. Ahmed');
        $createRes->assertSee('Dr. Abdilqafar');
        $createRes->assertSee('Dr. M. Salih');
        $createRes->assertDontSee('Dr. Hatem');
        $createRes->assertDontSee('Dr. Safiyo');
        $createRes->assertDontSee('Dr. Jama');

        $this->actingAs($pharmacyUser)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => $targetDate,
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'inside_rx_count' => 18,
                    'outside_rx_count' => 7,
                    'total_served_rx' => 25,
                    'total_dispensed_value' => 410.50,
                    'total_unserved_patients' => 5,
                ],
                'section_b_doctors' => [
                    ['doctor' => 'Dr. Ahmed', 'served_rx' => 12, 'unserved_rx' => 2],
                    ['doctor' => 'Dr. Abdilqafar', 'served_rx' => 6, 'unserved_rx' => 3],
                ],
                'section_c_root_causes' => [
                    'price' => 1,
                    'stockout' => 2,
                    'brand_unavailable' => 0,
                    'did_not_present' => 0,
                    'long_waiting' => 2,
                    'other' => 0,
                    'total_unserved' => 5,
                ],
                'section_d_financials' => [],
                'section_e_inventory' => [],
            ],
        ])->assertRedirect();

        $report = DailyReport::where('department', 'pharmacy')->whereDate('report_date', $targetDate)->firstOrFail();

        $this->actingAs($pharmacyUser)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Total Prescriptions')
            ->assertSee('Long Waiting (Queue / wait delay)')
            ->assertSee('2 pts');

        $this->actingAs($pharmacyUser)->get(route('reports.print', $report))
            ->assertOk()
            ->assertSee('1. Total Prescriptions (OPD / ER / IPD Internal Flow)')
            ->assertDontSee('Items Dispensed')
            ->assertSee('5. Sugitaan Dheer (Long Waiting)')
            ->assertSee('Dr. Ahmed')
            ->assertSee('Dr. Abdilqafar');

        $kpis = app(AnalyticsKpiService::class)->getMetricsForPeriod($targetDate, $targetDate);
        $this->assertSame(2, $kpis['pharmacy']['root_causes']['long_waiting']);
    }

    public function test_department_forms_render_single_auto_selected_editable_shift_selector(): void
    {
        $admin = User::where('role', 'admin')->first();
        $targetDate = now()->subDays(4)->toDateString();

        foreach (['pharmacy', 'emergency', 'laboratory', 'reception'] as $dept) {
            $res = $this->actingAs($admin)->get(route('reports.create', ['department' => $dept, 'date' => $targetDate]));
            $res->assertOk();

            $html = $res->getContent();
            $this->assertSame(
                1,
                substr_count($html, 'x-model="shift"'),
                "Department [{$dept}] should have exactly one shift selector, found redundant duplicate."
            );
            $res->assertSee('Auto shift:');
        }
    }

    public function test_lab_outside_analytics_auto_syncs_from_reception_and_warns_on_conflict(): void
    {
        $recUser = User::factory()->create(['department' => 'reception', 'role' => 'department_supervisor']);
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);
        $targetDate = now()->subDays(5)->toDateString();
        DailyReport::whereDate('report_date', $targetDate)->delete();

        // 1. Reception logs 6 Outside Lab patients across shifts (4 Morning + 2 Afternoon)
        $this->actingAs($recUser)->post(route('reports.store'), [
            'department' => 'reception',
            'form_code' => 'ANL-REC-05',
            'report_date' => $targetDate,
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'new_opd_registrations' => 5,
                    'outside_walkins' => 4,
                    'total_footfall' => 9,
                    'outside_breakdown' => [['category' => 'Lab', 'count' => 4]],
                ],
                'section_b_doctors' => [],
                'section_c' => ['bottlenecks' => [], 'refunds' => []],
            ],
        ])->assertRedirect();

        $this->actingAs($recUser)->post(route('reports.store'), [
            'department' => 'reception',
            'form_code' => 'ANL-REC-05',
            'report_date' => $targetDate,
            'shift' => 'Afternoon',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'new_opd_registrations' => 3,
                    'outside_walkins' => 2,
                    'total_footfall' => 5,
                    'outside_breakdown' => [['category' => 'Lab', 'count' => 2]],
                ],
                'section_b_doctors' => [],
                'section_c' => ['bottlenecks' => [], 'refunds' => []],
            ],
        ])->assertRedirect();

        // 2. Lab create form automatically pre-fills walkinPts = 6 from Reception & exposes live sync JSON
        $labCreate = $this->actingAs($labUser)
            ->get(route('reports.create', ['department' => 'laboratory', 'date' => $targetDate]));
        $labCreate->assertOk();
        $labCreate->assertSee('walkinPts: 6,', false);
        $labCreate->assertSee('receptionOutsideLab: 6,', false);
        $labCreate->assertSee('onWalkinPtsInput', false);
        $labCreate->assertSee('syncWalkinFromReception', false);

        $syncJson = $this->actingAs($labUser)
            ->getJson(route('reports.lab.reception-outside-sync', ['date' => $targetDate]));
        $syncJson->assertOk()
            ->assertJson([
                'date' => $targetDate,
                'has_reception_report' => true,
                'reception_outside_lab' => 6,
            ]);

        // 3. Un-overridden Lab draft automatically updates when Reception changes its count from 6 to 7
        $this->actingAs($labUser)->post(route('reports.store'), [
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $targetDate,
            'shift' => '24-Hour Daily Summary',
            'status' => 'draft',
            'form_data' => [
                'section_a_volume' => [
                    'outside_walkin_pts' => 6,
                    'outside_walkin_manually_edited' => 0,
                    'outside_patients' => 6,
                    'outside_tests' => 12,
                    'total_patients' => 6,
                    'total_tests' => 12,
                ],
            ],
        ])->assertRedirect();

        $recAfternoon = DailyReport::where('department', 'reception')
            ->whereDate('report_date', $targetDate)
            ->where('shift', 'Afternoon')
            ->firstOrFail();

        $this->actingAs($recUser)->put(route('reports.update', $recAfternoon), [
            'shift' => 'Afternoon',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'new_opd_registrations' => 3,
                    'outside_walkins' => 3,
                    'total_footfall' => 6,
                    'outside_breakdown' => [['category' => 'Lab', 'count' => 3]],
                ],
                'section_b_doctors' => [],
                'section_c' => ['bottlenecks' => [], 'refunds' => []],
            ],
        ])->assertRedirect();

        $labReport = DailyReport::where('department', 'laboratory')->whereDate('report_date', $targetDate)->firstOrFail();
        $labEditAuto = $this->actingAs($labUser)->get(route('reports.edit', $labReport));
        $labEditAuto->assertOk()
            ->assertSee('walkinPts: 7,', false)
            ->assertSee('receptionOutsideLab: 7,', false);

        // 4. Lab can still manually edit outside_walkin_pts (e.g. 5 vs Reception 7) and receives a conflict warning
        $this->actingAs($labUser)->put(route('reports.update', $labReport), [
            'shift' => '24-Hour Daily Summary',
            'status' => 'submitted',
            'form_data' => [
                'section_a_volume' => [
                    'outside_walkin_pts' => 5,
                    'outside_walkin_manually_edited' => 1,
                    'outside_patients' => 5,
                    'outside_tests' => 10,
                    'total_patients' => 5,
                    'total_tests' => 10,
                ],
            ],
        ])->assertRedirect()->assertSessionHas('warning');

        $labEditConflict = $this->actingAs($labUser)->get(route('reports.edit', $labReport));
        $labEditConflict->assertOk()
            ->assertSee('walkinPts: 5,', false)
            ->assertSee('receptionOutsideLab: 7,', false)
            ->assertSee('Reception vs Laboratory Outside Walk-In Conflict');
    }

    public function test_history_reports_open_frozen_with_edit_confirmation_and_yellow_multi_edit_hover_history(): void
    {
        $pharmUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);
        $historyDate = now()->subDays(6)->toDateString();
        DailyReport::where('department', 'pharmacy')->whereDate('report_date', $historyDate)->delete();

        // 1. Initial report creation on history date (inside_rx_count = 10)
        $this->actingAs($pharmUser)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => $historyDate,
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'inside_rx_count' => 10,
                    'outside_rx_count' => 4,
                    'total_served_rx' => 14,
                    'total_dispensed_value' => 150.00,
                    'total_unserved_patients' => 0,
                ],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect();

        $report = DailyReport::where('department', 'pharmacy')->whereDate('report_date', $historyDate)->firstOrFail();

        // 2. Edit #1: inside_rx_count 10 -> 15
        $this->actingAs($pharmUser)->put(route('reports.update', $report), [
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'inside_rx_count' => 15,
                    'outside_rx_count' => 4,
                    'total_served_rx' => 19,
                    'total_dispensed_value' => 210.00,
                    'total_unserved_patients' => 0,
                ],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect();

        // 3. Edit #2: inside_rx_count 15 -> 22
        $this->actingAs($pharmUser)->put(route('reports.update', $report), [
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'inside_rx_count' => 22,
                    'outside_rx_count' => 4,
                    'total_served_rx' => 26,
                    'total_dispensed_value' => 210.00,
                    'total_unserved_patients' => 0,
                ],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect();

        // 4. Service accurately lists chronological multi-edit trail (10 -> 15 -> 22), excluding unchanged fields (outside_rx_count)
        $history = app(ReportEditHistoryService::class)->buildFieldEditHistory($report, $pharmUser);
        $this->assertArrayHasKey('form_data.section_a.inside_rx_count', $history['fields']);
        $this->assertArrayNotHasKey('form_data.section_a.outside_rx_count', $history['fields']);
        $insideField = $history['fields']['form_data.section_a.inside_rx_count'];
        $this->assertSame(2, $insideField['edit_count']);
        $this->assertSame('10', $insideField['first_previous']);
        $this->assertSame('22', $insideField['latest_current']);
        $this->assertSame('10', $insideField['edits'][0]['previous']);
        $this->assertSame('15', $insideField['edits'][0]['current']);
        $this->assertSame('15', $insideField['edits'][1]['previous']);
        $this->assertSame('22', $insideField['edits'][1]['current']);

        // 5. Navigating to the history report (via create?date=historyDate redirects to edit) renders frozen UI + confirmation modal + multi-edit history JSON
        $navRes = $this->actingAs($pharmUser)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $historyDate, 'shift' => 'Morning']));
        $navRes->assertRedirect(route('reports.edit', $report));

        $editRes = $this->actingAs($pharmUser)->get(route('reports.edit', $report));
        $editRes->assertOk()
            ->assertSee('Historical Report Frozen (Read-Only)')
            ->assertSee('Confirm Editing Saved / History Report')
            ->assertSee('Yes, Enable Editing')
            ->assertSee('report-field-edited', false)
            ->assertSee('form_data.section_a.inside_rx_count', false)
            ->assertSee('Edit #1', false)
            ->assertSee('Edit #2', false);

        // 6. Report detail show view also highlights modified fields in yellow with multi-edit hover timeline
        $this->actingAs($pharmUser)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Field Edit History')
            ->assertSee('2 edits')
            ->assertSee('Edit #1')
            ->assertSee('Edit #2');

        // 7. Navigating a past date without explicit shift finds existing report on that date, and empty past dates also open frozen
        $this->actingAs($pharmUser)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $historyDate]))
            ->assertRedirect(route('reports.edit', $report));

        $emptyPastDate = now()->subDays(9)->toDateString();
        DailyReport::where('department', 'pharmacy')->whereDate('report_date', $emptyPastDate)->delete();
        $this->actingAs($pharmUser)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $emptyPastDate]))
            ->assertOk()
            ->assertSee('Historical Report Frozen (Read-Only)')
            ->assertSee('Confirm Editing Saved / History Report');

        // 8. Editing via stealth superadmin also records masked multi-edit history without exposing superadmin identity
        $superAdmin = User::where('email', 'superadmin@kaafi.org')->first();
        if ($superAdmin) {
            $this->actingAs($superAdmin)->put(route('reports.update', $report), [
                'shift' => 'Morning',
                'status' => 'submitted',
                'form_data' => [
                    'section_a' => [
                        'inside_rx_count' => 29,
                        'outside_rx_count' => 4,
                        'total_served_rx' => 33,
                        'total_dispensed_value' => 210.00,
                        'total_unserved_patients' => 0,
                    ],
                    'section_b_doctors' => [],
                    'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
                ],
            ])->assertRedirect();

            $freshHistory = app(ReportEditHistoryService::class)->buildFieldEditHistory($report->fresh(), $pharmUser);
            $this->assertSame(3, $freshHistory['fields']['form_data.section_a.inside_rx_count']['edit_count']);
            $this->assertSame('29', $freshHistory['fields']['form_data.section_a.inside_rx_count']['latest_current']);
            $this->assertStringNotContainsString('superadmin', strtolower($freshHistory['fields']['form_data.section_a.inside_rx_count']['hover_text']));
        }
    }

    public function test_inpatient_auto_syncs_from_yesterday_closing_census_and_er_and_exposes_live_sync(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $ipdUser = User::where('department', 'inpatient')->first() ?? $admin;

        $day1 = now()->subDays(12)->toDateString();
        $day2 = now()->subDays(11)->toDateString();
        DailyReport::whereDate('report_date', $day1)->delete();
        DailyReport::whereDate('report_date', $day2)->delete();

        DailyReport::create([
            'department' => 'inpatient',
            'report_date' => $day1,
            'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-IPD-03',
            'lead_staff_name' => $ipdUser->name,
            'status' => 'submitted',
            'created_by' => $ipdUser->id,
            'submitted_by' => $ipdUser->id,
            'submitted_at' => now(),
            'form_data' => [
                'section_a_census' => [
                    'previous_admissions_a' => 15,
                    'newly_admitted_from_er' => 4,
                    'newly_admitted_from_opd' => 2,
                    'newly_admitted_b' => 6,
                    'discharged_recovered_c1' => 3,
                    'discharged_dama_c2' => 0,
                    'total_discharged_c' => 3,
                    'deaths_today_e' => 0,
                    'current_admissions_f' => 18,
                ],
                'section_c_maternity' => [],
            ],
        ]);

        DailyReport::create([
            'department' => 'emergency',
            'report_date' => $day2,
            'shift' => 'Morning',
            'form_code' => 'ANL-ERD-02',
            'lead_staff_name' => $admin->name,
            'status' => 'submitted',
            'created_by' => $admin->id,
            'submitted_by' => $admin->id,
            'submitted_at' => now(),
            'form_data' => [
                'section_a' => [
                    'total_er_cases' => 20,
                    'disposition_admitted_ipd' => 6,
                ],
            ],
        ]);

        $syncRes = $this->actingAs($ipdUser)
            ->getJson(route('reports.ipd.cross-dept-sync', ['date' => $day2]));
        $syncRes->assertOk()
            ->assertJson([
                'date' => $day2,
                'has_yesterday_ipd_report' => true,
                'yesterday_ipd_closing_f' => 18,
                'has_er_report' => true,
                'er_admitted_ipd' => 6,
            ]);

        $formRes = $this->actingAs($ipdUser)
            ->get(route('reports.create', ['department' => 'inpatient', 'date' => $day2]));
        $formRes->assertOk()
            ->assertSee('yesterdayIpdClosingF: 18', false)
            ->assertSee('erAdmittedIpd: 6', false)
            ->assertSee('Shift Readiness Checklist');

        DailyReport::create([
            'department' => 'inpatient',
            'report_date' => $day2,
            'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-IPD-03',
            'lead_staff_name' => $ipdUser->name,
            'status' => 'submitted',
            'created_by' => $ipdUser->id,
            'submitted_by' => $ipdUser->id,
            'submitted_at' => now(),
            'form_data' => [
                'section_a_census' => [
                    'previous_admissions_a' => 14,
                    'newly_admitted_from_er' => 6,
                    'newly_admitted_from_opd' => 0,
                    'newly_admitted_b' => 6,
                    'total_discharged_c' => 2,
                    'deaths_today_e' => 0,
                    'current_admissions_f' => 18,
                ],
                'section_c_maternity' => [],
            ],
        ]);

        $audit = app(CrossDepartmentAuditService::class)->runAuditForDate($day2);
        $codes = array_column($audit['conflicts'], 'code');
        $this->assertContains('IPD_YESTERDAY_CLOSING_MISMATCH', $codes);
    }

    public function test_shift_readiness_checklist_renders_on_all_department_forms(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $cleanDate = now()->subDays(13)->toDateString();
        DailyReport::whereDate('report_date', $cleanDate)->delete();

        foreach (['inpatient', 'laboratory', 'pharmacy', 'reception', 'emergency'] as $dept) {
            $res = $this->actingAs($admin)
                ->get(route('reports.create', ['department' => $dept, 'date' => $cleanDate]));
            $res->assertOk()
                ->assertSee('Shift Readiness Checklist')
                ->assertSee('Ready to Submit');
        }
    }

    public function test_daily_executive_pack_pdf_edited_only_filter_and_cutoff_compliance(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $pharmUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);
        $targetDate = now()->subDays(14)->toDateString();
        DailyReport::whereDate('report_date', $targetDate)->delete();

        // 1. Restricted user cannot download executive daily pack
        $this->actingAs($pharmUser)
            ->get(route('reports.daily-pack', ['date' => $targetDate]))
            ->assertForbidden();

        // 2. Create two pharmacy reports: one edited, one untouched
        $editedReport = DailyReport::create([
            'department' => 'pharmacy',
            'report_date' => $targetDate,
            'shift' => 'Morning',
            'form_code' => 'ANL-PHM-01',
            'lead_staff_name' => $pharmUser->name,
            'status' => 'submitted',
            'created_by' => $pharmUser->id,
            'submitted_by' => $pharmUser->id,
            'submitted_at' => now(),
            'form_data' => [
                'section_a' => ['inside_rx_count' => 10, 'outside_rx_count' => 0, 'total_served_rx' => 10, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => [],
            ],
        ]);

        $this->actingAs($pharmUser)->put(route('reports.update', $editedReport), [
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['inside_rx_count' => 16, 'outside_rx_count' => 0, 'total_served_rx' => 16, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => [],
            ],
        ])->assertRedirect();

        $untouchedDate = now()->subDays(15)->toDateString();
        DailyReport::whereDate('report_date', $untouchedDate)->delete();
        DailyReport::create([
            'department' => 'reception',
            'report_date' => $untouchedDate,
            'shift' => 'Morning',
            'form_code' => 'ANL-REC-05',
            'lead_staff_name' => $admin->name,
            'status' => 'submitted',
            'created_by' => $admin->id,
            'submitted_by' => $admin->id,
            'submitted_at' => now(),
            'form_data' => ['section_a' => ['new_opd_registrations' => 5, 'outside_walkins' => 0, 'total_footfall' => 5]],
        ]);

        // 3. Edited Only filter shows the edited report and hides the untouched one
        $filtered = $this->actingAs($admin)->get(route('reports.index', ['edited' => 1]));
        $filtered->assertOk()
            ->assertSee('Edited (2)')
            ->assertSee($targetDate)
            ->assertDontSee($untouchedDate);

        // 4. CutoffComplianceService flags past-date missing departments & Artisan command runs cleanly
        $cutoffStatus = app(CutoffComplianceService::class)->evaluateForDate($targetDate);
        $this->assertTrue($cutoffStatus['is_past_cutoff']);
        $this->assertSame(1, $cutoffStatus['submitted_count']);
        $this->assertGreaterThan(0, $cutoffStatus['overdue_count']);

        $this->artisan('reports:check-cutoff', ['--date' => $targetDate])
            ->assertExitCode(0);

        // 5. Executive Dashboard shows Daily Pack PDF link & Cutoff Overdue Alert banner
        $this->actingAs($admin)
            ->get(route('dashboard', ['audit_date' => $targetDate]))
            ->assertOk()
            ->assertSee('Daily Pack PDF')
            ->assertSee('Cutoff Overdue Alert');

        // 6. Admin can download Consolidated Daily Executive Pack PDF
        $pdfRes = $this->actingAs($admin)
            ->get(route('reports.daily-pack', ['date' => $targetDate]));
        $pdfRes->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(str_starts_with((string) $pdfRes->getContent(), '%PDF-'));
    }

    public function test_emergency_demographics_dispositions_reconciliation_and_views_are_consistent(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $erDate = now()->subDays(16)->toDateString();
        DailyReport::whereDate('report_date', $erDate)->delete();

        // Create IPD report with 3 ER admissions to test ER-side conflict alert
        DailyReport::create([
            'department' => 'inpatient',
            'report_date' => $erDate,
            'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-IPD-03',
            'lead_staff_name' => $admin->name,
            'status' => 'submitted',
            'created_by' => $admin->id,
            'submitted_by' => $admin->id,
            'submitted_at' => now(),
            'form_data' => [
                'section_a_census' => [
                    'previous_admissions_a' => 10,
                    'newly_admitted_from_er' => 3,
                    'newly_admitted_from_opd' => 1,
                    'newly_admitted_b' => 4,
                    'total_discharged_c' => 2,
                    'deaths_today_e' => 0,
                    'current_admissions_f' => 12,
                ],
                'section_c_maternity' => [],
            ],
        ]);

        // Emergency create form renders upgraded Section B, disposition tally, and zero dead legacy variables
        $createRes = $this->actingAs($admin)
            ->get(route('reports.create', ['department' => 'emergency', 'date' => $erDate]));
        $createRes->assertOk()
            ->assertSee('B1. Gender Split')
            ->assertSee('B2. Patient Age Brackets')
            ->assertSee('TOTAL DISPOSITIONS (+ In-ER Deaths)')
            ->assertDontSee('under5Count')
            ->assertDontSee('triageRed')
            ->assertDontSee('dischargedHome');

        // Submit ER report with 5 ER->IPD admissions (conflicts with IPD 3) and complete Section B
        $this->actingAs($admin)->post(route('reports.store'), [
            'department' => 'emergency',
            'form_code' => 'ANL-ERD-02',
            'report_date' => $erDate,
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'emergency_cases_acute' => 12,
                    'opd_cases_seen_in_er' => 5,
                    'followup_cases' => 3,
                    'total_er_cases' => 20,
                    'disposition_admitted_ipd' => 5,
                    'disposition_obs_ward' => 2,
                    'disposition_discharged_stable' => 11,
                    'disposition_referred_out' => 1,
                    'disposition_lama' => 1,
                ],
                'section_b_demographics' => [
                    'male_count' => 11,
                    'female_count' => 9,
                    'under_5' => 4,
                    'age_5_17' => 3,
                    'age_18_59' => 10,
                    'age_60_plus' => 3,
                ],
                'section_e_mortality' => [
                    'doa_count' => 1,
                    'died_in_er_count' => 0,
                ],
            ],
        ])->assertRedirect();

        $erReport = DailyReport::where('department', 'emergency')->whereDate('report_date', $erDate)->firstOrFail();

        // Detail view shows real Gender & all 4 Age Brackets cleanly without dead Section C/D
        $this->actingAs($admin)->get(route('reports.show', $erReport))
            ->assertOk()
            ->assertSee('11 M / 9 F')
            ->assertSee('5–17 Yrs')
            ->assertDontSee('Emergency Clinical Procedures Log');

        // Print view includes 5–17 Yrs age bracket
        $this->actingAs($admin)->get(route('reports.print', $erReport))
            ->assertOk()
            ->assertSee('Pediatric / Adolescent Patients (5 - 17 Years)');

        // Edit view displays ER <-> IPD cross-department conflict alert
        $this->actingAs($admin)->get(route('reports.edit', $erReport))
            ->assertOk()
            ->assertSee('E.R to Inpatient (IPD) Transfer Count Conflict');
    }

    public function test_laboratory_and_all_departments_preserve_mode_sync_show_and_print_pdf_parity(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $date = now()->subDays(17)->toDateString();
        DailyReport::whereDate('report_date', $date)->delete();

        // 1. Laboratory create page renders single DOM workspace (no duplicate refs/datalists) and shift-scoped autosave
        $labCreateHtml = $this->actingAs($admin)
            ->get(route('reports.create', ['department' => 'laboratory', 'date' => $date]))
            ->assertOk()
            ->assertSee("kfh_autosave_lab_v2_{$date}_24-hour-daily-summary")
            ->assertSee('activeOrderedTests')
            ->assertSee('id="lab-submit-form" autocomplete="off"', false)
            ->getContent();

        $this->assertSame(1, substr_count($labCreateHtml, 'x-ref="lmsFileInput"'));
        $this->assertSame(0, substr_count($labCreateHtml, 'id="qc-tests-datalist"'));

        // Submit non-zero Laboratory report and verify DB, detail show page, and print/PDF output match completely
        $this->actingAs($admin)->post(route('reports.store'), [
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $date,
            'shift' => '24-Hour Daily Summary',
            'status' => 'submitted',
            'form_data' => [
                'section_a_volume' => [
                    'opd_patients' => 14,
                    'opd_tests' => 28,
                    'er_patients' => 6,
                    'er_tests' => 15,
                    'ipd_patients' => 4,
                    'ipd_tests' => 11,
                    'outside_walkin_pts' => 3,
                    'outside_partner_pts' => 2,
                    'outside_patients' => 5,
                    'outside_tests' => 9,
                    'total_patients' => 29,
                    'total_tests' => 63,
                    'tests_per_patient_ratio' => '2.17',
                ],
                'section_c_benches_and_quality' => [
                    'haematology' => 25,
                    'hematology' => 25,
                    'biochemistry' => 18,
                    'serology' => 10,
                    'serology_immunology' => 10,
                    'urine' => 10,
                    'tests' => [
                        ['test_name' => 'CBC', 'lab_type' => 'haematology', 'count' => 25],
                        ['test_name' => 'RBG', 'lab_type' => 'biochemistry', 'count' => 18],
                    ],
                ],
                'section_d_nil_items' => [
                    'items' => [
                        ['item_name' => 'HbA1c Cartridges', 'bench' => 'Biochemistry', 'reason' => 'Supplier delay', 'expected_restock' => '2026-12-03'],
                    ],
                ],
                'section_e_lab_operations' => [
                    'shift_handover' => [
                        'shift_notes' => 'Handover Reagent Check Completed',
                        'incoming_staff' => 'Halima Lab',
                        'urgency_level' => 'routine',
                    ],
                ],
            ],
        ])->assertRedirect();

        $labReport = DailyReport::where('department', 'laboratory')->whereDate('report_date', $date)->firstOrFail();

        $this->actingAs($admin)->get(route('reports.show', $labReport))
            ->assertOk()
            ->assertSee('63')
            ->assertSee('29')
            ->assertSee('Outside &amp; B2B', false)
            ->assertSee('HbA1c Cartridges')
            ->assertSee('Handover Reagent Check Completed');

        $this->actingAs($admin)->get(route('reports.print', $labReport))
            ->assertOk()
            ->assertSee('63')
            ->assertSee('29')
            ->assertSee('HbA1c Cartridges')
            ->assertSee('Handover Reagent Check Completed')
            ->assertSee('CBC')
            ->assertSee('25');

        $labPdfRes = $this->actingAs($admin)->get(route('reports.download', $labReport));
        $labPdfRes->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(str_starts_with((string) $labPdfRes->getContent(), '%PDF-'));

        // 2. Pharmacy submit -> verify show Section B renders served_rx/unserved_rx and print includes Section E
        $this->actingAs($admin)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => $date,
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => [
                    'inside_rx_count' => 42,
                    'inside_notes' => 'Heavy pediatric morning demand',
                    'outside_rx_count' => 18,
                    'total_served_rx' => 60,
                    'total_dispensed_value' => 1450.50,
                    'total_unserved_patients' => 4,
                ],
                'section_b_doctors' => [
                    ['doctor' => 'Dr. Ahmed', 'served_rx' => 27, 'unserved_rx' => 3],
                ],
                'section_c_root_causes' => [
                    'price' => 1,
                    'stockout' => 3,
                    'total_unserved' => 4,
                ],
                'section_d_financials' => [
                    'debt_taken_cases' => 1,
                    'debt_taken_amount' => 30,
                ],
                'section_e_inventory' => [
                    'out_of_stock_drugs' => ['Cefixime 400mg'],
                    'near_expiry_drugs' => ['Amoxicillin 500mg'],
                    'urgent_needs' => ['Normal Saline 500ml — 10 cartons'],
                ],
            ],
        ])->assertRedirect();

        $phmReport = DailyReport::where('department', 'pharmacy')->whereDate('report_date', $date)->firstOrFail();

        $this->actingAs($admin)->get(route('reports.show', $phmReport))
            ->assertOk()
            ->assertSee('Dr. Ahmed')
            ->assertSee('27')
            ->assertSee('90%')
            ->assertSee('Normal Saline 500ml');

        $this->actingAs($admin)->get(route('reports.print', $phmReport))
            ->assertOk()
            ->assertSee('Heavy pediatric morning demand')
            ->assertSee('Cefixime 400mg')
            ->assertSee('Amoxicillin 500mg')
            ->assertSee('Normal Saline 500ml');

        $phmPdfRes = $this->actingAs($admin)->get(route('reports.download', $phmReport));
        $phmPdfRes->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(str_starts_with((string) $phmPdfRes->getContent(), '%PDF-'));

        // 3. All 5 departments expose shift-scoped autosave keys and autocomplete="off" on submit forms
        $expectedFormChecks = [
            ['department' => 'pharmacy', 'shift' => 'Afternoon', 'key' => "kfh_autosave_pharmacy_v2_{$date}_afternoon", 'form' => 'id="pharmacy-submit-form" autocomplete="off"'],
            ['department' => 'reception', 'shift' => 'Night', 'key' => "kfh_autosave_rec_v2_{$date}_night", 'form' => 'id="rec-submit-form" autocomplete="off"'],
            ['department' => 'inpatient', 'shift' => '24-Hour Daily Summary', 'key' => "kfh_autosave_ipd_v2_{$date}_24-hour-daily-summary", 'form' => 'id="ipd-submit-form" autocomplete="off"'],
            ['department' => 'emergency', 'shift' => 'Afternoon', 'key' => "kfh_autosave_emergency_v2_{$date}_afternoon", 'form' => 'id="er-submit-form" autocomplete="off"'],
        ];

        foreach ($expectedFormChecks as $chk) {
            $this->actingAs($admin)
                ->get(route('reports.create', ['department' => $chk['department'], 'date' => $date, 'shift' => $chk['shift']]))
                ->assertOk()
                ->assertSee($chk['key'])
                ->assertSee($chk['form'], false);
        }
    }

    public function test_server_autosave_draft_preservation_and_preview_without_save_across_departments(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $today = now()->toDateString();
        DailyReport::whereDate('report_date', $today)->delete();

        // 1. All 5 departments show "Preview" (without Save), "Autosave: Always On", "Save Draft", "Submit Report", and wire HospitalReportAutosave
        foreach (['laboratory', 'pharmacy', 'reception', 'inpatient', 'emergency'] as $dept) {
            $this->actingAs($admin)
                ->get(route('reports.create', ['department' => $dept, 'date' => $today]))
                ->assertOk()
                ->assertSee('HospitalReportAutosave')
                ->assertSee('Autosave: Always On')
                ->assertSee('Preview')
                ->assertSee('Save Draft')
                ->assertSee('Submit Report')
                ->assertDontSee('Save &amp; Preview', false)
                ->assertDontSee('Preview &amp; Submit', false);
        }

        // 2a. Opening a form (no user changes) never creates a server report
        $untouched = $this->actingAs($admin)->postJson(route('reports.autosave'), [
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $today,
            'shift' => '24-Hour Daily Summary',
            'form_data' => ['section_a_volume' => ['opd_patients' => 0]],
        ]);
        $untouched->assertOk()->assertJsonPath('ok', true)->assertJsonPath('skipped', 'no_changes');
        $this->assertSame(0, DailyReport::where('department', 'laboratory')->whereDate('report_date', $today)->count());

        // 2. Autosave with real user changes creates a server draft and returns report_id + edit/update URLs
        $firstSave = $this->actingAs($admin)->postJson(route('reports.autosave'), [
            'has_user_changes' => true,
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $today,
            'shift' => '24-Hour Daily Summary',
            'form_data' => [
                'section_a_volume' => [
                    'opd_patients' => 5,
                    'opd_tests' => 33,
                    'total_patients' => 5,
                    'total_tests' => 33,
                ],
                'section_f_quality_control' => [
                    'calibrations' => [
                        ['test_name' => 'Blood Glucose', 'analyzer' => 'Mindray BA 88A', 'standard_absorption' => '0.385'],
                    ],
                ],
            ],
        ]);

        $firstSave->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', 'draft');

        $reportId = (int) $firstSave->json('report_id');
        $this->assertGreaterThan(0, $reportId);

        // 3. Subsequent draft autosave updates without creating noisy edit history AND preserves calibrations if omitted
        $secondSave = $this->actingAs($admin)->postJson(route('reports.autosave'), [
            'report_id' => $reportId,
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $today,
            'shift' => '24-Hour Daily Summary',
            'form_data' => [
                'section_a_volume' => [
                    'opd_patients' => 8,
                    'opd_tests' => 40,
                    'total_patients' => 8,
                    'total_tests' => 40,
                ],
                'section_e_lab_operations' => [
                    'shift_handover' => [
                        'shift_notes' => 'All routine tests completed',
                        'incoming_staff' => 'Yahye',
                    ],
                ],
            ],
        ]);

        $secondSave->assertOk()->assertJsonPath('report_id', $reportId);

        $savedReport = DailyReport::findOrFail($reportId);
        $this->assertSame(8, (int) ($savedReport->form_data['section_a_volume']['opd_patients'] ?? 0));
        $this->assertSame('Yahye', $savedReport->form_data['section_e_lab_operations']['shift_handover']['incoming_staff'] ?? null);
        $this->assertCount(1, $savedReport->form_data['section_f_quality_control']['calibrations'] ?? []);
        $this->assertSame(0, app(ReportEditHistoryService::class)->buildFieldEditHistory($savedReport, $admin)['total_edit_events']);

        // 4. Today's in-progress draft opens UNLOCKED (not frozen) for seamless editing
        $this->actingAs($admin)
            ->get(route('reports.edit', $savedReport))
            ->assertOk()
            ->assertSee('isFrozen: false', false)
            ->assertDontSee('Saved Report Frozen (Read-Only)');

        // 5. Submitted report blocks passive autosave overwrite (423) unless explicitly unlocked
        $savedReport->update(['status' => 'submitted']);
        $this->actingAs($admin)->postJson(route('reports.autosave'), [
            'report_id' => $reportId,
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => $today,
            'shift' => '24-Hour Daily Summary',
            'form_data' => ['section_a_volume' => ['opd_patients' => 0]],
        ])->assertStatus(423)->assertJsonPath('reason', 'submitted_locked');
    }

    public function test_standalone_qc_report_frozen_until_selected_historical_comparison_30_run_patterns_and_master_report(): void
    {
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);

        // 1. Seed 4 progressive runs for Blood Glucose to test Skewing & Previous Run Comparison auto-text
        $historicalReadings = [
            ['date' => '2026-11-10', 'measured' => 0.365],
            ['date' => '2026-11-11', 'measured' => 0.375],
            ['date' => '2026-11-12', 'measured' => 0.382],
        ];
        foreach ($historicalReadings as $entry) {
            $this->actingAs($labUser)->post(route('lab.qc.store'), [
                'report_date' => $entry['date'],
                'shift_label' => 'Historical Calibration',
                'runs' => [
                    [
                        'test_name' => 'Blood Glucose (Fasting / Random)',
                        'analyzer' => 'Mindray BA 88A',
                        'standard_absorption' => 0.385,
                        'measured_absorption' => $entry['measured'],
                        'calibrator_lot' => 'CAL-26-01',
                        'run_at' => $entry['date'].' 08:00:00',
                    ],
                ],
            ])->assertRedirect();
        }

        // Submit today's run (0.398 vs prior 0.382 on 12 Nov 2026) -> should only contain Blood Glucose + show comparison + skewing
        $res = $this->actingAs($labUser)->post(route('lab.qc.store'), [
            'report_date' => '2026-11-13',
            'shift_label' => 'Morning Standalone QC',
            'runs' => [
                [
                    'test_name' => 'Blood Glucose (Fasting / Random)',
                    'analyzer' => 'Mindray BA 88A',
                    'standard_absorption' => 0.385,
                    'measured_absorption' => 0.398,
                    'calibrator_lot' => 'CAL-26-02',
                    'run_at' => '2026-11-13 08:30:00',
                ],
            ],
        ]);
        $res->assertRedirect();

        $qcReport = QcReport::orderByDesc('id')->firstOrFail();
        $this->assertCount(1, $qcReport->runs);
        $latestRun = $qcReport->runs->first();
        $this->assertStringContainsString('Previous QC run was 0.382 on 12 Nov 2026 and today it is 0.398, which is higher than before', (string) $latestRun->comparison_text);
        $this->assertSame('skewing', $latestRun->pattern_type);

        // 2. Test Fixed Pattern detection (>= 4 consecutive readings on same side with tight CV) for Serum Creatinine
        foreach (['2026-11-10' => 0.281, '2026-11-11' => 0.282, '2026-11-12' => 0.281, '2026-11-13' => 0.281] as $d => $val) {
            $this->actingAs($labUser)->post(route('lab.qc.store'), [
                'report_date' => $d,
                'runs' => [[
                    'test_name' => 'Serum Creatinine (Jaffe Kinetic)',
                    'analyzer' => 'Mindray BA 88A',
                    'standard_absorption' => 0.290,
                    'measured_absorption' => $val,
                    'run_at' => $d.' 09:00:00',
                ]],
            ])->assertRedirect();
        }
        $creatRun = QcRun::where('test_name', 'Serum Creatinine (Jaffe Kinetic)')->orderByDesc('id')->firstOrFail();
        $this->assertSame('fixed_pattern', $creatRun->pattern_type);
        $this->assertStringContainsString('Following Fixed Pattern', (string) $creatRun->trend_analysis_text);

        // 3. Individual QC Show, Print & PDF exclude non-entered catalog tests
        $this->actingAs($labUser)->get(route('lab.qc.show', $qcReport))
            ->assertOk()
            ->assertSee('Blood Glucose (Fasting / Random)')
            ->assertSee('Previous QC run was 0.382 on 12 Nov 2026')
            ->assertDontSee('Direct Bilirubin');

        $this->actingAs($labUser)->get(route('lab.qc.print', $qcReport))
            ->assertOk()
            ->assertSee('Standalone QC Report')
            ->assertSee('Skewing');

        $qcPdf = $this->actingAs($labUser)->get(route('lab.qc.download', $qcReport));
        $qcPdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(str_starts_with((string) $qcPdf->getContent(), '%PDF-'));

        // 4. Master Comprehensive QC Report lists statuses + reminder naming tests NEVER QC'd before
        $masterRes = $this->actingAs($labUser)->get(route('lab.qc.master'));
        $masterRes->assertOk()
            ->assertSee('Master Comprehensive Quality Control (QC) Report')
            ->assertSee('Direct Bilirubin')
            ->assertSee('Alkaline Phosphatase (ALP)')
            ->assertSee("Catalog Tests Never QC'd Before", false);

        $masterPdf = $this->actingAs($labUser)->get(route('lab.qc.master-download'));
        $masterPdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(str_starts_with((string) $masterPdf->getContent(), '%PDF-'));

        // 5. Daily Analytics KPI stays completely separated from standalone QC reports
        $kpis = app(AnalyticsKpiService::class)->getMetricsForPeriod('2026-11-10', '2026-11-15');
        $this->assertSame(0, $kpis['laboratory']['qc_calibrations']);
    }

    public function test_lab_search_console_defaults_to_qc_std_readings_with_close_match_and_division_filters(): void
    {
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);
        $pharmacyUser = User::factory()->create(['department' => 'pharmacy', 'role' => 'department_supervisor']);

        $qcReport = QcReport::create([
            'report_code' => 'QC-20261118-001',
            'report_date' => '2026-11-18',
            'shift_label' => 'Morning QC',
            'lead_staff_name' => $labUser->name,
            'status' => 'submitted',
            'created_by' => $labUser->id,
            'submitted_at' => now(),
        ]);

        QcRun::create([
            'qc_report_id' => $qcReport->id,
            'test_name' => 'Blood Glucose (Fasting / Random)',
            'analyzer' => 'Mindray BA 88A',
            'standard_absorption' => 0.385,
            'measured_absorption' => 0.391,
            'deviation_percent' => 1.56,
            'qc_status' => 'passed',
            'calibrator_lot' => 'CAL-26-88',
            'run_at' => '2026-11-18 09:30:00',
            'comparison_text' => 'Baseline QC run for Blood Glucose.',
            'pattern_type' => 'stable',
            'pattern_analysis' => 'Stable within control.',
        ]);

        DailyReport::create([
            'department' => 'laboratory',
            'form_code' => 'ANL-LAB-04',
            'report_date' => '2026-11-18',
            'shift' => '24-Hour Daily Summary',
            'lead_staff_name' => $labUser->name,
            'status' => 'submitted',
            'created_by' => $labUser->id,
            'submitted_at' => now(),
            'form_data' => [
                'section_a_volume' => ['total_tests' => 45, 'total_patients' => 12],
                'section_c_benches_and_quality' => [
                    'tests' => [
                        ['test_name' => 'CBC', 'lab_type' => 'haematology', 'count' => 25],
                        ['test_name' => 'GLUCOSE (RBS)', 'lab_type' => 'biochemistry', 'count' => 20],
                    ],
                ],
                'section_d_nil_items' => [
                    'items' => [
                        ['item_name' => 'Vitamin B12 Kit', 'bench' => 'Hormones', 'reason' => 'Stockout', 'expected_restock' => '2026-11-22'],
                    ],
                ],
                'section_e_lab_operations' => [
                    'shift_handover' => [
                        'incoming_staff' => 'Technologist Hassan',
                        'shift_notes' => 'Pending hemolyzed specimen recollection for patient P-401',
                        'urgency_level' => 'attention',
                    ],
                    'incomplete_tests' => [
                        [
                            'test_name' => 'Serum Electrolytes',
                            'patient_name' => 'Amina Warsame',
                            'patient_id' => 'P-401',
                            'sample_id' => 'RL-908',
                            'analyzer' => 'ISE Electrolyte Pro',
                            'reason' => 'Hemolyzed sample requiring recollection',
                            'action_taken' => 'Ward nurse notified',
                            'urgency' => 'stat',
                        ],
                    ],
                ],
                'section_g_inventory' => [
                    'received_items' => [
                        [
                            'item_name' => 'Mindray Diluent 20L Pack',
                            'category' => 'Hematology',
                            'brand' => 'Mindray',
                            'quantity' => 4,
                            'unit' => 'Can',
                            'lot_number' => 'LOT-DIL-991',
                            'supplier' => 'SomMed Diagnostics',
                            'storage_condition' => 'Room Temp',
                            'inspection_status' => 'Accepted',
                        ],
                    ],
                ],
            ],
        ]);

        // 1. Restricted non-lab user receives 403
        $this->actingAs($pharmacyUser)->get(route('lab.search.index'))->assertForbidden();

        // 2. Default Console opens with QC & Std Readings active
        $this->actingAs($labUser)->get(route('lab.search.index'))
            ->assertOk()
            ->assertSee('Laboratory Department Search Console')
            ->assertSee('Blood Glucose (Fasting / Random)');

        // 3. Close-match numeric search (0.38 finds Std Abs 0.385 without requiring exact float match)
        $numericRes = $this->actingAs($labUser)->getJson(route('lab.search.query', ['q' => '0.38']))
            ->assertOk()
            ->assertJsonPath('division', 'qc')
            ->assertJsonPath('qc_focus', 'std_readings');
        $titlesNumeric = collect($numericRes->json('results'))->pluck('title')->all();
        $this->assertContains('Blood Glucose (Fasting / Random)', $titlesNumeric);

        // 4. Typo / fuzzy close-match search ("cretnin" matches "Serum Creatinine (Jaffe Kinetic)")
        $fuzzyRes = $this->actingAs($labUser)->getJson(route('lab.search.query', ['q' => 'cretnin', 'division' => 'qc']))->assertOk();
        $titlesFuzzy = collect($fuzzyRes->json('results'))->pluck('title')->all();
        $this->assertContains('Serum Creatinine (Jaffe Kinetic)', $titlesFuzzy);

        // 5. Operations division filter finds close-matched incomplete test ("recollec" -> recollection)
        $opsRes = $this->actingAs($labUser)->getJson(route('lab.search.query', ['q' => 'recollec', 'division' => 'operations']))->assertOk();
        $opsTitles = collect($opsRes->json('results'))->pluck('title')->implode(' | ');
        $this->assertStringContainsString('Amina Warsame', $opsTitles);

        // 6. Inventory division filter finds close-matched reagents & nil stockouts ("dilunt" -> Diluent)
        $invRes = $this->actingAs($labUser)->getJson(route('lab.search.query', ['q' => 'dilunt', 'division' => 'inventory']))->assertOk();
        $invTitles = collect($invRes->json('results'))->pluck('title')->all();
        $this->assertContains('Mindray Diluent 20L Pack', $invTitles);
    }

    public function test_dashboard_lab_chart_automatically_selects_all_tests_cumulative_and_allows_specific_test_selection(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        // 1. Dashboard loads Lab chart with all tests selected in single cumulative ('total') mode
        $dashRes = $this->actingAs($admin)->get(route('dashboard'));
        $dashRes->assertOk()
            ->assertSee('All Laboratory Diagnostic Tests Volume');

        // 2. Default API call (no tests query param) returns all catalog tests and 1 cumulative dataset
        $allCatalogCount = count(LmsLabReportParserService::MASTER_TEST_CATALOG);
        $defaultJson = $this->actingAs($admin)->getJson(route('analytics.lab-tests.chart', ['period' => '1d', 'metric' => 'total']))->assertOk();
        $this->assertCount($allCatalogCount, $defaultJson->json('tests'));
        $this->assertCount(1, $defaultJson->json('timeline.datasets'));
        $this->assertSame('All Laboratory Diagnostic Tests Volume', $defaultJson->json('timeline.datasets.0.label'));

        // 3. Selecting specific tests plots only those selected tests
        $specificJson = $this->actingAs($admin)->getJson(route('analytics.lab-tests.chart', [
            'period' => '5d',
            'metric' => 'multi',
            'tests' => 'CBC,TSH',
        ]))->assertOk();
        $this->assertSame(['CBC', 'TSH'], $specificJson->json('tests'));
        $labels = collect($specificJson->json('timeline.datasets'))->pluck('label')->all();
        $this->assertSame(['CBC', 'TSH'], $labels);
    }

    public function test_submitted_reports_freeze_review_and_submit_buttons_across_all_departments_and_block_duplicate_store(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $date = now()->toDateString();

        $departments = [
            ['slug' => 'pharmacy', 'code' => 'ANL-PHM-01', 'shift' => 'Morning', 'data' => ['section_a' => ['inside_rx_count' => 10]]],
            ['slug' => 'laboratory', 'code' => 'ANL-LAB-04', 'shift' => '24-Hour Daily Summary', 'data' => ['section_a_volume' => ['total_tests' => 20]]],
            ['slug' => 'emergency', 'code' => 'ANL-ERD-02', 'shift' => 'Morning', 'data' => ['section_a' => ['total_er_visits' => 15]]],
            ['slug' => 'inpatient', 'code' => 'ANL-IPD-03', 'shift' => '24-Hour Daily Summary', 'data' => [
                'section_a_census' => [
                    'previous_admissions_a' => 10,
                    'newly_admitted_b' => 2,
                    'total_discharged_c' => 1,
                    'referred_out_d' => 0,
                    'deaths_today_e' => 0,
                    'current_admissions_f' => 11,
                    'audit_checks' => [
                        'previous_handover_verified' => true,
                        'admissions_slips_crosschecked' => true,
                        'discharge_summaries_signed' => true,
                        'mortality_certificates_logged' => true,
                    ],
                ],
                'section_c_maternity' => ['nvd_normal_delivery' => 0, 'c_section_delivery' => 0, 'newborn_male' => 0, 'newborn_female' => 0],
            ]],
            ['slug' => 'reception', 'code' => 'ANL-REC-05', 'shift' => 'Full Day', 'data' => ['section_a' => ['new_opd' => 12]]],
        ];

        foreach ($departments as $dept) {
            DailyReport::where('department', $dept['slug'])->whereDate('report_date', $date)->delete();

            $this->actingAs($admin)->post(route('reports.store'), [
                'department' => $dept['slug'],
                'form_code' => $dept['code'],
                'report_date' => $date,
                'shift' => $dept['shift'],
                'status' => 'submitted',
                'form_data' => $dept['data'],
            ])->assertSessionHasNoErrors()->assertRedirect();

            $submittedReport = DailyReport::where('department', $dept['slug'])
                ->whereDate('report_date', $date)
                ->where('shift', $dept['shift'])
                ->firstOrFail();

            // Edit view activates Update button across every department while store() still prevents duplicate creation
            $this->actingAs($admin)->get(route('reports.edit', $submittedReport))
                ->assertOk()
                ->assertSee('isEditMode: true', false)
                ->assertSee('>Update<', false);

            // Re-POSTing store() with status=submitted on same department/date/shift is blocked
            $dupRes = $this->actingAs($admin)->post(route('reports.store'), [
                'department' => $dept['slug'],
                'form_code' => $dept['code'],
                'report_date' => $date,
                'shift' => $dept['shift'],
                'status' => 'submitted',
                'form_data' => $dept['data'],
            ]);
            $dupRes->assertRedirect(route('reports.show', $submittedReport));
            $dupRes->assertSessionHas('warning');
        }
    }

    public function test_ui_ux_dashboard_water_cards_categorized_topnav_opposite_flag_overflow_guard_and_solid_brand_login(): void
    {
        // 1. Login page removes side live pulse, shows large desktop logo, mobile background logo, optional Light/Dark mode, solid logo-inherited colors, and red cursor halo
        $loginRes = $this->get(route('login'));
        $loginRes->assertOk()
            ->assertSee('desktop-large-logo-panel', false)
            ->assertSee('max-w-[380px]', false)
            ->assertSee('mobile-bg-logo', false)
            ->assertSee('login-theme-toggle', false)
            ->assertSee('--color-primary', false)
            ->assertSee('--color-accent', false)
            ->assertSee('kaafi-red-cursor-halo', false)
            ->assertDontSee('ecg-telemetry-path', false)
            ->assertDontSee('login-constellation-canvas', false);

        $admin = User::where('role', 'admin')->firstOrFail();

        // 2. Admin Dashboard renders centered categorized topnav, enlarged navbar logo, single opposite-language flag switcher, overflow-x-clip, expandable station water cards, and global red cursor halo
        $dashRes = $this->actingAs($admin)->get(route('dashboard'));
        $dashRes->assertOk()
            ->assertSee('Reports &amp; Audit', false)
            ->assertSee('hidden lg:flex items-center justify-center gap-1 shrink-0', false)
            ->assertSee('data-station-card="1"', false)
            ->assertSee('overflow-x-clip', false)
            ->assertSee('dashboard-kpi-grid', false)
            ->assertSee('water-modal-backdrop', false)
            ->assertSee('dashboard-card-expand', false)
            ->assertSee('kaafi-red-cursor-halo', false)
            ->assertSee('Switch language to Af-Soomaali', false)
            ->assertSee('#4189DD', false);

        // 3. Department create form roots also enforce overflow-x-clip
        $labDate = now()->subDays(14)->toDateString();
        DailyReport::where('department', 'laboratory')->whereDate('report_date', $labDate)->delete();
        $labFormRes = $this->actingAs($admin)->get(route('reports.create', ['department' => 'laboratory', 'date' => $labDate]));
        $labFormRes->assertOk()
            ->assertSee('w-full min-w-0 overflow-x-clip', false);
    }

    public function test_structured_a4_vector_pdf_renderer_formats_tables_banners_and_strips_no_print_across_all_departments(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $hospital = HospitalSetting::current();
        $pdfService = app(PdfGeneratorService::class);
        $date = now()->subDays(16)->toDateString();

        $departments = [
            ['slug' => 'pharmacy', 'code' => 'ANL-PHM-01', 'shift' => 'Morning', 'data' => ['section_a' => ['inside_rx_count' => 14, 'outside_rx_count' => 3, 'total_served_rx' => 17, 'total_dispensed_value' => 310.5]]],
            ['slug' => 'laboratory', 'code' => 'ANL-LAB-04', 'shift' => '24-Hour Daily Summary', 'data' => ['section_a_volume' => ['opd_patients' => 5, 'opd_tests' => 33, 'total_patients' => 5, 'total_tests' => 33], 'section_c_benches_and_quality' => ['haematology' => 12, 'biochemistry' => 21, 'tests' => [['test_name' => 'CBC', 'lab_type' => 'haematology', 'count' => 12]]]]],
            ['slug' => 'emergency', 'code' => 'ANL-ERD-02', 'shift' => 'Morning', 'data' => ['section_a' => ['total_er_visits' => 22, 'admitted_to_ipd' => 4]]],
            ['slug' => 'inpatient', 'code' => 'ANL-IPD-03', 'shift' => '24-Hour Daily Summary', 'data' => ['section_a_census' => ['previous_admissions_a' => 18, 'newly_admitted_b' => 4, 'total_discharged_c' => 2, 'referred_out_d' => 0, 'deaths_today_e' => 0, 'current_admissions_f' => 20, 'audit_checks' => ['previous_handover_verified' => true, 'admissions_slips_crosschecked' => true, 'discharge_summaries_signed' => true, 'mortality_certificates_logged' => true]]]],
            ['slug' => 'reception', 'code' => 'ANL-REC-05', 'shift' => 'Full Day', 'data' => ['section_a' => ['new_opd_registrations' => 19, 'outside_walkins' => 4]]],
        ];

        foreach ($departments as $dept) {
            DailyReport::where('department', $dept['slug'])->whereDate('report_date', $date)->delete();

            $report = DailyReport::create([
                'department' => $dept['slug'],
                'report_date' => $date,
                'shift' => $dept['shift'],
                'form_code' => $dept['code'],
                'lead_staff_name' => $admin->name,
                'status' => 'submitted',
                'created_by' => $admin->id,
                'submitted_by' => $admin->id,
                'submitted_at' => now(),
                'form_data' => $dept['data'],
            ]);

            $deptForm = DepartmentForm::forSlug($dept['slug']);
            $html = view('reports.print', [
                'report' => $report,
                'hospital' => $hospital,
                'departmentForm' => $deptForm,
                'downloadMeta' => [
                    'downloaded_by' => $admin->name,
                    'downloaded_at' => now()->format('Y-m-d H:i:s'),
                    'user_role' => $admin->role,
                ],
            ])->render();

            $pdf = $pdfService->renderStructuredA4Pdf($html);
            $this->assertTrue(str_starts_with($pdf, '%PDF-1.4'));
            $this->assertStringContainsString('/BaseFont /Helvetica-Bold', $pdf);
            $this->assertStringContainsString(' re ', $pdf); // Vector boxes & shaded section/table headers
            $this->assertStringContainsString('Page 1 of ', $pdf);
            $this->assertStringNotContainsString('Download PDF', $pdf); // .no-print toolbar removed
            $this->assertStringNotContainsString('Print / Save as PDF', $pdf);
            $this->assertStringNotContainsString('&bull', $pdf); // Clean decoded entities
            $this->assertStringNotContainsString('&amp', $pdf);

            $downloadRes = $this->actingAs($admin)->get(route('reports.download', $report));
            $downloadRes->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertTrue(str_starts_with((string) $downloadRes->getContent(), '%PDF-'));
        }
    }

    public function test_lab_edit_history_filters_noisy_catalog_keys_and_renders_compact_collapsible_drawer(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $date = now()->subDays(19)->toDateString();
        DailyReport::where('department', 'laboratory')->whereDate('report_date', $date)->delete();

        $report = DailyReport::create([
            'department' => 'laboratory',
            'report_date' => $date,
            'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-LAB-04',
            'lead_staff_name' => $admin->name,
            'status' => 'submitted',
            'created_by' => $admin->id,
            'submitted_by' => $admin->id,
            'submitted_at' => now(),
            'form_data' => [
                'section_a_volume' => ['opd_patients' => 5, 'opd_tests' => 12, 'total_patients' => 5, 'total_tests' => 12],
                '_field_edit_history' => [
                    [
                        'edited_at' => 'Dec 02, 2026 03:00',
                        'edited_by' => $admin->name,
                        'changes' => [
                            'section_a_volume.opd_patients' => ['previous' => '4', 'current' => '5'],
                            'section_c_benches_and_quality.tests.0.test_name' => ['previous' => '(empty)', 'current' => 'CBC'],
                            'section_c_benches_and_quality.tests.0.lab_type' => ['previous' => '(empty)', 'current' => 'haematology'],
                            'section_c_benches_and_quality.tests.0.count' => ['previous' => '(empty)', 'current' => '0'],
                            'section_f_quality_control.calibrations.0.test_name' => ['previous' => '(empty)', 'current' => 'Glucose'],
                        ],
                    ],
                ],
            ],
        ]);

        $history = app(ReportEditHistoryService::class)->buildFieldEditHistory($report, $admin);
        $this->assertSame(1, $history['total_edited_fields']);
        $this->assertArrayHasKey('form_data.section_a_volume.opd_patients', $history['fields']);

        $this->actingAs($admin)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Field Edit History')
            ->assertSee('Inspect All 1 Changes')
            ->assertSee('<script type="application/json" id="report-edit-history-json">', false)
            ->assertDontSee('items: [{', false)
            ->assertSee('items: [],', false)
            ->assertSee('max-h-80 overflow-y-auto', false);
    }

    public function test_bilingual_translation_modules_cover_all_departments_and_login_flag_toggle(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Switch language to Af-Soomaali', false);

        foreach ([
            'resources/js/i18n/core.js',
            'resources/js/i18n/pharmacy.js',
            'resources/js/i18n/departments.js',
            'resources/js/i18n/translator.js',
        ] as $relPath) {
            $this->assertFileExists(base_path($relPath));
        }

        $appJs = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('KaafiI18n', $appJs);
        $this->assertStringContainsString('applyTranslationsToTree', $appJs);

        $deptsJs = (string) file_get_contents(resource_path('js/i18n/departments.js'));
        $this->assertStringContainsString('emergencyPhrases', $deptsJs);
        $this->assertStringContainsString('inpatientPhrases', $deptsJs);
        $this->assertStringContainsString('laboratoryPhrases', $deptsJs);

        $pharmJs = (string) file_get_contents(resource_path('js/i18n/pharmacy.js'));
        $this->assertStringContainsString('pharmacyPhrases', $pharmJs);
        $this->assertStringContainsString('receptionPhrases', $pharmJs);
    }

    public function test_emergency_and_ipd_shift_timings_and_minimalist_headers_across_departments(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        // Emergency: Shift A (08:00-22:00), Shift B (22:00-08:00)
        $this->assertSame('Shift A', DailyReport::determineCurrentShift(now()->setTime(8, 0), 'emergency'));
        $this->assertSame('Shift A', DailyReport::determineCurrentShift(now()->setTime(21, 59), 'emergency'));
        $this->assertSame('Shift B', DailyReport::determineCurrentShift(now()->setTime(22, 0), 'emergency'));
        $this->assertSame('Shift B', DailyReport::determineCurrentShift(now()->setTime(7, 59), 'emergency'));

        // Inpatient: Shift A (07:30-19:30), Shift B (19:30-07:30)
        $this->assertSame('Shift A', DailyReport::determineCurrentShift(now()->setTime(7, 30), 'inpatient'));
        $this->assertSame('Shift A', DailyReport::determineCurrentShift(now()->setTime(19, 29), 'inpatient'));
        $this->assertSame('Shift B', DailyReport::determineCurrentShift(now()->setTime(19, 30), 'inpatient'));
        $this->assertSame('Shift B', DailyReport::determineCurrentShift(now()->setTime(7, 29), 'inpatient'));

        // Emergency form renders updated shift timings and hides Mode B by default
        $erPage = $this->actingAs($admin)->get(route('reports.create', ['department' => 'emergency', 'date' => '2026-12-03']));
        $erPage->assertOk()
            ->assertSee('Shift A (8:00 AM - 10:00 PM)')
            ->assertSee('Shift B (10:00 PM - 8:00 AM)')
            ->assertDontSee('Mode B: Guided Form');

        // IPD form renders updated 7:30 shift timings and hides Mode B by default
        $ipdPage = $this->actingAs($admin)->get(route('reports.create', ['department' => 'inpatient', 'date' => '2026-12-03']));
        $ipdPage->assertOk()
            ->assertSee('Shift A (7:30 AM - 7:30 PM)')
            ->assertSee('Shift B (7:30 PM - 7:30 AM)')
            ->assertDontSee('Mode B: Guided Form');

        // Admin Settings UI exposes per-department Mode B toggles
        $this->actingAs($admin)->get(route('settings.hospital.edit'))
            ->assertOk()
            ->assertSee('Department Entry Modes (Mode B: Guided Form)');

        // Enable Mode B selectively for Emergency via Department Form Settings
        $erForm = DepartmentForm::forSlug('emergency');
        $this->actingAs($admin)->put(route('settings.forms.update', $erForm), [
            'cadence' => 'shift_based',
            'enable_mode_b' => '1',
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('reports.create', ['department' => 'emergency', 'date' => '2026-12-03']))
            ->assertOk()
            ->assertSee('Mode B: Guided Form');
    }

    public function test_ipd_nil_items_catalog_autosave_and_report_pdf_export(): void
    {
        $ipdUser = User::factory()->create(['department' => 'inpatient', 'role' => 'department_supervisor']);
        $targetDate = '2026-12-04';
        DailyReport::where('department', 'inpatient')->whereDate('report_date', $targetDate)->delete();

        // 1. Saving a NIL item + unit via IPD dropdown-options endpoint stores it for reusable selection
        $this->actingAs($ipdUser)
            ->postJson(route('reports.ipd.dropdown-options'), [
                'item' => 'IV Cannula 20G',
                'unit' => 'Box',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('item', 'IV Cannula 20G')
            ->assertJsonPath('unit', 'Box');

        // 2. Autosave / store an IPD report with NIL items (both preset & custom) updates catalog with latest units
        $this->actingAs($ipdUser)
            ->post(route('reports.store'), [
                'department' => 'inpatient',
                'form_code' => 'ANL-IPD-03',
                'report_date' => $targetDate,
                'shift' => 'Shift A',
                'status' => 'submitted',
                'form_data' => [
                    'header' => ['total_active_beds' => 60],
                    'section_a_census' => [
                        'previous_admissions_a' => 10,
                        'newly_admitted_from_er' => 2,
                        'newly_admitted_from_opd' => 0,
                        'newly_admitted_b' => 2,
                        'discharged_recovered_c1' => 1,
                        'discharged_dama_c2' => 0,
                        'total_discharged_c' => 1,
                        'deaths_today_e' => 0,
                        'current_admissions_f' => 11,
                        'total_patient_bed_days' => 15,
                        'audit_checks' => [
                            'previous_handover_verified' => true,
                            'admissions_slips_crosschecked' => true,
                            'discharge_summaries_signed' => true,
                            'mortality_certificates_logged' => true,
                        ],
                    ],
                    'section_c_maternity' => [
                        'nvd_normal_delivery' => 0,
                        'c_section_delivery' => 0,
                        'general_surgery' => 0,
                        'ophthalmology_surgery' => 0,
                        'orthopedic_surgery' => 0,
                        'gynecology_operation' => 0,
                        'newborn_male' => 0,
                        'newborn_female' => 0,
                        'nicu_admissions' => 0,
                        'total_maternity_and_ot' => 0,
                    ],
                    'section_d_nil_items' => [
                        'items' => [
                            ['item' => 'IV Cannula 20G', 'unit' => 'Box', 'qty' => 4],
                            ['item' => 'Normal Saline 0.9% 500ml', 'unit' => 'Carton', 'qty' => 6],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $report = DailyReport::where('department', 'inpatient')->whereDate('report_date', $targetDate)->firstOrFail();

        // 3. Report show & A4 print display Section D NIL items & readable Shift A hours
        $this->actingAs($ipdUser)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Shift A (7:30 AM - 7:30 PM)')
            ->assertSee('Section D — IPD NIL / Out-of-Stock Items Register')
            ->assertSee('IV Cannula 20G')
            ->assertSee('Normal Saline 0.9% 500ml')
            ->assertSee('Carton');

        $this->actingAs($ipdUser)->get(route('reports.print', $report))
            ->assertOk()
            ->assertSee('Shift A (7:30 AM - 7:30 PM)')
            ->assertSee('Section D — IPD NIL / Out-of-Stock Items Register')
            ->assertSee('IV Cannula 20G')
            ->assertSee('Normal Saline 0.9% 500ml')
            ->assertSee('Carton');

        // 4. Downloadable PDF succeeds cleanly
        $pdfRes = $this->actingAs($ipdUser)->get(route('reports.download', $report));
        $pdfRes->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(str_starts_with((string) $pdfRes->getContent(), '%PDF-'));

        // 5. Next day IPD create page loads both items & units in reusable catalog for one-click selection
        $nextDayCreate = $this->actingAs($ipdUser)->get(route('reports.create', ['department' => 'inpatient', 'date' => '2026-12-05']));
        $nextDayCreate->assertOk()
            ->assertSee('IV Cannula 20G')
            ->assertSee('Normal Saline 0.9% 500ml')
            ->assertSee('Carton');
    }

    public function test_lab_operations_includes_centrifuge_expanded_options_and_custom_typed_autosave_persistence(): void
    {
        $labUser = User::factory()->create(['department' => 'laboratory', 'role' => 'department_supervisor']);
        $targetDate = '2026-12-06';
        DailyReport::where('department', 'laboratory')->whereDate('report_date', $targetDate)->delete();

        // 1. Operations page renders Centrifuge instrument, expanded Status & Action Required lists, and custom typing controls
        $labCreate = $this->actingAs($labUser)->get(route('reports.create', ['department' => 'laboratory', 'date' => $targetDate]));
        $labCreate->assertOk()
            ->assertSee('Centrifuge')
            ->assertSee('Pending Centrifuge Spin')
            ->assertSee('Pending Reagent / Calibration')
            ->assertSee('Re-spin sample in Centrifuge and separate serum/plasma')
            ->assertSee('+ Type Custom Status...')
            ->assertSee('+ Type Custom Action...')
            ->assertSee('+ Type Issue / Error Code...')
            ->assertSee('saveOpsCustomValue');

        // 2. Typing custom status, action_required, and equipment issue persists to reusable lab dropdown_options
        $this->actingAs($labUser)
            ->postJson(route('reports.lab.dropdown-options'), [
                'type' => 'incomplete_statuses',
                'value' => 'Awaiting Second Centrifuge Spin',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($labUser)
            ->postJson(route('reports.lab.dropdown-options'), [
                'type' => 'equipment_issues',
                'value' => 'E-42 Rotor Speed Sensor Fault',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        // 3. Submitting the report syncs custom typed Lab Operations values into DepartmentForm for future selection (autosave never does)
        $this->actingAs($labUser)
            ->post(route('reports.store'), [
                'status' => 'submitted',
                'department' => 'laboratory',
                'report_date' => $targetDate,
                'shift' => '24-Hour Daily Summary',
                'form_code' => 'ANL-LAB-04',
                'form_data' => [
                    'section_a_volume' => ['opd_patients' => 1, 'opd_tests' => 2, 'total_patients' => 1, 'total_tests' => 2],
                    'section_e_lab_operations' => [
                        'incomplete_tests' => [
                            [
                                'patient_id' => 'P-9012',
                                'sample_id' => 'RL-9012',
                                'test_name' => 'Serum Creatinine',
                                'bench' => 'Biochemistry',
                                'reason' => 'Lipemic sample needs high-speed spin',
                                'status' => 'Awaiting Second Centrifuge Spin',
                                'action_required' => 'Spin at 4000 RPM for 10 min and re-separate serum',
                            ],
                        ],
                        'equipment_troubleshooting' => [
                            [
                                'equipment_name' => 'Centrifuge',
                                'issue_description' => 'E-42 Rotor Speed Sensor Fault',
                                'troubleshooting_action' => 'Checked rotor tach sensor and restarted spin test',
                                'status' => 'Intermittent / Monitoring',
                                'engineer_notified' => 'Yes - Ticket Raised',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $labForm = DepartmentForm::forSlug('laboratory')->fresh();
        $opts = $labForm->dropdown_options ?? [];
        $this->assertContains('Centrifuge', $opts['analyzers'] ?? []);
        $this->assertContains('Awaiting Second Centrifuge Spin', $opts['incomplete_statuses'] ?? []);
        $this->assertContains('Spin at 4000 RPM for 10 min and re-separate serum', $opts['action_required_options'] ?? []);
        $this->assertContains('E-42 Rotor Speed Sensor Fault', $opts['equipment_issues'] ?? []);

        // 4. Subsequent day loads all custom typed options automatically
        $nextDayLab = $this->actingAs($labUser)->get(route('reports.create', ['department' => 'laboratory', 'date' => '2026-12-07']));
        $nextDayLab->assertOk()
            ->assertSee('Awaiting Second Centrifuge Spin')
            ->assertSee('Spin at 4000 RPM for 10 min and re-separate serum')
            ->assertSee('E-42 Rotor Speed Sensor Fault');
    }

    public function test_weekly_lab_inventory_checkup_sync_expiry_restock_alerts_and_dashboards(): void
    {
        $admin = User::create([
            'name' => 'Hospital Admin',
            'email' => 'inv-admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $labUser = User::create([
            'name' => 'Lab Lead Tech',
            'email' => 'inv-lab@example.com',
            'password' => bcrypt('password'),
            'role' => 'staff',
            'department' => 'laboratory',
            'is_active' => true,
        ]);

        $pharmacyUser = User::create([
            'name' => 'Pharmacy User',
            'email' => 'inv-pharm@example.com',
            'password' => bcrypt('password'),
            'role' => 'staff',
            'department' => 'pharmacy',
            'is_active' => true,
        ]);

        $expiringSoonDate = Carbon::today()->addDays(25)->toDateString();
        $expiredDate = Carbon::today()->subDays(5)->toDateString();
        $healthyDate = Carbon::today()->addMonths(6)->toDateString();

        // 0. A draft autosave of the same data must NOT create inventory items
        $this->actingAs($labUser)
            ->postJson(route('reports.autosave'), [
                'has_user_changes' => true,
                'department' => 'laboratory',
                'report_date' => Carbon::today()->subDay()->toDateString(),
                'shift' => '24-Hour Daily Summary',
                'form_code' => 'ANL-LAB-04',
                'form_data' => [
                    'section_g_inventory_supplies' => [
                        'received_items' => [
                            ['item_name' => 'Half Typed Reag', 'lot_number' => 'X1', 'expiry_date' => $expiringSoonDate, 'qty_received' => 3],
                        ],
                    ],
                ],
            ])
            ->assertOk();
        $this->assertNull(LabInventoryItem::where('item_name', 'Half Typed Reag')->first());

        // 1. Submitting supply in Lab Section G automatically adds it to the Weekly Inventory Checklist (autosaved drafts do not)
        $this->actingAs($labUser)
            ->post(route('reports.store'), [
                'status' => 'submitted',
                'department' => 'laboratory',
                'report_date' => Carbon::today()->toDateString(),
                'shift' => '24-Hour Daily Summary',
                'form_code' => 'ANL-LAB-04',
                'lead_staff_name' => 'Lab Lead Tech',
                'form_data' => [
                    'section_g_inventory_supplies' => [
                        'received_items' => [
                            [
                                'item_name' => 'Mindray BC-5000 Diluent',
                                'category' => 'Hematology Reagents',
                                'brand' => 'Mindray',
                                'unit' => 'Container',
                                'lot_number' => 'DIL-101',
                                'expiry_date' => $expiringSoonDate,
                                'qty_received' => 10,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $diluentItem = LabInventoryItem::where('item_name', 'Mindray BC-5000 Diluent')->first();
        $this->assertNotNull($diluentItem);
        $this->assertEquals('section_g', $diluentItem->source);
        $this->assertEquals(10.0, (float) $diluentItem->baseline_quantity);

        // 2. Add direct checklist items for low-stock (<=20%) and expired detection
        $this->actingAs($labUser)
            ->post(route('lab.inventory-checkup.items.store'), [
                'item_name' => 'Glucose Enzymatic Kit',
                'category' => 'Clinical Chemistry Reagents',
                'brand' => 'Human',
                'unit' => 'Kit',
                'lot_number' => 'GLU-202',
                'expiry_date' => $healthyDate,
                'baseline_quantity' => 10,
                'current_quantity' => 2, // 20.0% -> triggers resupply/order alert
            ])
            ->assertRedirect(route('lab.inventory-checkup.index'));

        $this->actingAs($labUser)
            ->post(route('lab.inventory-checkup.items.store'), [
                'item_name' => 'Expired Calibrator Vial',
                'category' => 'Controls & Calibrators',
                'unit' => 'Vial',
                'lot_number' => 'CAL-000',
                'expiry_date' => $expiredDate,
                'baseline_quantity' => 5,
                'current_quantity' => 4, // 80.0% stock, but expired
            ])
            ->assertRedirect(route('lab.inventory-checkup.index'));

        // 3. Unauthorized department users are blocked (403)
        $this->actingAs($pharmacyUser)
            ->get(route('lab.inventory-checkup.index'))
            ->assertForbidden();

        // 4. Both Lab Dashboard and Admin Dashboard surface live inventory & alert metrics
        $this->actingAs($labUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Lab Weekly Inventory Checkup')
            ->assertSee('Mindray BC-5000 Diluent')
            ->assertSee('Glucose Enzymatic Kit')
            ->assertSee('Expired Calibrator Vial');

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Lab Weekly Inventory Checkup')
            ->assertSee('Glucose Enzymatic Kit')
            ->assertSee('Expired Calibrator Vial');

        // 5. Submit Weekly Checkup Report verifying all items and adjusting diluent down to 15%
        $glucoseItem = LabInventoryItem::where('item_name', 'Glucose Enzymatic Kit')->firstOrFail();
        $expiredItem = LabInventoryItem::where('item_name', 'Expired Calibrator Vial')->firstOrFail();

        $storeResp = $this->actingAs($labUser)
            ->post(route('lab.inventory-checkup.store'), [
                'checkup_date' => Carbon::today()->toDateString(),
                'week_label' => 'Week Test Routine Check',
                'lead_staff_name' => 'Lab Lead Tech',
                'notes' => 'Quarantined expired vial and raised PO for low stock.',
                'entries' => [
                    [
                        'inventory_item_id' => $diluentItem->id,
                        'item_name' => $diluentItem->item_name,
                        'unit' => 'Container',
                        'lot_number' => 'DIL-101',
                        'expiry_date' => $expiringSoonDate,
                        'baseline_quantity' => 10,
                        'current_quantity' => 1.5, // 15% -> low_restock + <2 months expiry
                        'is_verified' => '1',
                        'remarks' => 'Order diluent replacement',
                    ],
                    [
                        'inventory_item_id' => $glucoseItem->id,
                        'item_name' => $glucoseItem->item_name,
                        'unit' => 'Kit',
                        'lot_number' => 'GLU-202',
                        'expiry_date' => $healthyDate,
                        'baseline_quantity' => 10,
                        'current_quantity' => 2, // 20% -> low_restock
                        'is_verified' => '1',
                        'remarks' => 'Resupply PO needed',
                    ],
                    [
                        'inventory_item_id' => $expiredItem->id,
                        'item_name' => $expiredItem->item_name,
                        'unit' => 'Vial',
                        'lot_number' => 'CAL-000',
                        'expiry_date' => $expiredDate,
                        'baseline_quantity' => 5,
                        'current_quantity' => 4,
                        'is_verified' => '1',
                        'remarks' => 'Removed expired batch',
                    ],
                ],
            ]);

        $checkup = LabInventoryCheckup::first();
        $this->assertNotNull($checkup);
        $storeResp->assertRedirect(route('lab.inventory-checkup.show', $checkup));

        $this->assertEquals(3, $checkup->total_items_checked);
        $this->assertEquals(3, $checkup->verified_items_count);
        $this->assertEquals(1, $checkup->expired_count);
        $this->assertEquals(1, $checkup->expiring_soon_count);
        $this->assertEquals(2, $checkup->low_stock_count);

        // 6. Weekly Checkup detail, A4 print, and vector PDF download all work
        $this->actingAs($admin)
            ->get(route('lab.inventory-checkup.show', $checkup))
            ->assertOk()
            ->assertSee($checkup->report_code)
            ->assertSee('Week Test Routine Check');

        $this->actingAs($labUser)
            ->get(route('lab.inventory-checkup.print', $checkup))
            ->assertOk()
            ->assertSee('ANL-INV-W');

        $pdfResponse = $this->actingAs($labUser)
            ->get(route('lab.inventory-checkup.download', $checkup));

        $pdfResponse->assertOk();
        $this->assertStringStartsWith('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());
    }

    public function test_editing_submitted_and_approved_reports_update_button_and_admin_approval_workflow(): void
    {
        $admin = User::create([
            'name' => 'Hospital Admin',
            'email' => 'upd-admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $pharmUser = User::create([
            'name' => 'Pharmacy Staff',
            'email' => 'upd-pharm@example.com',
            'password' => bcrypt('password'),
            'role' => 'staff',
            'department' => 'pharmacy',
            'is_active' => true,
        ]);

        $today = Carbon::today()->toDateString();

        // 1. Create submitted report
        $this->actingAs($pharmUser)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => $today,
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['inside_rx_count' => 20, 'outside_rx_count' => 5, 'total_served_rx' => 25, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect();

        $report = DailyReport::where('department', 'pharmacy')->whereDate('report_date', $today)->firstOrFail();

        // 2. Edit view on submitted report enables active Update button and saves edits immediately
        $this->actingAs($pharmUser)->get(route('reports.edit', $report))
            ->assertOk()
            ->assertSee('isEditMode: true', false)
            ->assertSee('>Update<', false);

        $this->actingAs($pharmUser)->put(route('reports.update', $report), [
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['inside_rx_count' => 30, 'outside_rx_count' => 5, 'total_served_rx' => 35, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect(route('reports.show', $report));

        $report->refresh();
        $this->assertEquals(30, (int) ($report->form_data['section_a']['inside_rx_count'] ?? 0));
        $this->assertEquals('submitted', $report->status);

        // 3. Admin approves report
        $this->actingAs($admin)->post(route('reports.approve', $report))->assertRedirect();
        $report->refresh();
        $this->assertEquals('approved', $report->status);

        // 4. Department staff can still open Edit on an approved report, seeing Approval warning;
        // submitting an edit stores Pending Update and keeps OLD approved records unchanged
        $this->actingAs($pharmUser)->get(route('reports.edit', $report))
            ->assertOk()
            ->assertSee('Submit Update (Approval)');

        $this->actingAs($pharmUser)->put(route('reports.update', $report), [
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['inside_rx_count' => 99, 'outside_rx_count' => 5, 'total_served_rx' => 104, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect(route('reports.show', $report));

        $report->refresh();
        $this->assertTrue((bool) $report->has_pending_update);
        $this->assertEquals(30, (int) ($report->form_data['section_a']['inside_rx_count'] ?? 0), 'Old approved record must remain unchanged until Admin approves.');

        // Admin rejects -> keeps old approved records untouched
        $this->actingAs($admin)->post(route('reports.reject-update', $report))->assertRedirect();
        $report->refresh();
        $this->assertFalse((bool) $report->has_pending_update);
        $this->assertEquals(30, (int) ($report->form_data['section_a']['inside_rx_count'] ?? 0));

        // Staff submits new pending update -> Admin sees diff on Show page and Approves Update -> live records updated
        $this->actingAs($pharmUser)->put(route('reports.update', $report), [
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['inside_rx_count' => 77, 'outside_rx_count' => 5, 'total_served_rx' => 82, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect(route('reports.show', $report));

        $this->actingAs($admin)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Pending Update Awaiting Admin Approval')
            ->assertSee('Approve &amp; Apply Update', false);

        $this->actingAs($admin)->post(route('reports.approve-update', $report))->assertRedirect();
        $report->refresh();
        $this->assertFalse((bool) $report->has_pending_update);
        $this->assertEquals('approved', $report->status);
        $this->assertEquals(77, (int) ($report->form_data['section_a']['inside_rx_count'] ?? 0));
    }

    public function test_lab_nil_items_and_ordered_supply_waiting_list_mark_supplied_with_lot_and_expiry_and_1m_chart_default(): void
    {
        $labUser = User::create([
            'name' => 'Lab Staff Member',
            'email' => 'nil-lab@example.com',
            'password' => bcrypt('password'),
            'role' => 'staff',
            'department' => 'laboratory',
            'is_active' => true,
        ]);

        $today = Carbon::today()->toDateString();

        // 1. Submitting a NIL item in Lab Section D automatically creates a WAITING order on the supply list
        $this->actingAs($labUser)
            ->post(route('reports.store'), [
                'status' => 'submitted',
                'department' => 'laboratory',
                'report_date' => $today,
                'shift' => '24-Hour Daily Summary',
                'form_code' => 'ANL-LAB-04',
                'lead_staff_name' => 'Lab Staff Member',
                'form_data' => [
                    'section_d_nil_items' => [
                        'items' => [
                            [
                                'item_name' => 'Troponin I Rapid Kit',
                                'bench' => 'Serology / Immunology',
                                'reason' => 'Zero balance during shift',
                                'expected_restock' => '2026-12-06',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $order = LabInventorySupplyOrder::where('item_name', 'Troponin I Rapid Kit')->first();
        $this->assertNotNull($order);
        $this->assertEquals('waiting', $order->status);
        $this->assertEquals('nil_report', $order->source);

        // 2. Lab staff can see the NIL waiting item inside Checkup page AND inside the daily Lab form
        $this->actingAs($labUser)
            ->get(route('lab.inventory-checkup.index'))
            ->assertOk()
            ->assertSee('Troponin I Rapid Kit')
            ->assertSee('WAITING');

        $labReport = DailyReport::where('department', 'laboratory')->whereDate('report_date', $today)->firstOrFail();
        $this->actingAs($labUser)
            ->get(route('reports.edit', $labReport))
            ->assertOk()
            ->assertSee('NIL &amp; Ordered Supplies Status', false)
            ->assertSee('Troponin I Rapid Kit');

        // 3. Marking item as Received with Lot # and Expiry updates status to SUPPLIED & syncs live Inventory Checklist
        $futureExpiry = Carbon::today()->addMonths(8)->toDateString();
        $this->actingAs($labUser)
            ->post(route('lab.inventory-checkup.supply-orders.receive', $order), [
                'received_quantity' => 12,
                'lot_number' => 'TROP-909',
                'expiry_date' => $futureExpiry,
                'supplied_by' => 'Lab Staff Member',
            ])
            ->assertRedirect();

        $order->refresh();
        $this->assertEquals('supplied', $order->status);
        $this->assertEquals('TROP-909', $order->lot_number);
        $this->assertEquals(12.0, (float) $order->received_quantity);

        $invItem = LabInventoryItem::where('item_name', 'Troponin I Rapid Kit')->first();
        $this->assertNotNull($invItem);
        $this->assertEquals('TROP-909', $invItem->lot_number);
        $this->assertEquals(12.0, (float) $invItem->current_quantity);

        // 4. Lab dashboard diagnostic chart defaults to 1m (1 Month) instead of 1d
        $dashRes = $this->actingAs($labUser)->get(route('dashboard'));
        $dashRes->assertOk()
            ->assertSee('"period":"1m"', false);
    }

    public function test_stealth_superadmin_reports_as_mohammad_sulieman_instead_of_muse(): void
    {
        User::firstOrCreate(
            ['email' => 'muse@kaafihospitals.org'],
            [
                'name' => 'Muse (Hospital Administrator)',
                'password' => bcrypt('password'),
                'role' => 'admin',
                'is_stealth' => false,
                'is_active' => true,
            ]
        );

        $superAdmin = User::firstOrCreate(
            ['email' => 'superadmin@kaafi.org'],
            [
                'name' => 'Super Administrator',
                'password' => bcrypt('password'),
                'role' => 'admin',
                'is_stealth' => true,
                'is_active' => true,
            ]
        );

        $today = Carbon::today()->toDateString();

        // 1. Opening a department form as stealth superadmin displays Mohammad Sulieman (never Muse)
        $this->actingAs($superAdmin)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $today]))
            ->assertOk()
            ->assertSee('Mohammad Sulieman')
            ->assertDontSee('Muse (Hospital Administrator)')
            ->assertDontSee('Mohamed Abdi Muse');

        // 2. Submitting & approving a report as stealth superadmin attributes lead, submitter, and auditor to Mohammad Sulieman
        $this->actingAs($superAdmin)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => $today,
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['inside_rx_count' => 14, 'outside_rx_count' => 2, 'total_served_rx' => 16, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect();

        $report = DailyReport::where('department', 'pharmacy')->whereDate('report_date', $today)->firstOrFail();
        $this->actingAs($superAdmin)->post(route('reports.approve', $report))->assertRedirect();
        $report->refresh();

        $this->assertEquals('Mohammad Sulieman', $report->lead_staff_name);
        $this->assertEquals('Mohammad Sulieman', $report->submitter_name);
        $this->assertEquals('Mohammad Sulieman', $report->auditor_name);

        // 3. If a non-stealth Mohammad Sulieman user exists, resolves to that account cleanly
        $msUser = User::create([
            'name' => 'Mohammad Sulieman Ibrahim',
            'email' => 'analytics@kaafihospitals.org',
            'password' => bcrypt('password'),
            'role' => 'analytics_officer',
            'is_stealth' => false,
            'is_active' => true,
        ]);

        $this->assertSame($msUser->id, $superAdmin->resolvePublicActorId());
        $this->assertSame('Mohammad Sulieman Ibrahim', $superAdmin->resolvePublicActorName());

        // 4. Zero-downtime self-heal: if pending-update columns are missing prior to migration, PUT update adds them safely
        Schema::table('daily_reports', function ($table): void {
            $table->dropIndex(['has_pending_update']);
            $table->dropColumn(['has_pending_update', 'pending_update_data', 'pending_update_meta']);
        });
        $this->assertFalse(Schema::hasColumn('daily_reports', 'has_pending_update'));

        $this->actingAs($msUser)->put(route('reports.update', $report), [
            'shift' => 'Morning',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['inside_rx_count' => 18, 'outside_rx_count' => 2, 'total_served_rx' => 20, 'total_unserved_patients' => 0],
                'section_b_doctors' => [],
                'section_c_root_causes' => ['price' => 0, 'stockout' => 0, 'brand_unavailable' => 0, 'did_not_present' => 0, 'long_waiting' => 0, 'other' => 0],
            ],
        ])->assertRedirect(route('reports.show', $report));

        $this->assertTrue(Schema::hasColumn('daily_reports', 'has_pending_update'));
    }

    public function test_all_departments_24h_shift_schedules_auto_sum_and_smart_merge_preventing_double_counting(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $today = Carbon::today()->toDateString();

        // Clean slate for target date
        DailyReport::whereDate('report_date', $today)->delete();

        // 1. Verify exact shift options & timings in every department form
        $this->actingAs($admin)->get(route('reports.create', ['department' => 'laboratory', 'date' => $today]))
            ->assertOk()
            ->assertSee('Shift A (7:30 AM - 12:00 PM | On-Call 12:00 PM - 3:00 PM)')
            ->assertSee('Shift B (4:00 PM - 8:30 PM)')
            ->assertSee('Night Shift (8:30 PM - 7:30 AM)')
            ->assertSee('24-Hour Daily Summary (24 Hours)');

        $this->actingAs($admin)->get(route('reports.create', ['department' => 'reception', 'date' => $today]))
            ->assertOk()
            ->assertSee('Morning Shift (8:00 AM - 3:00 PM)')
            ->assertSee('Afternoon Shift (3:30 PM - 9:30 PM)')
            ->assertSee('Night Shift (9:30 PM - 7:30 AM)')
            ->assertSee('24-Hour Daily Summary (24 Hours)');

        $this->actingAs($admin)->get(route('reports.create', ['department' => 'pharmacy', 'date' => $today]))
            ->assertOk()
            ->assertSee('24-Hour Daily Summary (24 Hours)');

        $this->actingAs($admin)->get(route('reports.create', ['department' => 'emergency', 'date' => $today]))
            ->assertOk()
            ->assertSee('Shift A (8:00 AM - 10:00 PM)')
            ->assertSee('Shift B (10:00 PM - 8:00 AM)')
            ->assertSee('24-Hour Daily Summary (24 Hours)');

        $this->actingAs($admin)->get(route('reports.create', ['department' => 'inpatient', 'date' => $today]))
            ->assertOk()
            ->assertSee('Shift A (7:30 AM - 7:30 PM)')
            ->assertSee('Shift B (7:30 PM - 7:30 AM)')
            ->assertSee('24-Hour Daily Summary (7:30 AM - 7:30 AM)');

        // 2. Log multiple individual shifts ONLY (no 24-Hour report) across all 5 departments -> auto SUM
        DailyReport::create([
            'department' => 'pharmacy', 'report_date' => $today, 'shift' => 'Morning',
            'form_code' => 'ANL-PHM-01', 'lead_staff_name' => 'Pharm 1', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['inside_rx_count' => 12, 'outside_rx_count' => 3, 'total_served_rx' => 15, 'total_unserved_patients' => 0]],
        ]);
        DailyReport::create([
            'department' => 'pharmacy', 'report_date' => $today, 'shift' => 'Afternoon',
            'form_code' => 'ANL-PHM-01', 'lead_staff_name' => 'Pharm 2', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['inside_rx_count' => 8, 'outside_rx_count' => 2, 'total_served_rx' => 10, 'total_unserved_patients' => 0]],
        ]);

        DailyReport::create([
            'department' => 'emergency', 'report_date' => $today, 'shift' => 'Shift A',
            'form_code' => 'ANL-ERD-02', 'lead_staff_name' => 'ER 1', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['acute_cases' => 6, 'opd_in_er' => 0, 'follow_up' => 0, 'total_er_cases' => 6, 'disposition_admitted_ipd' => 1]],
        ]);
        DailyReport::create([
            'department' => 'emergency', 'report_date' => $today, 'shift' => 'Shift B',
            'form_code' => 'ANL-ERD-02', 'lead_staff_name' => 'ER 2', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['acute_cases' => 4, 'opd_in_er' => 0, 'follow_up' => 0, 'total_er_cases' => 4, 'disposition_admitted_ipd' => 1]],
        ]);

        DailyReport::create([
            'department' => 'laboratory', 'report_date' => $today, 'shift' => 'Shift A',
            'form_code' => 'ANL-LAB-04', 'lead_staff_name' => 'Lab 1', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a_volume' => ['opd_patients' => 4, 'opd_tests' => 10, 'total_patients' => 4, 'total_tests' => 10]],
        ]);
        DailyReport::create([
            'department' => 'laboratory', 'report_date' => $today, 'shift' => 'Shift B',
            'form_code' => 'ANL-LAB-04', 'lead_staff_name' => 'Lab 2', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a_volume' => ['er_patients' => 3, 'er_tests' => 15, 'total_patients' => 3, 'total_tests' => 15]],
        ]);

        DailyReport::create([
            'department' => 'inpatient', 'report_date' => $today, 'shift' => 'Shift A',
            'form_code' => 'ANL-IPD-03', 'lead_staff_name' => 'IPD 1', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a_census' => ['active_beds' => 60, 'previous_admissions_a' => 20, 'newly_admitted_b' => 3, 'newly_admitted_from_er' => 1, 'total_discharged_c' => 1, 'referred_out_d' => 0, 'deaths_today_e' => 0, 'current_admissions_f' => 22]],
        ]);
        DailyReport::create([
            'department' => 'inpatient', 'report_date' => $today, 'shift' => 'Shift B',
            'form_code' => 'ANL-IPD-03', 'lead_staff_name' => 'IPD 2', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a_census' => ['active_beds' => 60, 'previous_admissions_a' => 22, 'newly_admitted_b' => 2, 'newly_admitted_from_er' => 1, 'total_discharged_c' => 0, 'referred_out_d' => 0, 'deaths_today_e' => 0, 'current_admissions_f' => 24]],
        ]);

        DailyReport::create([
            'department' => 'reception', 'report_date' => $today, 'shift' => 'Morning',
            'form_code' => 'ANL-REC-05', 'lead_staff_name' => 'Rec 1', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['new_opd_registrations' => 10, 'outside_walkins' => 4, 'total_footfall' => 14, 'outside_breakdown' => [['category' => 'Lab', 'count' => 4]]]],
        ]);
        DailyReport::create([
            'department' => 'reception', 'report_date' => $today, 'shift' => 'Night',
            'form_code' => 'ANL-REC-05', 'lead_staff_name' => 'Rec 2', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['new_opd_registrations' => 5, 'outside_walkins' => 2, 'total_footfall' => 7, 'outside_breakdown' => [['category' => 'Lab', 'count' => 2]]]],
        ]);

        $kpiService = app(AnalyticsKpiService::class);
        $metrics = $kpiService->getMetricsForPeriod($today, $today);

        $this->assertSame(25, (int) $metrics['pharmacy']['total_served_rx']);
        $this->assertSame(10, (int) $metrics['emergency']['total_er_cases']);
        $this->assertSame(2, (int) $metrics['emergency']['admitted_to_ipd']);
        $this->assertSame(25, (int) $metrics['laboratory']['total_tests']);
        $this->assertSame(7, (int) $metrics['laboratory']['total_patients']);
        $this->assertEquals(40.0, (float) $metrics['inpatient']['bed_occupancy_rate'], 'Closing census across shifts should be 24/60 (40.0%), never doubled.');
        $this->assertSame(21, (int) $metrics['reception']['total_footfall']);

        // Cross-dept ER -> IPD audit balances across summed Shift A + Shift B (1 + 1 == 1 + 1)
        $audit = app(CrossDepartmentAuditService::class)->runAuditForDate($today);
        $this->assertSame('passed', $audit['checks']['check_2_er_ipd_reconciliation']['status']);

        // 3. Smart merge prefill works when opening 24-Hour Daily Summary on a day with existing shifts
        $this->actingAs($admin)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $today, 'shift' => '24-Hour Daily Summary', 'merge_shifts' => 1]))
            ->assertOk()
            ->assertSee('Shifts Logged Today:')
            ->assertSee('Merge Shifts into 24h Form');

        // 4. Adding a 24-Hour Daily Summary report alongside existing partial shifts merges instead of doubling!
        DailyReport::create([
            'department' => 'pharmacy', 'report_date' => $today, 'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-PHM-01', 'lead_staff_name' => 'Pharm Lead', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['inside_rx_count' => 22, 'outside_rx_count' => 8, 'total_served_rx' => 30, 'total_unserved_patients' => 0]],
        ]);
        DailyReport::create([
            'department' => 'emergency', 'report_date' => $today, 'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-ERD-02', 'lead_staff_name' => 'ER Lead', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['acute_cases' => 14, 'opd_in_er' => 0, 'follow_up' => 0, 'total_er_cases' => 14, 'disposition_admitted_ipd' => 3]],
        ]);
        DailyReport::create([
            'department' => 'laboratory', 'report_date' => $today, 'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-LAB-04', 'lead_staff_name' => 'Lab Lead', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a_volume' => ['opd_patients' => 9, 'opd_tests' => 25, 'er_patients' => 4, 'er_tests' => 18, 'total_patients' => 13, 'total_tests' => 43]],
        ]);
        DailyReport::create([
            'department' => 'reception', 'report_date' => $today, 'shift' => '24-Hour Daily Summary',
            'form_code' => 'ANL-REC-05', 'lead_staff_name' => 'Rec Lead', 'status' => 'submitted', 'submitted_at' => now(),
            'form_data' => ['section_a' => ['new_opd_registrations' => 18, 'outside_walkins' => 7, 'total_footfall' => 25, 'outside_breakdown' => [['category' => 'Lab', 'count' => 7]]]],
        ]);

        $mergedMetrics = $kpiService->getMetricsForPeriod($today, $today);
        $this->assertSame(30, (int) $mergedMetrics['pharmacy']['total_served_rx'], 'Must NOT double count Morning+Afternoon+24h.');
        $this->assertSame(14, (int) $mergedMetrics['emergency']['total_er_cases'], 'Must NOT double count Shift A+B+24h.');
        $this->assertSame(43, (int) $mergedMetrics['laboratory']['total_tests'], 'Must NOT double count Lab shifts+24h.');
        $this->assertSame(25, (int) $mergedMetrics['reception']['total_footfall'], 'Must NOT double count Reception shifts+24h.');
    }
}
