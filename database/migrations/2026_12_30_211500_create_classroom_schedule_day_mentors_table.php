<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_schedule_day_mentors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')
                ->constrained('classroom_schedules')
                ->onDelete('cascade');
            $table->unsignedTinyInteger('day_of_week'); // 0 = Minggu .. 6 = Sabtu (Carbon::dayOfWeek)
            $table->foreignId('mentor_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['schedule_id', 'day_of_week'], 'classroom_schedule_day_mentors_schedule_day_unique');
            $table->index('mentor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_schedule_day_mentors');
    }
};
