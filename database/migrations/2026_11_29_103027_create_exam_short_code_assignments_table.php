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
        Schema::create('exam_short_code_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('exam_short_code_id')->constrained('exam_short_codes')->cascadeOnDelete();
            $table->string('title');
            $table->decimal('total_marks', 10, 2)->default(100);
            $table->decimal('pass_mark', 10, 2)->default(0);
            $table->decimal('acceptance', 10, 2)->default(1);
            $table->timestamps();

            $table->unique(['school_class_id', 'exam_short_code_id'], 'exam_short_code_assignments_class_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exam_short_code_assignments');
    }
};
