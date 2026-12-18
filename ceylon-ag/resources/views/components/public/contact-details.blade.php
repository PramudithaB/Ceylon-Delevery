{{-- Only the contact details set in config/ceylon.php (.env CEYLON_CONTACT_*). --}}
@php $c = config('ceylon.contact', []); @endphp
<ul {{ $attributes->class(['list-unstyled contact-list mb-0']) }}>
    @if(! empty($c['phone']))
        <li><i class="bi bi-telephone" aria-hidden="true"></i><span><span class="visually-hidden">Phone: </span><a href="tel:{{ preg_replace('/[^0-9+]/', '', $c['phone']) }}">{{ $c['phone'] }}</a></span></li>
    @endif
    @if(! empty($c['whatsapp']))
        <li><i class="bi bi-whatsapp" aria-hidden="true"></i><span><span class="visually-hidden">WhatsApp: </span><a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $c['whatsapp']) }}" rel="noopener" target="_blank">{{ $c['whatsapp'] }}</a></span></li>
    @endif
    @if(! empty($c['email']))
        <li><i class="bi bi-envelope" aria-hidden="true"></i><span><span class="visually-hidden">Email: </span><a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a></span></li>
    @endif
    @if(! empty($c['address']))
        <li><i class="bi bi-geo-alt" aria-hidden="true"></i><span><span class="visually-hidden">Address: </span>{{ $c['address'] }}</span></li>
    @endif
    @if(! empty($c['hours']))
        <li><i class="bi bi-clock" aria-hidden="true"></i><span><span class="visually-hidden">Hours: </span>{{ $c['hours'] }}</span></li>
    @endif
</ul>
