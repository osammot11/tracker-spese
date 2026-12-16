@extends('layouts.app')

@section('title', 'Fondo vacanze')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Fondo vacanze</h1>
        <p class="page-subtitle">I movimenti del fondo sono trasferimenti interni. Registra i pagamenti effettivi tra le spese.</p>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-body">
            <h2 class="card-title">Saldo accantonato</h2>
            <p class="stat-value">{{ number_format($balanceCents / 100, 2, ',', '.') }} €</p>
            <a href="{{ route('transactions.index') }}">Riclassifica una spesa già registrata dalle Transazioni</a>
        </div>
    </section>
    <section class="card">
        <div class="card-header"><h2 class="card-title">Nuovo movimento</h2></div>
        <form class="card-body" method="POST" action="{{ route('vacation-fund.store') }}" v-pre>
            @csrf
            @if ($errors->any())
                <ul role="alert" class="alert alert-danger">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <label class="form-group">Operazione
                <select class="form-control" name="direction" required>
                    <option value="deposit" @selected(old('direction') === 'deposit')>Accantona</option>
                    <option value="release" @selected(old('direction') === 'release')>Preleva dal fondo</option>
                </select>
            </label>
            @include('vacation-fund.fields', ['movement' => null])
            <button type="submit" class="btn btn-primary">Registra movimento</button>
        </form>
    </section>
</div>

<section class="card" style="margin-top: 1.5rem;">
    <div class="card-header"><h2 class="card-title">Storico</h2></div>
    <div class="card-body table-responsive" v-pre>
        <table class="table">
            <thead><tr><th>Data</th><th>Operazione</th><th>Importo</th><th>Dettagli</th><th>Azioni</th></tr></thead>
            <tbody>
                @forelse ($movements as $movement)
                    <tr>
                        <td>{{ $movement->date->format('d/m/Y') }}</td>
                        <td>{{ $movement->delta_cents > 0 ? 'Accantonamento' : 'Prelievo' }}</td>
                        <td>{{ $movement->delta_cents > 0 ? '+' : '−' }}{{ number_format(abs($movement->delta_cents) / 100, 2, ',', '.') }} €</td>
                        <td>
                            {{ $movement->description }}
                            @if ($movement->notes)<div>{{ $movement->notes }}</div>@endif
                            @if ($movement->source_transaction_id)<small>Da spesa #{{ $movement->source_transaction_id }}</small>@endif
                        </td>
                        <td>
                            @if ($movement->delta_cents > 0)
                                <a class="btn btn-ghost btn-sm" href="{{ route('vacation-fund.edit', $movement) }}">Modifica o elimina</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Nessun movimento registrato.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $movements->links() }}
    </div>
</section>
@endsection
