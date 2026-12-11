<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->unique()->constrained('classrooms')->onDelete('cascade');
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_sunday')->default(false);
            $table->boolean('is_monday')->default(false);
            $table->boolean('is_tuesday')->default(false);
            $table->boolean('is_wednesday')->default(false);
            $table->boolean('is_thursday')->default(false);
            $table->boolean('is_friday')->default(false);
            $table->boolean('is_saturday')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_schedules');
    }
};
