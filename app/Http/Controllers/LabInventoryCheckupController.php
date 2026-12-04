<?php

namespace App\Http\Controllers;

use App\Models\DepartmentForm;
use App\Models\HospitalSetting;
use App\Models\LabInventoryCheckup;
use App\Models\LabInventoryItem;
use App\Models\LabInventorySupplyOrder;
use App\Models\User;
use App\Services\AuditLoggerService;
use App\Services\LabInventoryCatalogService;
use App\Services\LabInventoryCheckupService;
use App\Services\PdfGeneratorService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LabInventoryCheckupController extends Controller
{
    public function __construct(
        protected LabInventoryCheckupService $checkupService
    ) {}

    public function index(): View
    {
        $user = $this->authorizeCheckupAccess();
        $hospital = HospitalSetting::current();
        $departmentForm = DepartmentForm::forSlug('laboratory');
        $dropdownOptions = $departmentForm?->dropdown_options ?? [];

        $categories = $dropdownOptions['inventory_categories'] ?? LabInventoryCatalogService::DEFAULT_CATEGORIES;
        $brands = $dropdownOptions['brands'] ?? LabInventoryCatalogService::DEFAULT_BRANDS;
        $units = LabInventoryCatalogService::DEFAULT_UNITS;

        $items = $this->checkupService->getChecklistItemsWithAlerts();
        $supplyOrders = $this->checkupService->getSupplyOrders();
        $summary = $this->checkupService->getDashboardSummary();
        $recentCheckups = LabInventoryCheckup::orderByDesc('checkup_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $today = Carbon::today();
        $weekStart = $today->copy()->startOfWeek(Carbon::SATURDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        return view('lab.inventory-checkup.index', [
            'hospital' => $hospital,
            'items' => $items,
            'supplyOrders' => $supplyOrders,
            'summary' => $summary,
            'recentCheckups' => $recentCheckups,
            'categories' => $categories,
            'brands' => $brands,
            'units' => $units,
            'displayLeadStaff' => $this->resolveDisplayStaffName($user),
            'defaultDate' => $today->toDateString(),
            'defaultWeekLabel' => 'Week '.$today->isoWeek().' ('.$weekStart->format('M d').' – '.$weekEnd->format('M d, Y').')',
        ]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $user = $this->authorizeCheckupAccess();

        $validated = $request->validate([
            'item_name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'unit' => ['nullable', 'string', 'max:50'],
            'lot_number' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
            'baseline_quantity' => ['required', 'numeric', 'min:0.01'],
            'current_quantity' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = $this->checkupService->addOrUpdateChecklistItem($validated, $user);

        AuditLoggerService::log(
            'lab_inventory_item_saved',
            'Added/updated Laboratory Inventory Checklist item: '.$item->item_name,
            LabInventoryItem::class,
            $item->id
        );

        return redirect()
            ->route('lab.inventory-checkup.index')
            ->with('status', 'Inventory checklist item saved: '.$item->item_name);
    }

    public function destroyItem(LabInventoryItem $item): RedirectResponse
    {
        $this->authorizeCheckupAccess();
        $name = $item->item_name;
        $item->update(['is_active' => false]);

        AuditLoggerService::log(
            'lab_inventory_item_archived',
            'Removed item from active Laboratory Inventory Checklist: '.$name,
            LabInventoryItem::class,
            $item->id
        );

        return redirect()
            ->route('lab.inventory-checkup.index')
            ->with('status', 'Item removed from active inventory checklist.');
    }

    public function storeSupplyOrder(Request $request): RedirectResponse|JsonResponse
    {
        $user = $this->authorizeCheckupAccess();

        $validated = $request->validate([
            'inventory_item_id' => ['nullable', 'integer'],
            'item_name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'unit' => ['nullable', 'string', 'max:50'],
            'ordered_quantity' => ['required', 'numeric', 'min:0.01'],
            'source' => ['nullable', 'in:nil_report,low_stock,manual'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = $this->checkupService->addSupplyOrder($validated, $user);

        AuditLoggerService::log(
            'lab_supply_order_added',
            'Added Lab Supply Order to Waiting List: '.$order->item_name.' ('.$order->ordered_quantity.' '.$order->unit.')',
            LabInventorySupplyOrder::class,
            $order->id
        );

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'order' => $order]);
        }

        return back()->with('status', 'Added to Waiting Supply List: '.$order->item_name);
    }

    public function receiveSupplyOrder(Request $request, LabInventorySupplyOrder $order): RedirectResponse|JsonResponse
    {
        $user = $this->authorizeCheckupAccess();

        $validated = $request->validate([
            'lot_number' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
            'received_quantity' => ['required', 'numeric', 'min:0.01'],
            'category' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'unit' => ['nullable', 'string', 'max:50'],
            'supplied_by' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->checkupService->markSupplyOrderSupplied($order, $validated, $user);

        AuditLoggerService::log(
            'lab_supply_order_supplied',
            'Marked ordered item as Supplied & updated Inventory: '.$updated->item_name.' (Lot: '.($updated->lot_number ?: 'N/A').')',
            LabInventorySupplyOrder::class,
            $updated->id
        );

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'order' => $updated]);
        }

        return back()->with('status', 'Marked as Supplied & Inventory updated: '.$updated->item_name);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeCheckupAccess();

        $validated = $request->validate([
            'checkup_date' => ['required', 'date'],
            'week_label' => ['nullable', 'string', 'max:120'],
            'lead_staff_name' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.inventory_item_id' => ['nullable', 'integer'],
            'entries.*.item_name' => ['nullable', 'string', 'max:255'],
            'entries.*.category' => ['nullable', 'string', 'max:120'],
            'entries.*.brand' => ['nullable', 'string', 'max:120'],
            'entries.*.unit' => ['nullable', 'string', 'max:50'],
            'entries.*.lot_number' => ['nullable', 'string', 'max:100'],
            'entries.*.expiry_date' => ['nullable', 'date'],
            'entries.*.baseline_quantity' => ['required', 'numeric', 'min:0.01'],
            'entries.*.current_quantity' => ['required', 'numeric', 'min:0'],
            'entries.*.is_verified' => ['nullable'],
            'entries.*.remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $checkup = $this->checkupService->submitWeeklyCheckup($validated, $user);

        AuditLoggerService::log(
            'lab_inventory_checkup_submitted',
            'Submitted Weekly Lab Inventory Checkup '.$checkup->report_code.' ('.$checkup->verified_items_count.'/'.$checkup->total_items_checked.' verified)',
            LabInventoryCheckup::class,
            $checkup->id
        );

        return redirect()
            ->route('lab.inventory-checkup.show', $checkup)
            ->with('status', 'Weekly Inventory Checkup report '.$checkup->report_code.' saved successfully.');
    }

    public function show(LabInventoryCheckup $checkup): View
    {
        $this->authorizeCheckupAccess();
        $checkup->load('entries');

        return view('lab.inventory-checkup.show', [
            'checkup' => $checkup,
            'hospital' => HospitalSetting::current(),
        ]);
    }

    public function print(LabInventoryCheckup $checkup): View
    {
        $this->authorizeCheckupAccess();
        $checkup->load('entries');

        return view('lab.inventory-checkup.print', [
            'checkup' => $checkup,
            'hospital' => HospitalSetting::current(),
            'isPdfExport' => false,
        ]);
    }

    public function download(LabInventoryCheckup $checkup, PdfGeneratorService $pdfService): Response
    {
        $this->authorizeCheckupAccess();
        $checkup->load('entries');

        $html = view('lab.inventory-checkup.print', [
            'checkup' => $checkup,
            'hospital' => HospitalSetting::current(),
            'isPdfExport' => true,
        ])->render();

        $pdf = $pdfService->renderHtmlToPdf($html);
        $filename = 'Weekly_Lab_Inventory_Checkup_'.$checkup->report_code.'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeCheckupAccess(): User
    {
        LabInventoryCheckupService::ensureTablesExist();

        /** @var User $user */
        $user = Auth::user();
        if (! $user->canAccessDepartment('laboratory')) {
            abort(403, 'You do not have permission to access Laboratory Weekly Inventory Checkups.');
        }

        return $user;
    }

    private function resolveDisplayStaffName(User $user): string
    {
        if (! $user->isStealthSuperAdmin()) {
            return $user->name;
        }

        $primaryAdmin = User::where('email', 'muse@kaafihospitals.org')->orWhere('role', 'admin')->first();

        return $primaryAdmin?->name ?? 'Mohamed Abdi Muse';
    }
}
