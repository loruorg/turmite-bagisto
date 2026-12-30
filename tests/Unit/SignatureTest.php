<?php

namespace Turmite\Bagisto\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turmite\Webhook;
use Turmite\WebhookException;

/**
 * The IPN controller uses the signature check of the SDK. The vectors come from the signing code of the Turmite server.
 */
final class SignatureTest extends TestCase
{
    /**
     * @param  array{body: string, body_pretty: string, secret: string, signature_v1: string, timestamp: int}  $case
     */
    #[DataProvider('vectors')]
    public function test_signature(array $case): void
    {
        $time = (int) $case['timestamp'];
        $verify = static function (string $body, string $signature, string $secret, int $now) use ($time): bool {
            try {
                Webhook::verifySignature($body, ['x-turmite-timestamp' => [(string) $time], 'x-turmite-signature' => [$signature]], $secret, 300, $now);
            } catch (WebhookException $e) {
                self::assertSame(401, $e->httpStatus());

                return false;
            }

            return true;
        };
        $zero = 'v1='.str_repeat('0', 64);

        $this->assertTrue($verify($case['body'], $case['signature_v1'], $case['secret'], $time));
        $this->assertTrue($verify($case['body'], $case['signature_v1'], $case['secret'], $time + 300));
        $this->assertTrue($verify($case['body'], $zero.', '.$case['signature_v1'], $case['secret'], $time));
        $this->assertFalse($verify($case['body'], $case['signature_v1'], $case['secret'], $time + 301));
        $this->assertFalse($verify($case['body'], $case['signature_v1'], $case['secret'], $time - 301));
        $this->assertFalse($verify($case['body'], $zero, $case['secret'], $time));
        $this->assertFalse($verify($case['body'], $case['signature_v1'], $case['secret'].'x', $time));
        $this->assertFalse($verify($case['body_pretty'], $case['signature_v1'], $case['secret'], $time));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function vectors(): iterable
    {
        foreach (json_decode((string) file_get_contents(__DIR__.'/../fixtures/signatures.json'), true, 512, JSON_THROW_ON_ERROR) as $case) {
            yield $case['name'] => [$case];
        }
    }
}
