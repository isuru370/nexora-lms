<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A student was reminded of a class month's fee (in the app and / or SMS).
 * sent_by null: sent by itself on the site's reminder day.
 */
#[Fillable(['teacher_id', 'student_id', 'offering_id', 'month', 'in_app', 'sms', 'announcement_id', 'sent_by', 'sent_at'])]
class FeeReminder extends Model
{
    use BelongsToTeacher;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['in_app' => 'boolean', 'sms' => 'boolean', 'sent_at' => 'datetime'];
    }
}
