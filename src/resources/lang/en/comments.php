<?php

return [
    'paid' => 'Turmite payment :id finished: :paid of :due :currency received (:network).',
    'partial' => 'Turmite payment :id: only :paid of :due :currency arrived. The customer can send the rest to the same address.',
    'expired' => 'Turmite payment :id: :status. The order is canceled.',
    'refunded' => 'Turmite payment :id was refunded.',
    'more' => 'Turmite payment :id received more money after it was finished: :paid :currency in total.',
    'double' => 'The order already has an invoice, but Turmite payment :id also finished with :paid :currency. Examine it for a double payment.',
    'closed' => 'Turmite payment :id finished with :paid :currency, but the order is closed. Examine the payment in Turmite.',
    'stock' => 'Turmite payment :id finished with :paid :currency after the order was canceled, and the products are not in stock any more. Contact the customer or refund the payment.',
    'mismatch' => 'Turmite payment :id (:status) does not agree with the order: :fields. The order did not change. Examine the payment in Turmite.',
    'returned' => 'The customer returned from Turmite without a payment. The order is canceled.',
    'no-invoice' => 'Turmite made no invoice, so the order is canceled: :reason',
];
