<?php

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
        Schema::create('esbtp_academic_reference_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reference_id');
            $table->foreign('reference_id', 'acad_ref_approval_ref_fk')->references('id')->on('esbtp_academic_reference_versions')->restrictOnDelete();
            $table->char('empreinte', 64);
            $table->string('status', 12)->default('pending');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('motif', 500);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_decision', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['reference_id', 'id'], 'acad_ref_approval_history');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('esbtp_academic_reference_approvals');
    }
};
