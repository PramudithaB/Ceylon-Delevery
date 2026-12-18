<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a href="{{ route('admin.api-clients.index') }}" @class(['nav-link', 'active' => request()->routeIs('admin.api-clients.*')])><i class="bi bi-key me-1"></i>API clients</a></li>
    <li class="nav-item"><a href="{{ route('admin.api-syncs.index') }}" @class(['nav-link', 'active' => request()->routeIs('admin.api-syncs.*')])><i class="bi bi-clock-history me-1"></i>Sync history</a></li>
    <li class="nav-item"><a href="{{ route('admin.api-docs') }}" @class(['nav-link', 'active' => request()->routeIs('admin.api-docs')])><i class="bi bi-book me-1"></i>API docs</a></li>
</ul>
