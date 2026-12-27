<?php

namespace App\Models;

use App\Tenancy\BelongsToTeacher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An institute teacher's share for a class and month was paid to them.
 */
#[Fillable(['teacher_id', 'offering_id', 'instructor_id', 'month', 'amount', 'note', 'paid_at', 'paid_by'])]
class TeacherPayout extends Model
{
    use BelongsToTeacher;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
