<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\Payment;
use App\Models\PaymentLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * An institute teacher looks at the payments of their own classes, when
 * Settings → Teachers allows it. Read only: no slip, no other classes on
 * the same slip, no total, no actions. So they can remind the office of a
 * payment that was missed.
 */
class ClassPaymentController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->seesClassPayments(), 403);

        $classes = Offering::query()->manageableBy($user)->orderBy('title')->get(['id', 'title']);
        $classId = (int) $request->query('class');
        $status = in_array($request->query('status'), [Payment::PENDING, Payment::APPROVED, Payment::REJECTED], true) ? $request->query('status') : null;

        $lines = PaymentLine::query()
            ->whereIn('offering_id', $classId && $classes->contains('id', $classId) ? [$classId] : $classes->pluck('id'))
            ->when($status, fn ($q) => $q->whereHas('payment', fn ($p) => $p->where('status', $status)))
            ->with(['payment.student.user', 'offering'])
            ->latest('id')
            ->paginate(25)->withQueryString();

        return view('manage.payments.teacher', [
            'lines' => $lines,
            'classes' => $classes,
            'classId' => $classId,
            'status' => $status,
        ]);
    }
}
