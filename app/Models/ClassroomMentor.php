<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomMentor extends Model
{
    use HasFactory;

    protected $table = 'classroom_mentor';

    protected $fillable = [
        'classroom_id',
        'user_id',
        'is_priority',
    ];

    protected $casts = [
        'is_priority' => 'boolean',
    ];

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
