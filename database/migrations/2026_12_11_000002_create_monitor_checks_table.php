<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('monitor_checks', function (Blueprint $table) {
            $table->id(); $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->string('result', 12); $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable(); $table->string('error_type', 120)->nullable();
            $table->string('error_message', 500)->nullable(); $table->timestamp('checked_at'); $table->timestamps();
            $table->index(['monitor_id', 'checked_at']); $table->index(['monitor_id', 'result', 'checked_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('monitor_checks'); }
};
