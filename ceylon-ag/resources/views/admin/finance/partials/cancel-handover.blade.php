{{-- Cancel one handover ($s): reason required; the record stays, marked cancelled. --}}
<x-confirm-action :action="route('admin.finance.settlements.void', $s)" title="Cancel handover {{ $s->reference }}?" button="Cancel" color="danger" icon="bi-slash-circle" confirm="Cancel handover">
    <div class="small">
        <div><strong>{{ \App\Support\Money::format($s->amount) }}</strong> from <strong>{{ $s->rider->name }}</strong>, received {{ $s->received_at->local()->format('d M Y, h:i A') }} by {{ $s->receiver->name }}.</div>
        <ul class="mt-2 mb-0 text-secondary">
            <li>It stops counting: {{ $s->rider->name }} will owe {{ \App\Support\Money::format($s->amount) }} more.</li>
            <li>The handover stays in the history and on its receipt, marked CANCELLED, with your name, the time and the reason.</li>
        </ul>
    </div>
    <x-slot:fields><label class="form-label small mt-3 mb-1">Reason for cancelling</label><input name="reason" minlength="3" maxlength="255" class="form-control form-control-sm" required placeholder="e.g. Recorded twice"></x-slot:fields>
</x-confirm-action>
