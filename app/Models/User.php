<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'phone', 'age', 'address', 'role', 'jenjang'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin()
    {
        return in_array($this->role, ['superadmin', 'admin_sesi', 'admin']);
    }

    public function registrations()
    {
        return $this->hasMany(ExamSessionParticipant::class, 'user_id');
    }

    public function xp()
    {
        return $this->hasOne(UserXp::class);
    }

    public function mentoredClassrooms()
    {
        return $this->belongsToMany(Classroom::class, 'classroom_mentor', 'user_id', 'classroom_id')
            ->withPivot('is_priority')
            ->withTimestamps();
    }

    public function enrolledClassrooms()
    {
        return $this->belongsToMany(Classroom::class, 'classroom_student', 'user_id', 'classroom_id')
            ->withTimestamps();
    }
}
