@php
    $c = config('ceylon.contact', []);
    $primary = match (true) {
        ! empty($c['email']) => ['mailto:'.$c['email'], 'bi-envelope', 'Email Us'],
        ! empty($c['phone']) => ['tel:'.preg_replace('/[^0-9+]/', '', $c['phone']), 'bi-telephone', 'Call Us'],
        ! empty($c['whatsapp']) => ['https://wa.me/'.preg_replace('/[^0-9]/', '', $c['whatsapp']), 'bi-whatsapp', 'Message Us'],
        default => null,
    };
@endphp
<section class="public-section pt-0" id="contact" aria-labelledby="contact-title">
    <div class="container">
        <div class="contact-card">
            <div class="row g-4 align-items-center">
                <div class="col-lg-7">
                    <x-public.section-heading eyebrow="Contact & support" title="Need help with a delivery?" :center="false" :light="true" class="mb-0" id="contact-title">
                        Have your Order ID or Waybill ID ready, and our team will help you with your parcel.
                    </x-public.section-heading>
                </div>
                <div class="col-lg-5">
                    @if(array_filter($c))
                        <x-public.contact-details class="contact-list-light mb-3" />
                    @endif
                    <div class="d-flex flex-column flex-sm-row gap-2">
                        @if($primary)
                            <a href="{{ $primary[0] }}" class="btn btn-gold btn-lg rounded-pill px-4" @if(str_starts_with($primary[0], 'https')) target="_blank" rel="noopener" @endif><i class="bi {{ $primary[1] }} me-2"></i>Contact Us</a>
                        @endif
                        <a href="#track" @class(['btn btn-lg rounded-pill px-4', 'btn-outline-light' => $primary, 'btn-gold' => ! $primary])><i class="bi bi-search me-2"></i>Track Your Parcel</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
