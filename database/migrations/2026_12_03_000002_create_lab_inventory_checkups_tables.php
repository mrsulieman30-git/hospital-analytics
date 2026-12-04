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
        if (! Schema::hasTable('lab_inventory_items')) {
            Schema::create('lab_inventory_items', function (Blueprint $table) {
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
            Schema::create('lab_inventory_checkups', function (Blueprint $table) {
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
            Schema::create('lab_inventory_checkup_entries', function (Blueprint $table) {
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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lab_inventory_checkup_entries');
        Schema::dropIfExists('lab_inventory_checkups');
        Schema::dropIfExists('lab_inventory_items');
    }
};
