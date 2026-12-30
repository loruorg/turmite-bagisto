<?php

return [
    'name' => 'Turmite',
    'info' => 'Customers pay with crypto on the invoice page of your own Turmite server. Turmite sends payment updates to the address /turmite/ipn of this shop, so your Turmite server must be able to reach it.',
    'url' => 'Turmite URL',
    'url-info' => 'The site URL of your Turmite server, for example https://pay.example.com. It can have a path.',
    'api-key' => 'API key',
    'api-key-info' => 'An API key of your Turmite project. It starts with tm_.',
    'ipn-secret' => 'IPN secret',
    'ipn-secret-info' => 'The IPN secret of the same project.',
    'invoice' => 'Turmite invoice',
    'payment' => 'Payment :id: :status',
    'received' => ':paid of :due :currency received',
    'transaction' => 'Transaction: :hash',
    'no-payment' => 'The customer did not select a coin yet.',
];
