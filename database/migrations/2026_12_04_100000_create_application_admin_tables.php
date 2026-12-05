<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_aplikasi', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('admin_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_id')->constrained('admin_aplikasi')->restrictOnDelete();
            $table->string('action', 60);
            $table->string('target');
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('otp_delivery_events', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 64)->unique();
            $table->string('purpose', 20);
            $table->string('recipient_domain');
            $table->string('status', 20)->index();
            $table->string('reason', 60)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_delivery_events');
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('admin_aplikasi');
    }
};
