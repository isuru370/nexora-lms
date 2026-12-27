{{-- An institute teacher: payments of their own classes, read only. --}}
<x-layouts.manage :title="__('Payments')" :subtitle="__('Payments for your classes. The office checks the slips; tell them if one is missed.')">
    <form method="GET" class="mb-5 flex flex-wrap items-center gap-3">
        <div class="flex gap-1 rounded-xl bg-slate-100 p-1">
            @foreach (['' => __('All'), 'pending' => __('Waiting'), 'approved' => __('Approved'), 'rejected' => __('Rejected')] as $value => $label)
                <a href="{{ route('manage.class-payments', array_filter(['status' => $value ?: null, 'class' => $classId ?: null])) }}"
                   @class(['rounded-lg px-3 py-1.5 text-sm font-medium transition', 'bg-white text-slate-900 shadow-sm' => ($status ?? '') === $value, 'text-slate-500 hover:text-slate-800' => ($status ?? '') !== $value])>{{ $label }}</a>
            @endforeach
        </div>
        @if ($classes->count() > 1)
            <input type="hidden" name="status" value="{{ $status }}">
            <select name="class" onchange="this.form.submit()" class="ml-auto h-10 rounded-xl border-0 px-3 text-sm ring-1 ring-slate-200">
                <option value="">{{ __('All my classes') }}</option>
                @foreach ($classes as $c)
                    <option value="{{ $c->id }}" @selected($classId === $c->id)>{{ $c->title }}</option>
                @endforeach
            </select>
        @endif
    </form>

    <x-ui.card :padding="false">
        @forelse ($lines as $line)
            @php $p = $line->payment; @endphp
            <div class="flex flex-wrap items-center gap-4 border-b border-slate-100 px-5 py-3.5 last:border-0 sm:px-6">
                <x-ui.avatar :src="$p->student->user->photoUrl()" :initials="$p->student->user->initials()" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-slate-900">{{ $p->student->user->name }} <span class="font-normal text-slate-500">· {{ $p->student->student_code }}</span></p>
                    <p class="truncate text-xs text-slate-500">{{ $line->title() }} · {{ $p->method === 'cash' ? __('Cash') : __('Slip') }} · {{ $p->created_at->timezone(config('nexora.display_timezone'))->format('d M Y') }}</p>
                    @if ($p->status === 'rejected' && $p->reject_reason)
                        <p class="mt-0.5 truncate text-xs text-red-700">{{ $p->reject_reason }}</p>
                    @endif
                </div>
                <span class="text-sm font-semibold tabular-nums text-slate-900">{{ $line->amountLabel() }}</span>
                @if ($p->status === 'void') <x-ui.badge color="red">{{ $p->receipt_no }} · {{ __('VOID') }}</x-ui.badge>
                @elseif ($p->isApproved()) <x-ui.badge color="green">{{ $p->receipt_no }}</x-ui.badge>
                @elseif ($p->status === 'rejected') <x-ui.badge color="red">{{ __('Rejected') }}</x-ui.badge>
                @else <x-ui.badge color="amber">{{ __('Waiting') }}</x-ui.badge> @endif
            </div>
        @empty
            <x-ui.empty-state icon="wallet" :title="__('No payments yet')" :description="__('When students of your classes pay, they show here.')" />
        @endforelse
    </x-ui.card>

    @if ($lines->hasPages())
        <div class="mt-4">{{ $lines->links() }}</div>
    @endif
</x-layouts.manage>
