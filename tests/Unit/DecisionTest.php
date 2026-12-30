<?php

namespace Turmite\Bagisto\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turmite\Bagisto\Payments\Decision;
use Turmite\Bagisto\Payments\OrderState;
use Turmite\Bagisto\Tests\Ipn;

final class DecisionTest extends TestCase
{
    private const TIME = 1792756805000;

    /**
     * @param  array<string, mixed>  $change
     * @param  array<string|int, int>  $seen
     */
    #[DataProvider('cases')]
    public function test_decision(string $want, string $status, array $change = [], OrderState $order = OrderState::Open, bool $paidByThis = false, array $seen = []): void
    {
        $decision = Decision::make(Ipn::payment($status, $change), '7', '49.9000', 'EUR', $order, $paidByThis, $seen);

        $this->assertSame($want, trim($decision->action->name.' '.$decision->comment.' '.implode(',', $decision->mismatch)));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>, 3?: OrderState, 4?: bool, 5?: array<string|int, int>}>
     */
    public static function cases(): iterable
    {
        $newer = ['300' => self::TIME - 5000];
        $ahead = ['200' => self::TIME + 1000];

        yield 'waiting' => ['None', 'waiting'];
        yield 'waiting, wrong amount' => ['None mismatch price_amount', 'waiting', ['price_amount' => 1]];
        yield 'confirming' => ['None', 'confirming'];
        yield 'confirmed' => ['None', 'confirmed'];
        yield 'a status that a later server adds' => ['None', 'some-new-status'];
        yield 'finished' => ['Pay paid', 'finished'];
        yield 'finished, order canceled' => ['Pay paid', 'finished', [], OrderState::Canceled];
        yield 'finished, older payment' => ['Pay paid', 'finished', [], OrderState::Open, false, $newer];
        yield 'finished, more money' => ['None more', 'finished', [], OrderState::Paid, true];
        yield 'finished, paid in another way' => ['None double', 'finished', [], OrderState::Paid];
        yield 'finished, order closed' => ['None closed', 'finished', [], OrderState::Closed];
        yield 'finished, late IPN' => ['None', 'finished', [], OrderState::Open, false, $ahead];
        yield 'partially paid' => ['None partial', 'partially_paid'];
        yield 'partially paid, order paid' => ['None', 'partially_paid', [], OrderState::Paid, true];
        yield 'partially paid, older payment' => ['None', 'partially_paid', [], OrderState::Open, false, $newer];
        yield 'expired' => ['Cancel expired', 'expired'];
        yield 'expired, order paid' => ['None', 'expired', [], OrderState::Paid];
        yield 'expired, order canceled' => ['None', 'expired', [], OrderState::Canceled];
        yield 'expired, older payment' => ['None', 'expired', [], OrderState::Open, false, $newer];
        yield 'expired, late IPN' => ['None', 'expired', [], OrderState::Open, false, $ahead];
        yield 'failed' => ['Cancel expired', 'failed'];
        yield 'refunded' => ['Refund refunded', 'refunded', [], OrderState::Paid, true];
        yield 'refunded, older payment' => ['Refund refunded', 'refunded', [], OrderState::Paid, true, $newer];
        yield 'refunded, paid in another way' => ['None', 'refunded', [], OrderState::Paid];
        yield 'refunded, only a part was paid' => ['Cancel refunded', 'refunded'];
        yield 'wrong amount' => ['None mismatch price_amount', 'finished', ['price_amount' => 49.89]];
        yield 'wrong amount after the payment' => ['None mismatch price_amount', 'finished', ['price_amount' => 1], OrderState::Paid, true];
        yield 'wrong currency' => ['None mismatch price_currency', 'finished', ['price_currency' => 'usd']];
        yield 'wrong invoice' => ['None mismatch invoice_id', 'finished', ['invoice_id' => 8]];
        yield 'no invoice' => ['None mismatch invoice_id', 'finished', ['invoice_id' => null]];
    }
}
