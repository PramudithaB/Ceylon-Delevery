<x-admin-layout title="Create new user" subtitle="Add an Admin or a Delivery Man">
    <x-slot:actions>
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Users</a>
    </x-slot:actions>

    <form method="POST" action="{{ route('admin.users.store') }}" class="card col-xl-8 px-0" x-data="{ role: @js(old('role', '')) }" onsubmit="this.querySelector('[type=submit]').disabled = true">
        @csrf
        <div class="card-header"><i class="bi bi-person-plus me-1"></i>User details</div>
        <div class="card-body row g-3">
            <div class="col-12">
                <label for="name" class="form-label">Full name</label>
                <input id="name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required maxlength="255" autocomplete="off" autofocus>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="email" class="form-label">Email address (login)</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required maxlength="255" autocomplete="off">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="phone" class="form-label">Phone number</label>
                <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" required maxlength="20" autocomplete="off">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="password" class="form-label">Password</label>
                <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required minlength="8" autocomplete="new-password" aria-describedby="password-help">
                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div id="password-help" class="form-text">At least 8 characters, with capital and small letters and a number.</div>
            </div>
            <div class="col-md-6">
                <label for="password_confirmation" class="form-label">Confirm password</label>
                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password">
            </div>
            <div class="col-12">
                <label for="role" class="form-label">Role</label>
                <select id="role" name="role" x-model="role" class="form-select @error('role') is-invalid @enderror" required>
                    <option value="">Choose a role…</option>
                    @foreach($roles as $value => $label)<option value="{{ $value }}" @selected(old('role') === $value)>{{ $label }}</option>@endforeach
                </select>
                @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text" x-show="role === 'admin'" x-cloak>Can log in straight away with full access to parcels, riders, users and Finance. Never given parcels.</div>
            </div>
            <div class="col-12" x-show="role === 'delivery_man'" x-cloak>
                <div class="form-check">
                    <input id="approve" type="checkbox" name="approve" value="1" class="form-check-input" @checked(old('approve'))>
                    <label for="approve" class="form-check-label">Approve and activate now</label>
                </div>
                <div class="form-text">If not ticked, the account waits for approval before they can log in or be given parcels.</div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end gap-2">
            <a href="{{ route('admin.users.index') }}" class="btn btn-light border">Cancel</a>
            <button type="submit" class="btn btn-ceylon">Create user</button>
        </div>
    </form>
</x-admin-layout>
