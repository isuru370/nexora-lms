<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A student opened an announcement. Scoped through its announcement.
 */
#[Fillable(['announcement_id', 'student_id', 'read_at'])]
class AnnouncementRead extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
