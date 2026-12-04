<?php

namespace App\Services;

use App\Models\DailyReport;
use App\Models\LabInventoryCheckup;
use App\Models\LabInventoryCheckupEntry;
use App\Models\LabInventoryItem;
use App\Models\LabInventorySupplyOrder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class LabInventoryCheckupService
{
    public const EXPIRY_WARNING_MONTHS = 2;

    public const RESTOCK_CRITICAL_PERCENT = 20.0;

    public const RESTOCK_NEAR_PERCENT = 25.0;

    /**
     * Ensure standalone Lab Inventory Checkup tables exist even before running migrations on remote deployments.
     */
    public static function ensureTablesExist(): void
    {
        if (! Schema::hasTable('lab_inventory_items')) {
            Schema::create('lab_inventory_items', function (Blueprint $table): void {
                $table->id();
                $table->string('item_key')->unique();
                $table->string('item_name');
                $table->string('category')->nullable();
                $table->string('brand')->nullable();
                $table->string('unit', 50)->default('Kit');
                $table->string('lot_number', 100)->nullable();
                $table->date('expiry_date')->nullable()->index();
                $table->decimal('baseline_quantity', 10, 2)->default(1);
                $table->decimal('current_quantity', 10, 2)->default(0);
                $table->string('source', 30)->default('manual');
                $table->timestamp('last_verified_at')->nullable();
                $table->string('last_verified_by')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lab_inventory_checkups')) {
            Schema::create('lab_inventory_checkups', function (Blueprint $table): void {
                $table->id();
                $table->string('report_code', 64)->unique();
                $table->date('checkup_date')->index();
                $table->date('week_start_date');
                $table->date('week_end_date');
                $table->string('week_label', 120);
                $table->string('lead_staff_name');
                $table->string('status', 30)->default('submitted');
                $table->text('notes')->nullable();
                $table->unsignedInteger('total_items_checked')->default(0);
                $table->unsignedInteger('verified_items_count')->default(0);
                $table->unsignedInteger('expired_count')->default(0);
                $table->unsignedInteger('expiring_soon_count')->default(0);
                $table->unsignedInteger('low_stock_count')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lab_inventory_checkup_entries')) {
            Schema::create('lab_inventory_checkup_entries', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('checkup_id')->constrained('lab_inventory_checkups')->cascadeOnDelete();
                $table->foreignId('inventory_item_id')->nullable()->constrained('lab_inventory_items')->nullOnDelete();
                $table->string('item_name');
                $table->string('category')->nullable();
                $table->string('brand')->nullable();
                $table->string('unit', 50)->default('Kit');
                $table->string('lot_number', 100)->nullable();
                $table->date('expiry_date')->nullable();
                $table->decimal('baseline_quantity', 10, 2)->default(1);
                $table->decimal('current_quantity', 10, 2)->default(0);
                $table->decimal('remaining_percent', 6, 2)->default(0);
                $table->boolean('is_verified')->default(false);
                $table->string('verified_by')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->string('expiry_status', 30)->default('no_expiry');
                $table->string('stock_status', 30)->default('adequate');
                $table->boolean('needs_restock')->default(false);
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('lab_inventory_supply_orders')) {
            Schema::create('lab_inventory_supply_orders', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('inventory_item_id')->nullable()->constrained('lab_inventory_items')->nullOnDelete();
                $table->foreignId('daily_report_id')->nullable()->constrained('daily_reports')->nullOnDelete();
                $table->string('item_name');
                $table->string('item_key')->index();
                $table->string('category')->nullable();
                $table->string('brand')->nullable();
                $table->string('unit', 50)->default('Kit');
                $table->decimal('ordered_quantity', 10, 2)->default(1);
                $table->string('status', 30)->default('waiting')->index();
                $table->string('source', 30)->default('manual');
                $table->string('lot_number', 100)->nullable();
                $table->date('expiry_date')->nullable();
                $table->decimal('received_quantity', 10, 2)->nullable();
                $table->string('requested_by')->nullable();
                $table->timestamp('requested_at')->nullable();
                $table->string('supplied_by')->nullable();
                $table->timestamp('supplied_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Build a deterministic unique key for an inventory item + lot combination.
     */
    public function buildItemKey(string $itemName, ?string $lotNumber = null): string
    {
        $base = Str::slug(trim($itemName));
        if ($base === '') {
            $base = 'item-'.substr(md5($itemName), 0, 8);
        }

        $lot = Str::slug(trim((string) $lotNumber));
        if ($lot !== '') {
            return Str::limit($base, 140, '').'--'.Str::limit($lot, 60, '');
        }

        return Str::limit($base, 200, '');
    }

    /**
     * Evaluate expiry risk against the 2-month (< 2 months) reminder window.
     *
     * @return array{expiry_status: string, days_until_expiry: int|null}
     */
    public function evaluateExpiryStatus(Carbon|string|null $expiryDate, ?Carbon $referenceDate = null): array
    {
        if (empty($expiryDate)) {
            return [
                'expiry_status' => 'no_expiry',
                'days_until_expiry' => null,
            ];
        }

        $ref = ($referenceDate ? $referenceDate->copy() : Carbon::today())->startOfDay();
        $exp = ($expiryDate instanceof Carbon ? $expiryDate->copy() : Carbon::parse($expiryDate))->startOfDay();
        $daysUntil = (int) $ref->diffInDays($exp, false);

        if ($daysUntil < 0) {
            return [
                'expiry_status' => 'expired',
                'days_until_expiry' => $daysUntil,
            ];
        }

        $twoMonthCutoff = $ref->copy()->addMonthsNoOverflow(self::EXPIRY_WARNING_MONTHS);
        if ($exp->lessThanOrEqualTo($twoMonthCutoff)) {
            return [
                'expiry_status' => 'expiring_soon',
                'days_until_expiry' => $daysUntil,
            ];
        }

        return [
            'expiry_status' => 'healthy',
            'days_until_expiry' => $daysUntil,
        ];
    }

    /**
     * Evaluate remaining stock percentage and resupply alert status (<= 20% critical, <= 25% near threshold).
     *
     * @return array{remaining_percent: float, stock_status: string, needs_restock: bool}
     */
    public function evaluateStockStatus(float $currentQuantity, float $baselineQuantity): array
    {
        $current = max(0.0, $currentQuantity);
        $baseline = $baselineQuantity > 0 ? $baselineQuantity : ($current > 0 ? $current : 1.0);
        $percent = round(min(999.99, ($current / $baseline) * 100), 2);

        if ($percent <= self::RESTOCK_CRITICAL_PERCENT) {
            return [
                'remaining_percent' => $percent,
                'stock_status' => 'low_restock',
                'needs_restock' => true,
            ];
        }

        if ($percent <= self::RESTOCK_NEAR_PERCENT) {
            return [
                'remaining_percent' => $percent,
                'stock_status' => 'approaching_low',
                'needs_restock' => true,
            ];
        }

        return [
            'remaining_percent' => $percent,
            'stock_status' => 'adequate',
            'needs_restock' => false,
        ];
    }

    /**
     * Automatically sync any newly logged Lab Section G supplies into the live Inventory Checklist.
     *
     * @param  array<int, array<string, mixed>>  $receivedItems
     */
    public function syncFromReceivedSupplies(array $receivedItems, ?int $userId = null): int
    {
        self::ensureTablesExist();
        $syncedCount = 0;

        foreach ($receivedItems as $row) {
            if (! is_array($row)) {
                continue;
            }

            $itemName = trim((string) ($row['item_name'] ?? ''));
            if ($itemName === '') {
                continue;
            }

            $lotNumber = trim((string) ($row['lot_number'] ?? ''));
            $lotOrNull = $lotNumber !== '' ? $lotNumber : null;
            $itemKey = $this->buildItemKey($itemName, $lotOrNull);
            $qtyReceived = max(0.0, (float) ($row['qty_received'] ?? $row['quantity'] ?? 0));
            $expiryRaw = trim((string) ($row['expiry_date'] ?? ''));
            $expiryDate = $expiryRaw !== '' ? Carbon::parse($expiryRaw)->toDateString() : null;
            $category = trim((string) ($row['category'] ?? '')) ?: null;
            $brand = trim((string) ($row['brand'] ?? '')) ?: null;
            $unit = trim((string) ($row['unit'] ?? '')) ?: 'Kit';

            $existing = LabInventoryItem::where('item_key', $itemKey)->first();

            if (! $existing) {
                $baseline = $qtyReceived > 0 ? $qtyReceived : 1.0;
                LabInventoryItem::create([
                    'item_key' => $itemKey,
                    'item_name' => $itemName,
                    'category' => $category,
                    'brand' => $brand,
                    'unit' => $unit,
                    'lot_number' => $lotOrNull,
                    'expiry_date' => $expiryDate,
                    'baseline_quantity' => $baseline,
                    'current_quantity' => $qtyReceived,
                    'source' => 'section_g',
                    'is_active' => true,
                    'created_by' => $userId,
                ]);
                $syncedCount++;
            } else {
                $updates = ['is_active' => true];
                if ($category !== null && empty($existing->category)) {
                    $updates['category'] = $category;
                }
                if ($brand !== null && empty($existing->brand)) {
                    $updates['brand'] = $brand;
                }
                if ($unit !== '' && empty($existing->unit)) {
                    $updates['unit'] = $unit;
                }
                if ($expiryDate !== null && empty($existing->expiry_date)) {
                    $updates['expiry_date'] = $expiryDate;
                }
                if ($existing->source === 'section_g' && (float) $existing->current_quantity === 0.0 && $qtyReceived > 0) {
                    $updates['current_quantity'] = $qtyReceived;
                    $updates['baseline_quantity'] = max((float) $existing->baseline_quantity, $qtyReceived);
                }

                $existing->update($updates);
                $syncedCount++;
            }

            // If accepted in Section G, automatically resolve any waiting NIL/supply order for this item
            $acceptance = trim((string) ($row['acceptance_status'] ?? 'Accepted & Stocked'));
            if ($acceptance !== 'Rejected & Returned') {
                $nameKey = $this->buildItemKey($itemName);
                $waitingOrders = LabInventorySupplyOrder::where('status', 'waiting')
                    ->where(function ($q) use ($nameKey, $itemKey): void {
                        $q->where('item_key', $nameKey)->orWhere('item_key', $itemKey);
                    })
                    ->get();

                foreach ($waitingOrders as $waitingOrder) {
                    $waitingOrder->update([
                        'status' => 'supplied',
                        'lot_number' => $lotOrNull ?? $waitingOrder->lot_number,
                        'expiry_date' => $expiryDate ?? $waitingOrder->expiry_date,
                        'received_quantity' => $qtyReceived > 0 ? $qtyReceived : $waitingOrder->ordered_quantity,
                        'supplied_by' => trim((string) ($row['received_by'] ?? '')) ?: 'Lab Section G Intake',
                        'supplied_at' => now(),
                    ]);
                }
            }
        }

        return $syncedCount;
    }

    /**
     * Automatically add NIL-reported lab items from Section D into the Supply Waiting List.
     *
     * @param  array<int, array<string, mixed>>  $nilItems
     */
    public function syncFromNilItems(array $nilItems, ?DailyReport $report = null, ?int $userId = null): int
    {
        self::ensureTablesExist();
        $synced = 0;

        foreach ($nilItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $itemName = trim((string) ($row['item_name'] ?? ''));
            if ($itemName === '') {
                continue;
            }

            $itemKey = $this->buildItemKey($itemName);
            $alreadyWaiting = LabInventorySupplyOrder::where('status', 'waiting')
                ->where('item_key', $itemKey)
                ->exists();

            if ($alreadyWaiting) {
                continue;
            }

            $linkedItem = LabInventoryItem::where('item_key', $itemKey)
                ->orWhere('item_name', $itemName)
                ->first();

            LabInventorySupplyOrder::create([
                'inventory_item_id' => $linkedItem?->id,
                'daily_report_id' => $report?->id,
                'item_name' => $itemName,
                'item_key' => $itemKey,
                'category' => trim((string) ($row['bench'] ?? '')) ?: ($linkedItem?->category),
                'brand' => $linkedItem?->brand,
                'unit' => trim((string) ($row['unit'] ?? '')) ?: ($linkedItem?->unit ?: 'Kit'),
                'ordered_quantity' => max(1.0, (float) ($row['quantity'] ?? 1)),
                'status' => 'waiting',
                'source' => 'nil_report',
                'requested_by' => $report?->lead_staff_name ?: ($userId ? User::find($userId)?->name : null),
                'requested_at' => now(),
                'notes' => trim((string) ($row['reason'] ?? $row['expected_restock'] ?? '')) ?: 'Reported as NIL in Laboratory daily operations',
            ]);
            $synced++;
        }

        return $synced;
    }

    /**
     * Add an ordered/restock item onto the Lab Inventory Supply Waiting List.
     *
     * @param  array<string, mixed>  $data
     */
    public function addSupplyOrder(array $data, ?User $user = null): LabInventorySupplyOrder
    {
        self::ensureTablesExist();

        $itemName = trim((string) ($data['item_name'] ?? ''));
        $itemKey = $this->buildItemKey($itemName);
        $inventoryItem = ! empty($data['inventory_item_id'])
            ? LabInventoryItem::find((int) $data['inventory_item_id'])
            : LabInventoryItem::where('item_key', $itemKey)->first();

        $existingWaiting = LabInventorySupplyOrder::where('status', 'waiting')
            ->where('item_key', $itemKey)
            ->first();

        if ($existingWaiting) {
            $existingWaiting->update([
                'ordered_quantity' => max((float) $existingWaiting->ordered_quantity, (float) ($data['ordered_quantity'] ?? 1)),
                'notes' => trim((string) ($data['notes'] ?? '')) ?: $existingWaiting->notes,
            ]);

            return $existingWaiting->fresh();
        }

        return LabInventorySupplyOrder::create([
            'inventory_item_id' => $inventoryItem?->id,
            'item_name' => $itemName,
            'item_key' => $itemKey,
            'category' => trim((string) ($data['category'] ?? '')) ?: ($inventoryItem?->category),
            'brand' => trim((string) ($data['brand'] ?? '')) ?: ($inventoryItem?->brand),
            'unit' => trim((string) ($data['unit'] ?? '')) ?: ($inventoryItem?->unit ?: 'Kit'),
            'ordered_quantity' => max(0.01, (float) ($data['ordered_quantity'] ?? 1)),
            'status' => 'waiting',
            'source' => in_array(($data['source'] ?? 'manual'), ['nil_report', 'low_stock', 'manual'], true) ? $data['source'] : 'manual',
            'requested_by' => $user?->resolvePublicActorName('Mohammad Sulieman') ?? 'Laboratory Staff',
            'requested_at' => now(),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);
    }

    /**
     * Mark a waiting supply order as received/supplied with lot & expiry and update live inventory checklist.
     *
     * @param  array<string, mixed>  $data
     */
    public function markSupplyOrderSupplied(LabInventorySupplyOrder $order, array $data, User $user): LabInventorySupplyOrder
    {
        self::ensureTablesExist();

        return DB::transaction(function () use ($order, $data, $user): LabInventorySupplyOrder {
            $lotNumber = trim((string) ($data['lot_number'] ?? '')) ?: null;
            $expiryRaw = trim((string) ($data['expiry_date'] ?? ''));
            $expiryDate = $expiryRaw !== '' ? Carbon::parse($expiryRaw)->toDateString() : null;
            $receivedQty = max(0.01, (float) ($data['received_quantity'] ?? $order->ordered_quantity));
            $suppliedBy = trim((string) ($data['supplied_by'] ?? '')) ?: $user->resolvePublicActorName('Mohammad Sulieman');
            $notes = trim((string) ($data['notes'] ?? '')) ?: $order->notes;

            $itemKey = $this->buildItemKey($order->item_name, $lotNumber);
            $invItem = $order->inventory_item_id ? LabInventoryItem::find($order->inventory_item_id) : null;
            if (! $invItem || ($lotNumber !== null && $invItem->lot_number !== null && $invItem->lot_number !== $lotNumber)) {
                $invItem = LabInventoryItem::where('item_key', $itemKey)->first() ?: $invItem;
            }

            if ($invItem && ($lotNumber === null || $invItem->lot_number === null || $invItem->lot_number === $lotNumber)) {
                $newCurrent = (float) $invItem->current_quantity + $receivedQty;
                $invItem->update([
                    'category' => trim((string) ($data['category'] ?? '')) ?: ($order->category ?? $invItem->category),
                    'brand' => trim((string) ($data['brand'] ?? '')) ?: ($order->brand ?? $invItem->brand),
                    'unit' => trim((string) ($data['unit'] ?? '')) ?: ($order->unit ?: $invItem->unit),
                    'lot_number' => $lotNumber ?? $invItem->lot_number,
                    'expiry_date' => $expiryDate ?? $invItem->expiry_date,
                    'current_quantity' => $newCurrent,
                    'baseline_quantity' => max((float) $invItem->baseline_quantity, $newCurrent),
                    'is_active' => true,
                    'last_verified_at' => now(),
                    'last_verified_by' => $suppliedBy,
                ]);
            } else {
                $invItem = LabInventoryItem::create([
                    'item_key' => $itemKey,
                    'item_name' => $order->item_name,
                    'category' => trim((string) ($data['category'] ?? '')) ?: $order->category,
                    'brand' => trim((string) ($data['brand'] ?? '')) ?: $order->brand,
                    'unit' => trim((string) ($data['unit'] ?? '')) ?: ($order->unit ?: 'Kit'),
                    'lot_number' => $lotNumber,
                    'expiry_date' => $expiryDate,
                    'baseline_quantity' => $receivedQty,
                    'current_quantity' => $receivedQty,
                    'source' => 'supplied_order',
                    'last_verified_at' => now(),
                    'last_verified_by' => $suppliedBy,
                    'notes' => $notes,
                    'is_active' => true,
                    'created_by' => $user->id,
                ]);
            }

            $order->update([
                'inventory_item_id' => $invItem->id,
                'status' => 'supplied',
                'lot_number' => $lotNumber,
                'expiry_date' => $expiryDate,
                'received_quantity' => $receivedQty,
                'supplied_by' => $suppliedBy,
                'supplied_at' => now(),
                'notes' => $notes,
            ]);

            return $order->fresh();
        });
    }

    /**
     * List waiting and supplied inventory orders so lab staff can verify supply status without leaving their bench.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSupplyOrders(): array
    {
        self::ensureTablesExist();

        return LabInventorySupplyOrder::orderByRaw("CASE WHEN status = 'waiting' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(function (LabInventorySupplyOrder $o): array {
                return [
                    'id' => $o->id,
                    'inventory_item_id' => $o->inventory_item_id,
                    'daily_report_id' => $o->daily_report_id,
                    'item_name' => $o->item_name,
                    'category' => $o->category,
                    'brand' => $o->brand,
                    'unit' => $o->unit ?: 'Kit',
                    'ordered_quantity' => (float) $o->ordered_quantity,
                    'status' => $o->status,
                    'source' => $o->source,
                    'lot_number' => $o->lot_number,
                    'expiry_date' => $o->expiry_date?->toDateString(),
                    'received_quantity' => $o->received_quantity !== null ? (float) $o->received_quantity : null,
                    'requested_by' => $o->requested_by,
                    'requested_at' => $o->requested_at?->format('Y-m-d H:i'),
                    'supplied_by' => $o->supplied_by,
                    'supplied_at' => $o->supplied_at?->format('Y-m-d H:i'),
                    'notes' => $o->notes,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Create or update a checklist item directly from the Inventory Checkup workspace.
     *
     * @param  array<string, mixed>  $data
     */
    public function addOrUpdateChecklistItem(array $data, ?User $user = null): LabInventoryItem
    {
        self::ensureTablesExist();

        $itemName = trim((string) ($data['item_name'] ?? ''));
        $lotNumber = trim((string) ($data['lot_number'] ?? ''));
        $lotOrNull = $lotNumber !== '' ? $lotNumber : null;
        $itemKey = $this->buildItemKey($itemName, $lotOrNull);

        $currentQty = max(0.0, (float) ($data['current_quantity'] ?? 0));
        $baselineQty = max(0.01, (float) ($data['baseline_quantity'] ?? ($currentQty > 0 ? $currentQty : 1)));
        $expiryRaw = trim((string) ($data['expiry_date'] ?? ''));
        $expiryDate = $expiryRaw !== '' ? Carbon::parse($expiryRaw)->toDateString() : null;

        return LabInventoryItem::updateOrCreate(
            ['item_key' => $itemKey],
            [
                'item_name' => $itemName,
                'category' => trim((string) ($data['category'] ?? '')) ?: null,
                'brand' => trim((string) ($data['brand'] ?? '')) ?: null,
                'unit' => trim((string) ($data['unit'] ?? '')) ?: 'Kit',
                'lot_number' => $lotOrNull,
                'expiry_date' => $expiryDate,
                'baseline_quantity' => $baselineQty,
                'current_quantity' => $currentQty,
                'source' => 'manual',
                'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                'is_active' => true,
                'created_by' => $user?->id,
            ]
        );
    }

    /**
     * Enrich active checklist items with live expiry and stock/restock classifications.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getChecklistItemsWithAlerts(?Carbon $referenceDate = null): array
    {
        self::ensureTablesExist();
        $ref = ($referenceDate ? $referenceDate->copy() : Carbon::today())->startOfDay();

        $items = LabInventoryItem::where('is_active', true)
            ->orderBy('item_name')
            ->get();

        return $items->map(function (LabInventoryItem $item) use ($ref): array {
            $expiryEval = $this->evaluateExpiryStatus($item->expiry_date, $ref);
            $stockEval = $this->evaluateStockStatus((float) $item->current_quantity, (float) $item->baseline_quantity);

            return [
                'id' => $item->id,
                'item_key' => $item->item_key,
                'item_name' => $item->item_name,
                'category' => $item->category,
                'brand' => $item->brand,
                'unit' => $item->unit ?: 'Kit',
                'lot_number' => $item->lot_number,
                'expiry_date' => $item->expiry_date?->toDateString(),
                'baseline_quantity' => (float) $item->baseline_quantity,
                'current_quantity' => (float) $item->current_quantity,
                'source' => $item->source,
                'last_verified_at' => $item->last_verified_at?->format('Y-m-d H:i'),
                'last_verified_by' => $item->last_verified_by,
                'notes' => $item->notes,
                'expiry_status' => $expiryEval['expiry_status'],
                'days_until_expiry' => $expiryEval['days_until_expiry'],
                'remaining_percent' => $stockEval['remaining_percent'],
                'stock_status' => $stockEval['stock_status'],
                'needs_restock' => $stockEval['needs_restock'],
            ];
        })->values()->all();
    }

    /**
     * Submit and persist a weekly inventory checkup report, updating live inventory items & verification audit trail.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submitWeeklyCheckup(array $payload, User $user): LabInventoryCheckup
    {
        self::ensureTablesExist();

        $checkupDate = Carbon::parse($payload['checkup_date'] ?? Carbon::today()->toDateString())->startOfDay();
        $weekStart = $checkupDate->copy()->startOfWeek(Carbon::SATURDAY);
        $weekEnd = $weekStart->copy()->addDays(6);
        $weekLabel = trim((string) ($payload['week_label'] ?? ''))
            ?: ('Week '.$checkupDate->isoWeek().' ('.$weekStart->format('M d').' – '.$weekEnd->format('M d, Y').')');
        $leadStaff = trim((string) ($payload['lead_staff_name'] ?? '')) ?: $user->resolvePublicActorName('Mohammad Sulieman');
        $notes = trim((string) ($payload['notes'] ?? '')) ?: null;
        $entriesInput = is_array($payload['entries'] ?? null) ? $payload['entries'] : [];

        return DB::transaction(function () use ($checkupDate, $weekStart, $weekEnd, $weekLabel, $leadStaff, $notes, $entriesInput, $user): LabInventoryCheckup {
            $baseCode = 'ANL-INV-'.$checkupDate->format('o').'W'.str_pad((string) $checkupDate->isoWeek(), 2, '0', STR_PAD_LEFT);
            $sequence = LabInventoryCheckup::where('report_code', 'like', $baseCode.'%')->count() + 1;
            $reportCode = $baseCode.'-'.$sequence;
            while (LabInventoryCheckup::where('report_code', $reportCode)->exists()) {
                $sequence++;
                $reportCode = $baseCode.'-'.$sequence;
            }

            $checkup = LabInventoryCheckup::create([
                'report_code' => $reportCode,
                'checkup_date' => $checkupDate->toDateString(),
                'week_start_date' => $weekStart->toDateString(),
                'week_end_date' => $weekEnd->toDateString(),
                'week_label' => $weekLabel,
                'lead_staff_name' => $leadStaff,
                'status' => 'submitted',
                'notes' => $notes,
                'created_by' => $user->id,
                'submitted_at' => now(),
            ]);

            $totalChecked = 0;
            $verifiedCount = 0;
            $expiredCount = 0;
            $expiringSoonCount = 0;
            $lowStockCount = 0;

            foreach ($entriesInput as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $itemName = trim((string) ($row['item_name'] ?? ''));
                $itemId = ! empty($row['inventory_item_id']) ? (int) $row['inventory_item_id'] : null;
                $inventoryItem = $itemId ? LabInventoryItem::find($itemId) : null;

                if (! $inventoryItem && $itemName === '') {
                    continue;
                }

                if (! $inventoryItem) {
                    $inventoryItem = $this->addOrUpdateChecklistItem($row, $user);
                }

                $currentQty = max(0.0, (float) ($row['current_quantity'] ?? $inventoryItem->current_quantity));
                $baselineQty = max(0.01, (float) ($row['baseline_quantity'] ?? $inventoryItem->baseline_quantity));
                $expiryRaw = trim((string) ($row['expiry_date'] ?? ($inventoryItem->expiry_date?->toDateString() ?? '')));
                $expiryDate = $expiryRaw !== '' ? Carbon::parse($expiryRaw)->toDateString() : null;
                $lotNumber = trim((string) ($row['lot_number'] ?? ($inventoryItem->lot_number ?? ''))) ?: null;
                $unit = trim((string) ($row['unit'] ?? ($inventoryItem->unit ?? 'Kit'))) ?: 'Kit';
                $category = trim((string) ($row['category'] ?? ($inventoryItem->category ?? ''))) ?: null;
                $brand = trim((string) ($row['brand'] ?? ($inventoryItem->brand ?? ''))) ?: null;
                $isVerified = filter_var($row['is_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $remarks = trim((string) ($row['remarks'] ?? '')) ?: null;

                $expiryEval = $this->evaluateExpiryStatus($expiryDate, $checkupDate);
                $stockEval = $this->evaluateStockStatus($currentQty, $baselineQty);

                $verifiedAt = $isVerified ? now() : null;
                $verifiedBy = $isVerified ? $leadStaff : null;

                $inventoryItem->update([
                    'category' => $category ?? $inventoryItem->category,
                    'brand' => $brand ?? $inventoryItem->brand,
                    'unit' => $unit,
                    'lot_number' => $lotNumber,
                    'expiry_date' => $expiryDate,
                    'baseline_quantity' => $baselineQty,
                    'current_quantity' => $currentQty,
                    'last_verified_at' => $isVerified ? $verifiedAt : $inventoryItem->last_verified_at,
                    'last_verified_by' => $isVerified ? $verifiedBy : $inventoryItem->last_verified_by,
                ]);

                LabInventoryCheckupEntry::create([
                    'checkup_id' => $checkup->id,
                    'inventory_item_id' => $inventoryItem->id,
                    'item_name' => $inventoryItem->item_name,
                    'category' => $category ?? $inventoryItem->category,
                    'brand' => $brand ?? $inventoryItem->brand,
                    'unit' => $unit,
                    'lot_number' => $lotNumber,
                    'expiry_date' => $expiryDate,
                    'baseline_quantity' => $baselineQty,
                    'current_quantity' => $currentQty,
                    'remaining_percent' => $stockEval['remaining_percent'],
                    'is_verified' => $isVerified,
                    'verified_by' => $verifiedBy,
                    'verified_at' => $verifiedAt,
                    'expiry_status' => $expiryEval['expiry_status'],
                    'stock_status' => $stockEval['stock_status'],
                    'needs_restock' => $stockEval['needs_restock'],
                    'remarks' => $remarks,
                ]);

                $totalChecked++;
                if ($isVerified) {
                    $verifiedCount++;
                }
                if ($expiryEval['expiry_status'] === 'expired') {
                    $expiredCount++;
                } elseif ($expiryEval['expiry_status'] === 'expiring_soon') {
                    $expiringSoonCount++;
                }
                if ($stockEval['needs_restock']) {
                    $lowStockCount++;
                }
            }

            $checkup->update([
                'total_items_checked' => $totalChecked,
                'verified_items_count' => $verifiedCount,
                'expired_count' => $expiredCount,
                'expiring_soon_count' => $expiringSoonCount,
                'low_stock_count' => $lowStockCount,
            ]);

            return $checkup->fresh(['entries']);
        });
    }

    /**
     * Build dashboard-ready summary metrics and top urgent expiry / restock alerts for Lab & Admin Dashboards.
     *
     * @return array<string, mixed>
     */
    public function getDashboardSummary(?Carbon $referenceDate = null): array
    {
        self::ensureTablesExist();
        $ref = ($referenceDate ? $referenceDate->copy() : Carbon::today())->startOfDay();

        $items = $this->getChecklistItemsWithAlerts($ref);

        $expiredItems = array_values(array_filter(
            $items,
            fn (array $item): bool => $item['expiry_status'] === 'expired'
        ));
        $expiringSoonItems = array_values(array_filter(
            $items,
            fn (array $item): bool => $item['expiry_status'] === 'expiring_soon'
        ));

        $expiryAlerts = array_merge($expiredItems, $expiringSoonItems);
        usort($expiryAlerts, fn (array $a, array $b): int => ($a['days_until_expiry'] ?? 9999) <=> ($b['days_until_expiry'] ?? 9999));

        $restockAlerts = array_values(array_filter(
            $items,
            fn (array $item): bool => (bool) $item['needs_restock']
        ));
        usort($restockAlerts, fn (array $a, array $b): int => $a['remaining_percent'] <=> $b['remaining_percent']);

        $criticalRestockCount = count(array_filter(
            $restockAlerts,
            fn (array $item): bool => $item['stock_status'] === 'low_restock'
        ));

        $verifiedItemsCount = count(array_filter(
            $items,
            fn (array $item): bool => ! empty($item['last_verified_at'])
        ));

        $latestCheckup = LabInventoryCheckup::orderByDesc('checkup_date')
            ->orderByDesc('id')
            ->first();

        $daysSinceLastCheckup = $latestCheckup
            ? (int) $latestCheckup->checkup_date->copy()->startOfDay()->diffInDays($ref, false)
            : null;

        $checkupDue = $latestCheckup === null || ($daysSinceLastCheckup !== null && $daysSinceLastCheckup >= 7);

        return [
            'total_items' => count($items),
            'verified_items_count' => $verifiedItemsCount,
            'expired_count' => count($expiredItems),
            'expiring_soon_count' => count($expiringSoonItems),
            'expiry_alert_count' => count($expiryAlerts),
            'low_stock_count' => count($restockAlerts),
            'critical_restock_count' => $criticalRestockCount,
            'checkup_due' => $checkupDue,
            'days_since_last_checkup' => $daysSinceLastCheckup,
            'expiry_alerts' => array_slice($expiryAlerts, 0, 8),
            'restock_alerts' => array_slice($restockAlerts, 0, 8),
            'latest_checkup' => $latestCheckup ? [
                'id' => $latestCheckup->id,
                'report_code' => $latestCheckup->report_code,
                'checkup_date' => $latestCheckup->checkup_date->toDateString(),
                'week_label' => $latestCheckup->week_label,
                'lead_staff_name' => $latestCheckup->lead_staff_name,
                'total_items_checked' => $latestCheckup->total_items_checked,
                'verified_items_count' => $latestCheckup->verified_items_count,
                'expired_count' => $latestCheckup->expired_count,
                'expiring_soon_count' => $latestCheckup->expiring_soon_count,
                'low_stock_count' => $latestCheckup->low_stock_count,
            ] : null,
        ];
    }
}
