@php
    $home = route('home');
    $links = [
        ['Home', $home.'#top'],
        ['Track Parcel', $home.'#track'],
        ['About Us', $home.'#about'],
        ['Contact Us', $home.'#contact'],
    ];
@endphp
<header class="public-nav-wrap sticky-top">
    <nav class="navbar navbar-expand-lg public-nav" aria-label="Main">
        <div class="container">
            <a class="navbar-brand py-0" href="{{ $home }}" aria-label="Ceylon AG home"><x-public.logo /></a>
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#public-menu" aria-controls="public-menu" aria-expanded="false" aria-label="Open menu">
                <i class="bi bi-list fs-2 text-ceylon"></i>
            </button>
            <div class="collapse navbar-collapse" id="public-menu">
                <ul class="navbar-nav mx-auto gap-lg-1">
                    @foreach($links as [$label, $href])
                        <li class="nav-item"><a class="nav-link" href="{{ $href }}">{{ $label }}</a></li>
                    @endforeach
                </ul>
                <div class="d-flex flex-column flex-lg-row gap-2 mt-2 mt-lg-0">
                    @auth
                        <a class="btn btn-outline-ceylon rounded-pill px-4" href="{{ route('dashboard') }}"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
                    @else
                        <a class="btn btn-outline-ceylon rounded-pill px-4" href="{{ route('login') }}"><i class="bi bi-box-arrow-in-right me-1"></i>Login</a>
                    @endauth
                    <a class="btn btn-ceylon rounded-pill px-4" href="{{ $home }}#track"><i class="bi bi-search me-1"></i>Track</a>
                </div>
            </div>
        </div>
    </nav>
</header>
