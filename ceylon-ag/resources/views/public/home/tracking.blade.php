{{-- The main feature: customers track a parcel without logging in. --}}
<section class="track-section" id="track" aria-labelledby="track-title">
    <div class="container">
        <div class="track-card">
            <div class="row g-4 align-items-center">
                <div class="col-lg-5">
                    <span class="section-eyebrow">Parcel tracking</span>
                    <h2 id="track-title" class="pub-section-title mb-2">Track Your Parcel</h2>
                    <p class="section-lead mb-0">Enter your Order ID or Waybill ID to check your latest delivery status.</p>
                </div>
                <div class="col-lg-7">
                    <x-public.track-form :value="$trackId ?? ''" :error="$trackError ?? null" />
                </div>
            </div>
            <div id="track-result" class="track-result" tabindex="-1" aria-live="polite">
                @isset($track)
                    @if($track)@include('public.tracking.result', ['track' => $track])@endif
                @endisset
            </div>
        </div>
    </div>
</section>
