<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id(); $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_channel_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 32); $table->string('status', 16); $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable(); $table->timestamps();
            $table->index(['incident_id', 'event']);
        });
    }
    public function down(): void { Schema::dropIfExists('notification_logs'); }
};
