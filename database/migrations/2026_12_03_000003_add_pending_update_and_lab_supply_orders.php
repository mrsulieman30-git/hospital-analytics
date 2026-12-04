<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('daily_reports')) {
            Schema::table('daily_reports', function (Blueprint $table): void {
                if (! Schema::hasColumn('daily_reports', 'has_pending_update')) {
                    $table->boolean('has_pending_update')->default(false)->after('status')->index();
                }
                if (! Schema::hasColumn('daily_reports', 'pending_update_data')) {
                    $table->json('pending_update_data')->nullable()->after('form_data');
                }
                if (! Schema::hasColumn('daily_reports', 'pending_update_meta')) {
                    $table->json('pending_update_meta')->nullable()->after('pending_update_data');
                }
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
                $table->string('status', 30)->default('waiting')->index(); // waiting | supplied
                $table->string('source', 30)->default('manual'); // nil_report | low_stock | manual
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
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lab_inventory_supply_orders');

        if (Schema::hasTable('daily_reports')) {
            Schema::table('daily_reports', function (Blueprint $table): void {
                $cols = array_filter([
                    Schema::hasColumn('daily_reports', 'has_pending_update') ? 'has_pending_update' : null,
                    Schema::hasColumn('daily_reports', 'pending_update_data') ? 'pending_update_data' : null,
                    Schema::hasColumn('daily_reports', 'pending_update_meta') ? 'pending_update_meta' : null,
                ]);
                if (! empty($cols)) {
                    $table->dropColumn(array_values($cols));
                }
            });
        }
    }
};
