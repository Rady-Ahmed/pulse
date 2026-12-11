<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('monitors', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120); $table->string('url', 2048); $table->string('method', 8)->default('GET');
            $table->unsignedInteger('interval_seconds')->default(300); $table->unsignedTinyInteger('timeout_seconds')->default(10);
            $table->unsignedSmallInteger('expected_status_code')->default(200); $table->unsignedTinyInteger('failure_threshold')->default(2);
            $table->boolean('is_active')->default(true); $table->string('current_status', 16)->default('pending');
            $table->timestamp('last_checked_at')->nullable(); $table->timestamp('next_check_at')->nullable();
            $table->timestamps(); $table->index(['is_active', 'next_check_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('monitors'); }
};
