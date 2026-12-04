<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders a shop has sent to the platform for production (App\Models\ProductionOrder).
 * Items, prices and the ship-to address are snapshots taken when the order was sent.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('production_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('queued');
            $table->string('ship_to', 10);
            $table->json('shipping_address');
            $table->json('items');
            $table->decimal('wholesale_total', 10, 2)->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('carrier', 100)->nullable();
            $table->text('shop_notes')->nullable();
            $table->text('platform_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'sent_at']);
            $table->index(['shop_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_orders');
    }
};
