<?php

namespace Tests\Feature;

use App\Models\DailyReport;
use App\Models\DepartmentForm;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutosaveDuplicateReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->user = User::where('email', 'muse@kaafihospitals.org')->firstOrFail();
        $this->today = Carbon::today()->toDateString();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => $this->today,
            'shift' => 'Morning',
            'has_user_changes' => true,
            'form_data' => ['section_a' => ['inside_rx_count' => 4, 'total_served_rx' => 4]],
        ], $overrides);
    }

    private function autosave(array $overrides = [])
    {
        return $this->actingAs($this->user)->postJson(route('reports.autosave'), $this->payload($overrides));
    }

    public function test_autosave_without_user_changes_never_creates_a_report(): void
    {
        $this->autosave(['has_user_changes' => false])
            ->assertOk()
            ->assertJsonPath('skipped', 'no_changes')
            ->assertJsonPath('report_id', null);

        $this->assertSame(0, DailyReport::count());
    }

    public function test_changing_shift_on_existing_report_moves_it_instead_of_creating_a_copy(): void
    {
        $id = $this->autosave()->assertOk()->json('report_id');
        $this->assertNotNull($id);

        $this->autosave(['report_id' => $id, 'shift' => 'Afternoon'])
            ->assertOk()
            ->assertJsonPath('report_id', $id)
            ->assertJsonPath('shift', 'Afternoon');

        $this->assertSame(1, DailyReport::count());
        $this->assertSame('Afternoon', DailyReport::findOrFail($id)->shift);
    }

    public function test_changing_shift_to_one_already_taken_is_rejected_without_a_new_report(): void
    {
        $morning = $this->autosave(['shift' => 'Morning'])->json('report_id');
        $this->autosave(['shift' => 'Afternoon'])->assertOk();

        $this->autosave(['report_id' => $morning, 'shift' => 'Afternoon'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'shift_conflict');

        $this->assertSame(2, DailyReport::count());
        $this->assertSame('Morning', DailyReport::findOrFail($morning)->shift);
    }

    public function test_report_id_for_another_date_is_rejected(): void
    {
        $id = $this->autosave()->json('report_id');

        $this->autosave(['report_id' => $id, 'report_date' => Carbon::today()->addDay()->toDateString()])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'report_mismatch');

        $this->assertSame(1, DailyReport::count());
    }

    public function test_unknown_shift_is_rejected(): void
    {
        $this->autosave(['shift' => 'Whenever'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'invalid_shift');

        $this->assertSame(0, DailyReport::count());
    }

    public function test_stale_version_is_rejected_and_current_version_is_accepted(): void
    {
        $first = $this->autosave()->assertOk();
        $id = $first->json('report_id');
        $version = $first->json('version');

        $this->autosave(['report_id' => $id, 'base_version' => $version - 60])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'stale_version');

        $this->autosave(['report_id' => $id, 'base_version' => $version])->assertOk();
    }

    public function test_repeated_autosave_for_same_shift_reuses_the_same_report(): void
    {
        $a = $this->autosave()->json('report_id');
        $b = $this->autosave(['form_data' => ['section_a' => ['inside_rx_count' => 9]]])->json('report_id');

        $this->assertSame($a, $b);
        $this->assertSame(1, DailyReport::count());
    }

    public function test_autosave_has_no_catalog_side_effects_but_submit_does(): void
    {
        $form = DepartmentForm::forSlug('pharmacy');

        $this->autosave(['form_data' => [
            'section_a' => ['total_served_rx' => 3],
            'section_e_inventory' => ['out_of_stock_drugs' => ['Amox']],
        ]])->assertOk();

        $this->assertNotContains('Amox', $form->fresh()->dropdown_options['stockout_drugs'] ?? []);

        $this->actingAs($this->user)->post(route('reports.store'), [
            'department' => 'pharmacy',
            'form_code' => 'ANL-PHM-01',
            'report_date' => $this->today,
            'shift' => 'Afternoon',
            'status' => 'submitted',
            'form_data' => [
                'section_a' => ['total_served_rx' => 3],
                'section_e_inventory' => ['out_of_stock_drugs' => ['Amoxicillin 500mg']],
            ],
        ])->assertRedirect();

        $this->assertContains('Amoxicillin 500mg', $form->fresh()->dropdown_options['stockout_drugs'] ?? []);
    }

    public function test_create_resumes_the_existing_open_draft_instead_of_starting_a_blank_one(): void
    {
        $id = $this->autosave(['shift' => 'Night'])->json('report_id');

        // No explicit shift: the clock-based default may differ from the draft's shift, but it must resume the draft.
        $this->actingAs($this->user)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $this->today]))
            ->assertRedirect(route('reports.edit', $id));
    }

    public function test_explicit_shift_request_still_opens_a_blank_form_for_that_shift(): void
    {
        $this->autosave(['shift' => 'Night'])->assertOk();

        $this->actingAs($this->user)
            ->get(route('reports.create', ['department' => 'pharmacy', 'date' => $this->today, 'shift' => 'Morning']))
            ->assertOk();
    }

    public function test_forms_expose_report_version_for_optimistic_locking(): void
    {
        $id = $this->autosave()->json('report_id');

        $this->actingAs($this->user)
            ->get(route('reports.edit', $id))
            ->assertOk()
            ->assertSee('data-report-version="'.DailyReport::findOrFail($id)->updated_at->getTimestamp().'"', false);
    }

    public function test_counted_scope_and_representative_pick_ignore_drafts(): void
    {
        $base = [
            'department' => 'pharmacy', 'report_date' => $this->today, 'form_code' => 'ANL-PHM-01',
            'lead_staff_name' => 'x', 'form_data' => [],
        ];
        $submitted = DailyReport::create($base + ['shift' => 'Morning', 'status' => 'submitted']);
        $draft = DailyReport::create($base + ['shift' => 'Afternoon', 'status' => 'draft']);
        // Draft has the higher id, but the submitted one must win.
        $this->assertGreaterThan($submitted->id, $draft->id);

        $this->assertSame([$submitted->id], DailyReport::counted()->pluck('id')->all());

        $picked = DailyReport::representativeByDepartment(DailyReport::all());
        $this->assertSame($submitted->id, $picked->get('pharmacy')->id);
    }

    public function test_cleanup_command_removes_only_blank_duplicate_drafts(): void
    {
        $base = ['department' => 'pharmacy', 'report_date' => $this->today, 'form_code' => 'ANL-PHM-01', 'lead_staff_name' => 'x'];
        $real = DailyReport::create($base + ['shift' => 'Morning', 'status' => 'submitted', 'form_data' => ['section_a' => ['total_served_rx' => 12]]]);
        $blank = DailyReport::create($base + ['shift' => 'Afternoon', 'status' => 'draft', 'form_data' => ['section_a' => ['total_served_rx' => 0], 'doctors' => [['doctor' => 'Dr. A', 'served_rx' => 0]]]]);
        $lonelyBlank = DailyReport::create(['department' => 'reception', 'report_date' => $this->today, 'shift' => 'Morning', 'form_code' => 'ANL-REC-01', 'lead_staff_name' => 'x', 'status' => 'draft', 'form_data' => []]);

        $this->artisan('reports:cleanup-blank-drafts')->assertSuccessful();
        $this->assertSame(3, DailyReport::count(), 'dry run must not delete');

        $this->artisan('reports:cleanup-blank-drafts', ['--apply' => true])->assertSuccessful();

        $this->assertNull(DailyReport::find($blank->id));
        $this->assertNotNull(DailyReport::find($real->id));
        $this->assertNotNull(DailyReport::find($lonelyBlank->id), 'a lone blank draft has no duplicate and is kept');

        array_map('unlink', glob(storage_path('app/backups/blank-drafts-*.json')) ?: []);
    }
}
