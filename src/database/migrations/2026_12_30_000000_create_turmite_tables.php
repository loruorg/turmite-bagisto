<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turmite_invoices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('order_id')->unique();
            $table->string('turmite_id', 20);
            $table->string('key', 40);
            $table->decimal('amount', 20, 4);
            $table->string('url', 1024);
            $table->timestamps();
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });

        // Amounts and IDs of a payment are text: a coin can have 18 decimals, and an ID can be larger than an integer.
        Schema::create('turmite_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('order_id');
            $table->string('payment_id', 20);
            $table->string('status', 32);
            $table->string('actually_paid', 80);
            $table->string('pay_amount', 80);
            $table->string('pay_currency', 32);
            $table->string('network', 32);
            $table->string('payin_hash', 128);
            $table->unsignedBigInteger('payment_updated_at');
            $table->timestamps();
            $table->unique(['order_id', 'payment_id', 'status', 'actually_paid']);
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turmite_events');
        Schema::dropIfExists('turmite_invoices');
    }
};
