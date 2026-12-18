{{--
    A button that asks for confirmation in a dialog before sending a POST.
    <x-confirm-action :action="route(...)" title="Deactivate rider?" button="Deactivate" color="danger" icon="bi-pause-circle">
        Explanation shown in the dialog. Extra form fields can go in the <x-slot:fields> slot.
    </x-confirm-action>
--}}
@props(['action', 'title', 'button', 'color' => 'primary', 'icon' => null, 'confirm' => null, 'size' => 'sm', 'method' => 'POST', 'outline' => true])
@php $id = 'confirm-'.Str::random(8); @endphp
<button type="button" {{ $attributes->class(['btn', "btn-{$size}", ($outline ? 'btn-outline-' : 'btn-').$color]) }} data-bs-toggle="modal" data-bs-target="#{{ $id }}">
    @if($icon)<i class="bi {{ $icon }} me-1"></i>@endif{{ $button }}
</button>
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ $action }}" class="modal-content" onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            @if(strtoupper($method) !== 'POST')@method($method)@endif
            <div class="modal-header">
                <h2 class="modal-title h5" id="{{ $id }}-title">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-0">{{ $slot }}</div>
                {{ $fields ?? '' }}
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-{{ $color }}">{{ $confirm ?? $button }}</button>
            </div>
        </form>
    </div>
</div>
