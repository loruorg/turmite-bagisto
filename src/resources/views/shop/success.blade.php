@if ($payments->state === \Turmite\Bagisto\Payments\OrderState::Paid)
    <div class="container mt-8 px-15 text-center max-lg:px-8" role="status">
        <p class="text-xl max-md:text-sm">@lang('turmite::checkout.paid')</p>
    </div>
@elseif ($payments->state === \Turmite\Bagisto\Payments\OrderState::Open)
    <div class="container mt-8 px-15 text-center max-lg:px-8" role="status">
        <p class="text-xl max-md:text-sm">@lang('turmite::checkout.waiting')</p>

        <a class="text-xl text-blue-700 max-md:text-sm" href="{{ $payments->invoice->url }}">@lang('turmite::checkout.payment-page')</a>
    </div>
@endif
