{{-- Whose session this is: the computer may be shared. Needs $account. --}}
<form method="POST" action="{{ route('identity.logout') }}" class="mb-6 rounded-xl bg-slate-50 px-4 py-3 text-sm leading-relaxed text-slate-600">
    @csrf
    {{ __('Está usando la cuenta') }} <strong class="break-all text-slate-900">{{ $account->email }}</strong>.
    {{ __('¿No es usted?') }}
    <button type="submit" class="cursor-pointer font-semibold text-emerald-700 hover:text-emerald-600">{{ __('Cerrar sesión') }}</button>
</form>
