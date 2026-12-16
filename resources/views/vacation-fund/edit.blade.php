@extends('layouts.app')

@section('title', 'Modifica accantonamento')

@section('content')
<div class="page-header">
    <h1 class="page-title">Modifica accantonamento</h1>
    <a class="btn btn-secondary" href="{{ route('vacation-fund.index') }}">Torna al fondo</a>
</div>

@if ($errors->any())
    <ul class="alert alert-danger" role="alert" v-pre>
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

<div class="grid-2">
    <section class="card">
        <form class="card-body" method="POST" action="{{ route('vacation-fund.update', $movement) }}" v-pre>
            @csrf
            @method('PATCH')
            @include('vacation-fund.fields')
            <button class="btn btn-primary" type="submit">Salva modifiche</button>
        </form>
    </section>
    <section class="card">
        <div class="card-header"><h2 class="card-title">Elimina accantonamento</h2></div>
        <form class="card-body" method="POST" action="{{ route('vacation-fund.destroy', $movement) }}" v-pre>
            @csrf
            @method('DELETE')
            <p>Verranno sottratti {{ number_format($movement->delta_cents / 100, 2, ',', '.') }} € dal fondo.</p>
            @if ($movement->source_transaction_id)
                <p>La spesa originaria #{{ $movement->source_transaction_id }} non verrà ripristinata.</p>
            @endif
            <label class="form-group">
                <span><input type="checkbox" name="confirm_delete" value="1" required> Confermo l’eliminazione</span>
            </label>
            <button class="btn btn-danger" type="submit">Elimina accantonamento</button>
        </form>
    </section>
</div>
@endsection
