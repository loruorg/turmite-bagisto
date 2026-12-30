<?php

namespace Turmite\Bagisto\Payments;

use Exception;

/**
 * The order was not placed, or it has no Turmite invoice.
 */
final class CheckoutException extends Exception
{
    /**
     * @param  string  $customerText  translation key of the message for the customer
     */
    public function __construct(public readonly string $customerText)
    {
        parent::__construct($customerText);
    }
}
