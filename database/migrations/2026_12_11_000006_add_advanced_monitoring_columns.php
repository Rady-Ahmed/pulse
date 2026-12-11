<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $table): void {
            $table->string('expected_keyword', 255)->nullable()->after('expected_status_code');
            $table->timestamp('ssl_expires_at')->nullable()->after('next_check_at');
            $table->string('ssl_issuer', 255)->nullable()->after('ssl_expires_at');
            $table->timestamp('ssl_checked_at')->nullable()->after('ssl_issuer');
            $table->unsignedSmallInteger('ssl_last_alert_days')->nullable()->after('ssl_checked_at');
            $table->boolean('is_public')->default(false)->after('ssl_last_alert_days');
            $table->string('public_slug', 64)->nullable()->unique()->after('is_public');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('report_frequency', 16)->default('daily')->after('password');
            $table->timestamp('last_report_sent_at')->nullable()->after('report_frequency');
        });
    }

    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table): void {
            $table->dropUnique(['public_slug']);
            $table->dropColumn([
                'expected_keyword',
                'ssl_expires_at',
                'ssl_issuer',
                'ssl_checked_at',
                'ssl_last_alert_days',
                'is_public',
                'public_slug',
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['report_frequency', 'last_report_sent_at']);
        });
    }
};
