<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\VacationFundMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class VacationFund
{
    public function balanceCents(): int
    {
        return (int) DB::table('vacation_fund_balances')->where('id', 1)->value('balance_cents');
    }

    public function history()
    {
        return VacationFundMovement::orderByDesc('date')->orderByDesc('id');
    }

    public function record(array $input): VacationFundMovement
    {
        $data = Validator::make($input, [
            'direction' => 'required|in:deposit,release',
        ] + $this->movementRules())->validate();

        $cents = (int) round($data['amount'] * 100);
        $delta = $data['direction'] === 'deposit' ? $cents : -$cents;

        return DB::transaction(function () use ($data, $delta) {
            $this->adjustBalance($delta);

            return VacationFundMovement::create([
                'delta_cents' => $delta,
                'date' => $data['date'],
                'description' => $data['description'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
        }, 5);
    }

    public function updateDeposit(int $id, array $input): VacationFundMovement
    {
        $data = Validator::make($input, $this->movementRules(partial: true))->validate();
        if ($data === []) {
            throw ValidationException::withMessages(['movement' => 'Indica almeno un campo da modificare.']);
        }

        return DB::transaction(function () use ($id, $data) {
            $deposit = $this->lockedDeposit($id);
            if (isset($data['amount'])) {
                $cents = (int) round($data['amount'] * 100);
                $this->adjustBalance($cents - $deposit->delta_cents);
                $deposit->delta_cents = $cents;
            }

            $deposit->fill(array_intersect_key($data, array_flip(['date', 'description', 'notes'])))->save();

            return $deposit;
        }, 5);
    }

    public function deleteDeposit(int $id): VacationFundMovement
    {
        return DB::transaction(function () use ($id) {
            $deposit = $this->lockedDeposit($id);
            $this->adjustBalance(-$deposit->delta_cents);
            $deposit->delete();

            return $deposit;
        }, 5);
    }

    private function lockedDeposit(int $id): VacationFundMovement
    {
        return VacationFundMovement::whereKey($id)->where('delta_cents', '>', 0)->lockForUpdate()->firstOrFail();
    }

    private function movementRules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes|required' : 'required';

        return [
            'amount' => $required.'|numeric|decimal:0,2|min:0.01|max:99999999.99',
            'date' => $required.'|date_format:Y-m-d|before_or_equal:'.now('Europe/Rome')->toDateString(),
            'description' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ];
    }

    public function reclassifyExpense(int $id): VacationFundMovement
    {
        return DB::transaction(function () use ($id) {
            $expense = Transaction::whereKey($id)->where('type', 'expense')->lockForUpdate()->first();
            if (!$expense) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'La spesa non esiste o è già stata riclassificata.',
                ]);
            }

            $cents = (int) round($expense->amount * 100);
            if ($cents <= 0 || $expense->date->toDateString() > now('Europe/Rome')->toDateString()) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'Scegli una spesa con importo positivo e data non futura.',
                ]);
            }

            $this->adjustBalance($cents);
            $movement = VacationFundMovement::create([
                'delta_cents' => $cents,
                'date' => $expense->date,
                'description' => $expense->description,
                'notes' => $expense->notes,
                'source_transaction_id' => $expense->id,
                'source_transaction' => $expense->getAttributes(),
            ]);
            $expense->delete();

            return $movement;
        }, 5);
    }

    private function adjustBalance(int $delta): void
    {
        $balance = DB::table('vacation_fund_balances')->where('id', 1);
        // The condition is part of the update so simultaneous releases cannot overdraw the fund.
        if ($delta < 0 && $balance->where('balance_cents', '>=', -$delta)->decrement('balance_cents', -$delta) === 0) {
            throw ValidationException::withMessages(['amount' => 'L’importo supera il saldo del fondo vacanze.']);
        }

        if ($delta > 0) {
            $balance->increment('balance_cents', $delta);
        }
    }
}
