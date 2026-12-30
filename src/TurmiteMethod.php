<?php

namespace Turmite\Bagisto;

use Turmite\Http\CurlTransport;
use Turmite\TurmiteClient;
use Webkul\Payment\Payment\Payment;

/**
 * The payment method at checkout, and its settings.
 */
class TurmiteMethod extends Payment
{
    public const CODE = 'turmite';

    private const TIMEOUT = 20;

    private const IMAGE = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNiAyNiI+PHBhdGggZD0iTTAgMGgyNnYyNkgweiIvPjxwYXRoIGZpbGw9IiNmZmYiIGQ9Ik02IDZoNHY0SDZ6TTExIDZoNHY0aC00ek0xNiA2aDR2NGgtNHpNMTEgMTFoNHY0aC00ek0xMSAxNmg0djJhMiAyIDAgMCAxLTQgMHoiLz48L3N2Zz4=';

    /**
     * @var string
     */
    protected $code = self::CODE;

    public function isAvailable(): bool
    {
        return parent::isAvailable() && $this->isConfigured();
    }

    public function isConfigured(): bool
    {
        return $this->setting('url') !== '' && $this->setting('api_key') !== '' && $this->setting('ipn_secret') !== '';
    }

    public function getRedirectUrl(): string
    {
        return route('turmite.redirect');
    }

    public function getImage(): string
    {
        return self::IMAGE;
    }

    /**
     * @throws \InvalidArgumentException when the URL or the key is not usable
     */
    public function client(): TurmiteClient
    {
        return new TurmiteClient($this->setting('url'), $this->setting('api_key'), new CurlTransport(self::TIMEOUT));
    }

    /**
     * A setting of the channel that got the request. Bagisto itself also accepts a channel in the query string.
     */
    public function setting(string $name): string
    {
        return trim((string) core()->getConfigData('sales.payment_methods.'.self::CODE.'.'.$name, core()->getCurrentChannelCode()));
    }
}
