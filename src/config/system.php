<?php

return [
    [
        'key' => 'sales.payment_methods.turmite',
        'name' => 'turmite::admin.name',
        'info' => 'turmite::admin.info',
        'sort' => 1,
        'fields' => [
            [
                'name' => 'active',
                'title' => 'admin::app.configuration.index.sales.payment-methods.status',
                'type' => 'boolean',
                'channel_based' => true,
                'locale_based' => false,
            ], [
                'name' => 'title',
                'title' => 'admin::app.configuration.index.sales.payment-methods.title',
                'type' => 'text',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
                'channel_based' => true,
                'locale_based' => true,
            ], [
                'name' => 'description',
                'title' => 'admin::app.configuration.index.sales.payment-methods.description',
                'type' => 'textarea',
                'depends' => 'active:1',
                'channel_based' => true,
                'locale_based' => true,
            ], [
                'name' => 'url',
                'title' => 'turmite::admin.url',
                'info' => 'turmite::admin.url-info',
                'type' => 'text',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1|url',
                'channel_based' => true,
                'locale_based' => false,
            ], [
                'name' => 'api_key',
                'title' => 'turmite::admin.api-key',
                'info' => 'turmite::admin.api-key-info',
                'type' => 'password',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
                'channel_based' => true,
                'locale_based' => false,
            ], [
                'name' => 'ipn_secret',
                'title' => 'turmite::admin.ipn-secret',
                'info' => 'turmite::admin.ipn-secret-info',
                'type' => 'password',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1',
                'channel_based' => true,
                'locale_based' => false,
            ], [
                'name' => 'sort',
                'title' => 'admin::app.configuration.index.sales.payment-methods.sort-order',
                'type' => 'number',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1|integer|min:1',
                'channel_based' => true,
                'locale_based' => false,
            ],
        ],
    ],
];
