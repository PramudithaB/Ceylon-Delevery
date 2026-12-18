<nav class="navbar navbar-expand-lg navbar-dark bg-ceylon shadow-sm">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand fw-bold" href="{{ auth()->user()?->isAdmin() ? route('admin.dashboard') : route('delivery.dashboard') }}">
            Ceylon AG
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#ceylonMainNavigation" aria-controls="ceylonMainNavigation" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="ceylonMainNavigation">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                @if(auth()->user()?->isAdmin())
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.*') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">Admin Dashboard</a>
                    </li>
                @elseif(auth()->user()?->isDeliveryMan())
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('delivery.*') ? 'active' : '' }}" href="{{ route('delivery.dashboard') }}">My Dashboard</a>
                    </li>
                @endif
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.edit') }}">Profile</a>
                </li>
            </ul>

            <div class="d-flex align-items-lg-center flex-column flex-lg-row gap-2">
                <span class="text-white-50 small text-nowrap">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-light">Log out</button>
                </form>
            </div>
        </div>
    </div>
</nav>
