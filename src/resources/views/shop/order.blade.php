@if ($payments->state === \Turmite\Bagisto\Payments\OrderState::Open)
    <p class="text-sm">@lang('turmite::checkout.waiting')</p>

    <a class="text-sm text-blue-700" href="{{ $payments->invoice->url }}">@lang('turmite::checkout.payment-page')</a>
@endif
