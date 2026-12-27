<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Models\OfferingItem;
use App\Models\PaymentLine;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A class's extras (seminar, tute pack, paper): each paid once per student.
 * Anyone with "payments" (an institute teacher: their own classes).
 */
class OfferingItemController extends Controller
{
    public function store(Request $request, Offering $offering): RedirectResponse
    {
        $this->ensure($request, $offering);
        $item = $offering->items()->create($this->validated($request) + ['sort' => (int) $offering->items()->max('sort') + 1]);
        AuditLogger::log('class.item.created', $item, ['name' => $item->name, 'amount' => (float) $item->amount]);

        return $this->back($offering, __('":name" added.', ['name' => $item->name]));
    }

    public function update(Request $request, Offering $offering, OfferingItem $item): RedirectResponse
    {
        $this->ensure($request, $offering);
        $data = $this->validated($request);

        // Once someone paid, the amount stays: change the name or turn it off instead.
        if ($this->used($item) && (float) $data['amount'] !== (float) $item->amount) {
            return back()->withErrors(['item' => __('Students already paid for ":name", so its amount cannot change. Add a new one instead.', ['name' => $item->name])]);
        }

        $item->update($data);
        AuditLogger::log('class.item.updated', $item, array_keys($item->getChanges()));

        return $this->back($offering, __('Saved.'));
    }

    public function destroy(Request $request, Offering $offering, OfferingItem $item): RedirectResponse
    {
        $this->ensure($request, $offering);

        if ($this->used($item)) {
            $item->update(['is_active' => false]);

            return $this->back($offering, __('Students already paid for ":name", so it is kept and turned off.', ['name' => $item->name]));
        }

        $item->delete();
        AuditLogger::log('class.item.deleted', $item, ['name' => $item->name]);

        return $this->back($offering, __('Deleted.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'online' => ['nullable', 'boolean'],
            'show_until' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => trim($data['name']), 'amount' => $data['amount'],
            'online' => $request->boolean('online'), 'show_until' => $data['show_until'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ];
    }

    private function used(OfferingItem $item): bool
    {
        return PaymentLine::query()->where('offering_item_id', $item->id)->exists();
    }

    private function ensure(Request $request, Offering $offering): void
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($offering->isManageableBy($user), 404);
    }

    private function back(Offering $offering, string $message): RedirectResponse
    {
        return redirect()->to(route('manage.classes.show', $offering).'#extras')->with('status', $message);
    }
}
