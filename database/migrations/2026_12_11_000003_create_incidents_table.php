<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id(); $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('started_by_check_id')->nullable()->constrained('monitor_checks')->nullOnDelete();
            $table->foreignId('resolved_by_check_id')->nullable()->constrained('monitor_checks')->nullOnDelete();
            $table->string('status', 16)->default('open'); $table->string('reason', 500)->nullable();
            $table->timestamp('started_at'); $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('duration_seconds')->nullable(); $table->timestamps();
            $table->index(['monitor_id', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('incidents'); }
};
