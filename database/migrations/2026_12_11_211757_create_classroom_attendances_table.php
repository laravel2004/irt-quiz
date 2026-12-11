<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('classroom_schedules')->onDelete('cascade');
            $table->foreignId('classroom_id')->constrained('classrooms')->onDelete('cascade');
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('meeting_date');
            $table->string('screenshoot_zoom')->nullable();
            $table->string('file_materi')->nullable();
            $table->string('link_materi', 2048)->nullable();
            $table->string('link_record_zoom', 2048)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'meeting_date'], 'classroom_attendance_schedule_date_unique');
            $table->index(['mentor_id', 'meeting_date']);
            $table->index(['classroom_id', 'meeting_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_attendances');
    }
};
