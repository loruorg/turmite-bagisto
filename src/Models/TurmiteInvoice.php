<?php

namespace Turmite\Bagisto\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The Turmite invoice of an order.
 *
 * @property int $order_id
 * @property string $turmite_id
 * @property string $key secret part of the return links
 * @property string $amount in the currency of the order
 * @property string $url
 */
class TurmiteInvoice extends Model
{
    protected $table = 'turmite_invoices';

    protected $guarded = [];
}
