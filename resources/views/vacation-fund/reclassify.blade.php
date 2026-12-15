@extends('layouts.app')

@section('title', 'Riclassifica spesa')

@section('content')
<div class="page-header"><h1 class="page-title">Riclassifica spesa nel fondo vacanze</h1></div>
<div class="card">
    <form class="card-body" method="POST" action="{{ route('vacation-fund.reclassify', $transaction) }}" v-pre>
        @csrf
        @error('transaction_id')
            <p role="alert" class="alert alert-danger">{{ $message }}</p>
        @enderror
        <p><strong>{{ number_format($transaction->amount, 2, ',', '.') }} €</strong> del {{ $transaction->date->format('d/m/Y') }} · {{ $transaction->description ?: $transaction->category?->name }}</p>
        <p>Conferma se questo importo era denaro messo da parte. La voce passa dalle spese al fondo vacanze e viene rimossa dai totali delle uscite.</p>
        <div class="page-actions">
            <a class="btn btn-secondary" href="{{ route('transactions.index') }}">Annulla</a>
            <button type="submit" class="btn btn-primary">Riclassifica come accantonamento</button>
        </div>
    </form>
</div>
@endsection
