@php $contact = array_filter(config('ceylon.contact', [])); $home = route('home'); @endphp
<footer class="public-footer">
    <div class="container">
        <div class="row g-4 g-lg-5">
            <div class="col-lg-5">
                <x-public.logo light />
                <p class="mt-3 mb-0 text-white-50 footer-about">Ceylon AG delivers parcels and keeps every step on record, so you can follow your delivery from registration to your door.</p>
            </div>
            <div class="col-6 col-lg-2">
                <h2 class="footer-title">Quick links</h2>
                <ul class="list-unstyled footer-links">
                    <li><a href="{{ $home }}#top">Home</a></li>
                    <li><a href="{{ $home }}#how-it-works">How it works</a></li>
                    <li><a href="{{ $home }}#about">About Us</a></li>
                    <li><a href="{{ $home }}#contact">Contact Us</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h2 class="footer-title">Tracking</h2>
                <ul class="list-unstyled footer-links">
                    <li><a href="{{ $home }}#track">Track your parcel</a></li>
                    <li><a href="{{ route('login') }}">Staff login</a></li>
                    @if(Route::has('register'))<li><a href="{{ route('register') }}">Delivery Man registration</a></li>@endif
                </ul>
            </div>
            <div class="col-lg-3">
                <h2 class="footer-title">Contact</h2>
                @if($contact)
                    <x-public.contact-details class="footer-contact" />
                @else
                    <a href="{{ $home }}#contact" class="btn btn-outline-light rounded-pill btn-sm px-3">Contact Us</a>
                @endif
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; {{ date('Y') }} Ceylon AG. All rights reserved.</span>
            <a href="#top" class="text-white-50 text-decoration-none"><i class="bi bi-arrow-up-circle me-1"></i>Back to top</a>
        </div>
    </div>
</footer>
