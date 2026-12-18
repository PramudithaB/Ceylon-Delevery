@php use App\Models\ApiClient; @endphp
<x-admin-layout title="Item API" subtitle="External systems that may send item records">
    @include('admin.api._tabs')

    @if($newToken)
        <div class="alert alert-warning" x-data="{ copied: false }">
            <div class="fw-semibold mb-1"><i class="bi bi-key-fill me-1"></i>Token for {{ $newToken['client'] }}: copy it now</div>
            <p class="small mb-2">It is shown only this once. Store it in the other system's secret settings; never email or paste it in chat. If it is lost, replace it.</p>
            <div class="input-group">
                <input class="form-control font-monospace" value="{{ $newToken['token'] }}" readonly x-ref="token" @focus="$el.select()">
                <button class="btn btn-dark" type="button" @click="navigator.clipboard.writeText($refs.token.value); copied = true">
                    <span x-show="! copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
                </button>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card">
                @if($clients->isEmpty())
                    <div class="card-body text-center text-secondary py-5"><i class="bi bi-plug fs-1 d-block mb-2"></i>No API clients yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0 small">
                            <thead class="table-light text-secondary"><tr><th>Name</th><th>Token</th><th>Permissions</th><th>Last used</th><th class="text-end">Requests</th><th></th></tr></thead>
                            <tbody>
                            @foreach($clients as $client)
                                <tr @class(['text-secondary' => ! $client->is_active])>
                                    <td class="fw-semibold">{{ $client->name }}
                                        @unless($client->is_active)<span class="badge text-bg-secondary ms-1">Revoked</span>@endunless
                                        <div class="fw-normal text-secondary">by {{ $client->creator?->name }}, {{ $client->created_at->local()->format('d M Y') }}</div>
                                    </td>
                                    <td class="font-monospace text-nowrap">{{ $client->token_prefix }}_…</td>
                                    <td>@foreach($client->abilities ?? [] as $a)<span class="badge text-bg-light border me-1">{{ $a }}</span>@endforeach</td>
                                    <td class="text-nowrap">{{ $client->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                                    <td class="text-end"><a href="{{ route('admin.api-syncs.index', ['client' => $client->id]) }}">{{ number_format($client->syncs_count) }}</a></td>
                                    <td class="text-end text-nowrap">
                                        <form method="POST" action="{{ route('admin.api-clients.rotate', $client) }}" class="d-inline" data-confirm="Replace {{ $client->name }}'s token? The old token stops working immediately." data-confirm-ok="Replace token" data-confirm-danger>
                                            @csrf<button class="btn btn-light border btn-sm" title="Replace token"><i class="bi bi-arrow-repeat"></i></button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.api-clients.toggle', $client) }}" class="d-inline" @if($client->is_active) data-confirm="Revoke {{ $client->name }}? Its requests will be refused." data-confirm-danger @endif>
                                            @csrf
                                            <button @class(['btn btn-sm', 'btn-outline-danger' => $client->is_active, 'btn-outline-success' => ! $client->is_active])>{{ $client->is_active ? 'Revoke' : 'Enable' }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
        <div class="col-lg-4">
            <form method="POST" action="{{ route('admin.api-clients.store') }}" class="card">
                @csrf
                <div class="card-body">
                    <h2 class="h6 fw-bold">New API client</h2>
                    <label for="name" class="form-label small mb-1">Name of the other system</label>
                    <input id="name" name="name" value="{{ old('name') }}" maxlength="100" required class="form-control mb-3 @error('name') is-invalid @enderror" placeholder="e.g. Factory system">
                    @foreach(ApiClient::ABILITIES as $ability => $label)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="abilities[]" value="{{ $ability }}" id="ab-{{ $loop->index }}" @checked(in_array($ability, old('abilities', array_keys(ApiClient::ABILITIES))))>
                            <label class="form-check-label small" for="ab-{{ $loop->index }}"><code>{{ $ability }}</code> · {{ $label }}</label>
                        </div>
                    @endforeach
                </div>
                <div class="card-footer bg-white text-end"><button class="btn btn-ceylon btn-sm"><i class="bi bi-key me-1"></i>Create and show token</button></div>
            </form>
        </div>
    </div>
</x-admin-layout>
