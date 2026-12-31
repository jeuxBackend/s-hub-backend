<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->constrained('users')->cascadeOnDelete();
            // Set when a family member (logged in as the parent) made the request.
            $table->foreignId('requested_by_family_member_id')->nullable()->constrained('family_members')->nullOnDelete();
            $table->string('type', 10); // extend | early
            $table->date('pickup_date');
            $table->time('scheduled_time')->nullable(); // normal pickup time at the time of the request
            $table->time('requested_time');
            $table->text('reason')->nullable();
            $table->string('status', 10)->default('pending'); // pending | approved | declined
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps(); // created_at = exact moment the request was submitted
            $table->index(['institution_id', 'status']);
            $table->index(['student_id', 'pickup_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_requests');
    }
};
