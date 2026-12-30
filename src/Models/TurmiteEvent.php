<?php

namespace Turmite\Bagisto\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One update of a Turmite payment, as the IPN had it.
 *
 * @property int $order_id
 * @property string $payment_id
 * @property string $status
 * @property string $actually_paid
 * @property string $pay_amount
 * @property string $pay_currency
 * @property string $network
 * @property string $payin_hash
 * @property int $payment_updated_at Unix time in milliseconds
 * @property ?Carbon $created_at
 */
class TurmiteEvent extends Model
{
    protected $table = 'turmite_events';

    protected $guarded = [];

    protected $casts = ['payment_updated_at' => 'integer'];
}
