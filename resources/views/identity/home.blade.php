@extends('identity.layout')

@section('title', 'Sesión iniciada')

@section('content')
    <h1>Sesión iniciada</h1>
    <p>{{ $account->name }} ({{ $account->email }})</p>

    <form method="POST" action="{{ route('identity.logout') }}">
        @csrf
        <button type="submit">Cerrar sesión</button>
    </form>
@endsection
