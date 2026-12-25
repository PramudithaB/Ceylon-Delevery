<x-confirm-action :action="route('admin.delivery-men.reject', $user)" title="Reject {{ $user->name }}?" button="Reject" color="danger" icon="bi-x">
    <span class="d-block text-start text-wrap">{{ $user->name }} will not be able to log in. The account and its details are kept.</span>
</x-confirm-action>
