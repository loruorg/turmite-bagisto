<?php

namespace Turmite\Bagisto\Payments;

/**
 * What an IPN does with an order.
 */
enum Action
{
    case None;
    case Pay;
    case Cancel;
    case Refund;
}
