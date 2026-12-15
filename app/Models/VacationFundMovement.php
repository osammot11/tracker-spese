<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VacationFundMovement extends Model
{
    protected $fillable = ['delta_cents', 'date', 'description', 'notes', 'source_transaction_id', 'source_transaction'];

    protected $casts = ['date' => 'date', 'delta_cents' => 'integer', 'source_transaction' => 'array'];
}
