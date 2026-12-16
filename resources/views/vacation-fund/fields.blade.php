<label class="form-group">Importo in euro
    <input class="form-control" type="number" step="0.01" min="0.01" max="99999999.99" name="amount" value="{{ old('amount', isset($movement) ? number_format($movement->delta_cents / 100, 2, '.', '') : '') }}" required>
</label>
<label class="form-group">Data
    <input class="form-control" type="date" name="date" value="{{ old('date', $movement?->date->toDateString() ?? now('Europe/Rome')->toDateString()) }}" max="{{ now('Europe/Rome')->toDateString() }}" required>
</label>
<label class="form-group">Descrizione
    <input class="form-control" name="description" maxlength="255" value="{{ old('description', $movement?->description) }}">
</label>
<label class="form-group">Note
    <textarea class="form-control" name="notes" maxlength="1000">{{ old('notes', $movement?->notes) }}</textarea>
</label>
