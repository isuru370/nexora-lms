<x-layouts.manage :title="__('Payments')" :subtitle="__('Check the slips students send, and see what is paid.')">
    @include('manage.payments._tabs', ['active' => 'slips'])
    <div class="mb-5 flex flex-wrap items-center gap-3">
        <div class="flex gap-1 rounded-xl bg-slate-100 p-1">
            @foreach (['pending' => __('Waiting'), 'approved' => __('Approved'), 'rejected' => __('Rejected')] as $value => $label)
                <a href="{{ route('manage.payments.index', array_filter(['status' => $value === 'pending' ? null : $value, 'class' => $classId ?: null])) }}"
                   @class(['rounded-lg px-3 py-1.5 text-sm font-medium transition', 'bg-white text-slate-900 shadow-sm' => $status === $value, 'text-slate-500 hover:text-slate-800' => $status !== $value])>
                    {{ $label }} @if ($value === 'pending' && $counts) <span class="ml-1 rounded-full bg-amber-400 px-1.5 text-[11px] font-bold text-amber-950">{{ $counts }}</span> @endif
                </a>
            @endforeach
        </div>
        @if ($classes->count() > 1)
            <form method="GET" class="ml-auto">
                <input type="hidden" name="status" value="{{ $status === 'pending' ? '' : $status }}">
                <select name="class" onchange="this.form.submit()" class="h-10 rounded-xl border-0 px-3 text-sm ring-1 ring-slate-200">
                    <option value="">{{ __('All classes') }}</option>
                    @foreach ($classes as $c)
                        <option value="{{ $c->id }}" @selected($classId === $c->id)>{{ $c->title }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>

    <x-ui.card :padding="false">
        @forelse ($payments as $p)
            <a href="{{ route('manage.payments.show', $p) }}" class="flex flex-wrap items-center gap-4 border-b border-slate-100 px-5 py-3.5 transition last:border-0 hover:bg-slate-50 sm:px-6">
                <x-ui.avatar :src="$p->student?->user?->photoUrl()" :initials="$p->student?->user?->initials() ?? mb_substr($p->payerName(), 0, 2)" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-slate-900">{{ $p->payerName() }} @if ($p->student) <span class="font-normal text-slate-500">· {{ $p->student->student_code }}</span> @endif</p>
                    <p class="truncate text-xs text-slate-500">{{ $p->summary() }} · {{ $p->method === 'cash' ? __('Cash') : __('Slip') }} · {{ $p->created_at->diffForHumans() }}</p>
                </div>
                <span class="text-sm font-semibold tabular-nums text-slate-900">{{ $p->amountLabel() }}</span>
                @if ($p->status === 'void') <x-ui.badge color="red">{{ $p->receipt_no }} · {{ __('VOID') }}</x-ui.badge>
                @elseif ($p->isApproved()) <x-ui.badge color="green">{{ $p->receipt_no }}</x-ui.badge>
                @elseif ($p->status === 'rejected') <x-ui.badge color="red">{{ __('Rejected') }}</x-ui.badge>
                @else <x-ui.badge color="amber">{{ __('Check') }}</x-ui.badge> @endif
            </a>
        @empty
            <x-ui.empty-state icon="check-circle" :title="$status === 'pending' ? __('No slips waiting') : __('Nothing here yet')"
                :description="$status === 'pending' ? __('When a student sends a slip, it shows here.') : null" />
        @endforelse
    </x-ui.card>

    @if ($payments->hasPages())
        <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</x-layouts.manage>
