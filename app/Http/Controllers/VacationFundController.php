<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\VacationFundMovement;
use App\Services\VacationFund;
use Illuminate\Http\Request;

class VacationFundController extends Controller
{
    public function index(VacationFund $fund)
    {
        return view('vacation-fund.index', [
            'balanceCents' => $fund->balanceCents(),
            'movements' => $fund->history()->paginate(25),
        ]);
    }

    public function store(Request $request, VacationFund $fund)
    {
        $fund->record($request->only(['direction', 'amount', 'date', 'description', 'notes']));

        return to_route('vacation-fund.index')->with('success', 'Movimento registrato.');
    }

    public function edit(VacationFundMovement $movement)
    {
        abort_unless($movement->delta_cents > 0, 404);

        return view('vacation-fund.edit', compact('movement'));
    }

    public function update(Request $request, VacationFundMovement $movement, VacationFund $fund)
    {
        $fund->updateDeposit($movement->id, $request->only(['amount', 'date', 'description', 'notes']));

        return to_route('vacation-fund.index')->with('success', 'Accantonamento aggiornato.');
    }

    public function destroy(Request $request, VacationFundMovement $movement, VacationFund $fund)
    {
        $request->validate(['confirm_delete' => 'required|accepted']);
        $fund->deleteDeposit($movement->id);

        return to_route('vacation-fund.index')->with('success', 'Accantonamento eliminato.');
    }

    public function confirmReclassification(Transaction $transaction)
    {
        abort_unless($transaction->type === 'expense', 404);

        return view('vacation-fund.reclassify', compact('transaction'));
    }

    public function reclassify(Transaction $transaction, VacationFund $fund)
    {
        $fund->reclassifyExpense($transaction->id);

        return to_route('vacation-fund.index')->with('success', 'Spesa riclassificata come accantonamento.');
    }
}
