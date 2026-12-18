{{-- Verify / reject / review / void buttons for one collection ($c). --}}
@php use App\Enums\CollectionStatus; @endphp
<div class="d-flex flex-wrap gap-1 justify-content-end">
    @if($c->status === CollectionStatus::PendingVerification)
        <x-confirm-action :action="route('admin.finance.collections.verify', $c)" title="Verify payment?" button="Verify" color="success" icon="bi-patch-check" :outline="false">
            Confirm that {{ $c->payment_method->label() }} payment <strong class="font-monospace">{{ $c->payment_reference }}</strong> of {{ \App\Support\Money::format($c->collected_amount) }} arrived in the company's account.
            <x-slot:fields><label class="form-label small mt-3 mb-1">Note (optional)</label><input name="note" maxlength="255" class="form-control form-control-sm"></x-slot:fields>
        </x-confirm-action>
        <x-confirm-action :action="route('admin.finance.collections.reject', $c)" title="Reject payment?" button="Reject" color="danger" icon="bi-x-circle">
            The payment was not found. It won't count as collected and the parcel shows as COD outstanding.
            <x-slot:fields><label class="form-label small mt-3 mb-1">Reason</label><input name="note" maxlength="255" class="form-control form-control-sm" required></x-slot:fields>
        </x-confirm-action>
    @endif
    @if($c->review_status === 'pending' && $c->active_key)
        <x-confirm-action :action="route('admin.finance.collections.review', $c)" title="Review difference" button="Review" color="warning" icon="bi-exclamation-triangle" confirm="Save decision">
            Expected {{ \App\Support\Money::format($c->expected_amount) }}, collected {{ \App\Support\Money::format($c->collected_amount) }} (difference {{ \App\Support\Money::format($c->difference) }}).
            @if($c->remarks)<div class="small mt-2">Rider's remark: <em>{{ $c->remarks }}</em></div>@endif
            <x-slot:fields>
                <div class="form-check mt-3"><input class="form-check-input" type="radio" name="decision" value="approve" id="d-a-{{ $c->id }}" checked><label class="form-check-label" for="d-a-{{ $c->id }}">Accept the difference</label></div>
                @if((float) $c->difference < 0 && $c->rider_id)
                    <div class="form-check"><input class="form-check-input" type="radio" name="decision" value="charge" id="d-c-{{ $c->id }}"><label class="form-check-label" for="d-c-{{ $c->id }}">Charge the shortfall to the rider</label></div>
                @endif
                <label class="form-label small mt-2 mb-1">Note (required to charge)</label><input name="note" maxlength="255" class="form-control form-control-sm">
            </x-slot:fields>
        </x-confirm-action>
    @endif
    @if(in_array($c->status, [CollectionStatus::Collected, CollectionStatus::PendingVerification, CollectionStatus::Verified], true))
        <x-confirm-action :action="route('admin.finance.collections.void', $c)" title="Void this collection?" button="Void" color="secondary" icon="bi-slash-circle">
            Use this when the collection was recorded wrongly. It stays in the history, stops counting, and a correct one can be recorded.
            <x-slot:fields><label class="form-label small mt-3 mb-1">Reason</label><input name="reason" maxlength="255" class="form-control form-control-sm" required></x-slot:fields>
        </x-confirm-action>
    @endif
</div>
