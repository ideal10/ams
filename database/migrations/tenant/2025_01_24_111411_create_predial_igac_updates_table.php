<?php

use App\Models\OrganizationUser;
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
        Schema::create('predial_igac_updates', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('file');
            $table->string('type');
            $table->boolean('processing')->default(true);
            $table->longText('exception')->nullable();
            $table->foreignIdFor(User::class)->nullable()->default(null);
            $table->timestamps();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('failed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('predial_igac_updates');
    }
};
