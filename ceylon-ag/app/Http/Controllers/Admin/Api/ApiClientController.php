<?php

namespace App\Http\Controllers\Admin\Api;

use App\Enums\ApiSyncStatus;
use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\ApiStockSync;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApiClientController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $this->authorize('viewAny', ApiClient::class);

        return view('admin.api.clients', [
            'clients' => ApiClient::with('creator:id,name')->withCount('syncs')->orderByDesc('is_active')->orderBy('name')->get(),
            // A new token is shown exactly once, straight after it is created.
            'newToken' => session('api_token'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ApiClient::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('api_clients', 'name')],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::in(array_keys(ApiClient::ABILITIES))],
        ]);

        [$client, $token] = ApiClient::issue($data['name'], $request->user(), array_values(array_unique($data['abilities'])));
        $this->audit->log('api_client.created', $client, new: ['name' => $client->name, 'abilities' => $client->abilities]);

        return redirect()->route('admin.api-clients.index')->with('api_token', ['client' => $client->name, 'token' => $token]);
    }

    public function rotate(ApiClient $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $token = $client->rotateToken();
        $this->audit->log('api_client.token_rotated', $client, new: ['name' => $client->name]);

        return redirect()->route('admin.api-clients.index')->with('api_token', ['client' => $client->name, 'token' => $token]);
    }

    public function toggle(ApiClient $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $client->forceFill(['is_active' => ! $client->is_active])->save();
        $this->audit->log($client->is_active ? 'api_client.enabled' : 'api_client.revoked', $client, new: ['name' => $client->name]);

        return back()->with('status', $client->is_active ? "{$client->name} can use the API again." : "{$client->name}'s token is revoked. Its requests are refused from now on.");
    }

    public function syncs(Request $request): View
    {
        $this->authorize('viewAny', ApiStockSync::class);
        $status = ApiSyncStatus::tryFrom((string) $request->query('status'));

        return view('admin.api.syncs', [
            'syncs' => ApiStockSync::with(['client:id,name', 'batch:id,api_stock_sync_id,batch_code'])
                ->when($status, fn ($q) => $q->where('status', $status->value))
                ->when($request->integer('client'), fn ($q, $id) => $q->where('api_client_id', $id))
                ->latest('id')->paginate(30)->withQueryString(),
            'clients' => ApiClient::orderBy('name')->get(['id', 'name']),
            'status' => $status,
        ]);
    }

    public function sync(ApiStockSync $sync): View
    {
        $this->authorize('view', $sync);

        return view('admin.api.sync', ['sync' => $sync->load(['client:id,name', 'batch', 'items'])]);
    }

    public function docs(): View
    {
        $this->authorize('viewAny', ApiClient::class);

        return view('admin.api.docs', ['base' => url('/api/v1')]);
    }
}
