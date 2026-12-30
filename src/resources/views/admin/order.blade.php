<div class="grid gap-1 pt-4" id="turmite-payments" v-pre>
    <p class="font-semibold text-gray-800 dark:text-white">
        <a class="text-blue-600 transition-all hover:underline" href="{{ $payments->invoice->url }}" target="_blank" rel="noopener noreferrer">{{ $payments->invoice->turmite_id }}</a>
    </p>

    <p class="text-gray-600 dark:text-gray-300">@lang('turmite::admin.invoice')</p>

    @forelse ($payments->events as $event)
        <div class="pt-2">
            <p class="font-semibold text-gray-800 dark:text-white">@lang('turmite::admin.payment', ['id' => $event->payment_id, 'status' => $event->status])</p>

            <p class="text-gray-600 dark:text-gray-300">@lang('turmite::admin.received', ['paid' => $event->actually_paid, 'due' => $event->pay_amount, 'currency' => strtoupper($event->pay_currency)])</p>

            @if ($event->payin_hash !== '')
                <p class="break-all text-gray-600 dark:text-gray-300">@lang('turmite::admin.transaction', ['hash' => $event->payin_hash])</p>
            @endif

            <p class="text-gray-600 dark:text-gray-300">{{ core()->formatDate($event->created_at, 'd M Y H:i') }}</p>
        </div>
    @empty
        <p class="pt-2 text-gray-600 dark:text-gray-300">@lang('turmite::admin.no-payment')</p>
    @endforelse
</div>
