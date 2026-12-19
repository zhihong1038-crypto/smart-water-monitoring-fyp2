@extends('layouts.app')

@section('title', 'Create account · Smart Water Monitor')

@section('content')
    <div class="mx-auto max-w-lg py-6">
        <div class="card p-6 sm:p-8">
            <h1 class="text-xl font-semibold text-white">Create an account</h1>
            <p class="mt-1 text-sm text-slate-400">Houseowners manage units; residents view their own usage.</p>

            <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">Full name</label>
                    <input name="name" value="{{ old('name') }}" required
                           class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white outline-none focus:border-cyan-400/60">
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">Email</label>
                        <input type="email" name="email" value="{{ old('email') }}" required
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white outline-none focus:border-cyan-400/60">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">Phone</label>
                        <input name="phone" value="{{ old('phone') }}"
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white outline-none focus:border-cyan-400/60">
                    </div>
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">I am a</label>
                    <select name="role" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white outline-none focus:border-cyan-400/60">
                        <option value="houseowner" @selected(old('role') === 'houseowner')>Houseowner / property manager</option>
                        <option value="resident" @selected(old('role') === 'resident')>Resident / tenant</option>
                    </select>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">Password</label>
                        <input type="password" name="password" required
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white outline-none focus:border-cyan-400/60">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-400">Confirm</label>
                        <input type="password" name="password_confirmation" required
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-4 py-2.5 text-sm text-white outline-none focus:border-cyan-400/60">
                    </div>
                </div>

                <button class="w-full rounded-xl bg-gradient-to-r from-cyan-400 to-blue-500 px-4 py-2.5 text-sm font-semibold text-slate-950 shadow-lg shadow-cyan-500/20 hover:from-cyan-300 hover:to-blue-400">
                    Create account
                </button>
            </form>

            <p class="mt-5 text-center text-xs text-slate-500">
                Already registered? <a href="{{ route('login') }}" class="text-cyan-300 hover:text-cyan-200">Sign in</a>
            </p>
        </div>
    </div>
@endsection
