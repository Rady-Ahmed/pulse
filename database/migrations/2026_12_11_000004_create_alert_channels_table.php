<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('alert_channels', function (Blueprint $table) {
            $table->id(); $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16); $table->string('destination', 255); $table->text('secret')->nullable();
            $table->boolean('is_enabled')->default(true); $table->timestamps();
            $table->unique(['monitor_id', 'type', 'destination']);
        });
    }
    public function down(): void { Schema::dropIfExists('alert_channels'); }
};
