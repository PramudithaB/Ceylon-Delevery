<x-guest-layout>
    <h1 class="h4 fw-bold text-ceylon mb-2">Staff sign in</h1>
    <p class="text-secondary mb-4">Access the Ceylon AG delivery system.</p>

    <x-auth-session-status class="alert alert-success" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <input id="email" class="form-control @error('email') is-invalid @enderror" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input id="password" class="form-control @error('password') is-invalid @enderror" type="password" name="password" required autocomplete="current-password">
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-check mb-4">
            <input id="remember_me" class="form-check-input" type="checkbox" name="remember">
            <label for="remember_me" class="form-check-label text-secondary">Remember me</label>
        </div>

        <button type="submit" class="btn btn-ceylon btn-lg w-100">Sign in</button>

        <div class="text-center mt-3">
            <span class="text-secondary">Need a delivery account?</span>
            <a href="{{ route('register') }}" class="text-ceylon fw-semibold text-decoration-none">Register</a>
        </div>
    </form>
</x-guest-layout>
