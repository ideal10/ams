<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\OrganizationUser;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cartera_predials', function (Blueprint $table) {
            $table->id();
            $table->integer('min_deuda')->default(0);
            $table->boolean('rurales');
            $table->boolean('urbanos');
            $table->boolean('processing')->default(true);
            $table->string('path')->nullable();
            $table->longText('exception')->nullable();
            $table->foreignIdFor(User::class)->nullable()->default(null);
            $table->timestamps();
            $table->timestamp('failed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cartera_predials');
    }
};
