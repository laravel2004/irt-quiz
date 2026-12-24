<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Classroom extends Model
{
    use HasFactory;

    protected $table = 'classrooms';

    protected $fillable = [
        'name',
        'description',
        'total_meetings',
        'is_active',
    ];

    protected $casts = [
        'total_meetings' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Relasi 1:N ke tabel transaksi classroom_mentor.
     */
    public function classroomMentors(): HasMany
    {
        return $this->hasMany(ClassroomMentor::class, 'classroom_id');
    }

    /**
     * Relasi 1:N ke tabel transaksi classroom_student.
     */
    public function classroomStudents(): HasMany
    {
        return $this->hasMany(ClassroomStudent::class, 'classroom_id');
    }

    /**
     * Relasi N:M ke User (Mentor dengan role admin_sesi).
     * Diurutkan agar mentor utama (is_priority = true) selalu tampil paling atas.
     */
    public function mentors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_mentor', 'classroom_id', 'user_id')
            ->withPivot('is_priority')
            ->withTimestamps()
            ->orderByPivot('is_priority', 'desc')
            ->orderBy('users.name');
    }

    /**
     * Relasi N:M khusus untuk mengambil Mentor Utama (is_priority = true).
     */
    public function priorityMentors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_mentor', 'classroom_id', 'user_id')
            ->withPivot('is_priority')
            ->wherePivot('is_priority', true)
            ->withTimestamps();
    }

    /**
     * Relasi N:M ke User (Siswa dengan role basic).
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_student', 'classroom_id', 'user_id')
            ->withTimestamps()
            ->orderBy('users.name');
    }

    /**
     * Relasi 1:1 ke master jadwal classroom_schedules.
     */
    public function schedule(): HasOne
    {
        return $this->hasOne(ClassroomSchedule::class, 'classroom_id');
    }

    /**
     * Relasi 1:N ke transaksi absensi classroom_attendances.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(ClassroomAttendance::class, 'classroom_id');
    }
}
