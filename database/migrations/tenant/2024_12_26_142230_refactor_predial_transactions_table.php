<?php

use App\Models\Tesoreria\FacturaPredial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('teso_transacciones');

        Schema::create('predial_transactions', function (Blueprint $table) {
            $table->uuid();
            $table->enum('status', ['pending', 'success', 'failed'])->default('pending');
            $table->double('amount')->default(0);
            $table->foreignIdFor(FacturaPredial::class)->constrained();
            $table->string('payment_provider')->nullable();
            $table->json('data_transaction')->nullable(); // Data stored when the transaction is created
            $table->json('data_webhook')->nullable(); // Data stored when a webhook is received
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('predial_transactions');
    }
};
