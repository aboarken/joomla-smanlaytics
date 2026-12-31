<?php

/**
 * Tests of the error codes shared by Meta's APIs and of the time zone of an account.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\AccountContext;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\Capabilities;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\Dto\TokenSet;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\MetaErrors;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Sync\ReportingTimezone;
use Smanlaytics\Tests\Support\FakeProvider;

final class MetaErrorsTest extends TestCase
{
    public function testCodesDecideTheCategory(): void
    {
        $expected = [
            '190' => ApiException::AUTH, '4' => ApiException::QUOTA, '613' => ApiException::QUOTA, '80002' => ApiException::QUOTA,
            '10'  => ApiException::PERMISSION, '200' => ApiException::PERMISSION, '2' => ApiException::TEMPORARY,
            '100' => ApiException::PERMANENT, '' => ApiException::PERMANENT, 'invalid' => ApiException::PERMANENT,
        ];

        foreach ($expected as $code => $category) {
            $e = MetaErrors::classify(new ApiException('HTTP 400', ApiException::PERMANENT, 400, (string) $code, 60));
            $this->assertSame([$category, (string) $code, 60], [$e->category, $e->providerErrorCode, $e->retryAfterSeconds], 'code ' . $code);
        }
    }

    public function testOnlyAdAccountsUseTheirOwnTimeZone(): void
    {
        $provider = new FakeProvider();
        $context  = new AccountContext(1, 'x', 'page', new TokenSet('t'), [], 'Asia/Tokyo');

        $this->assertSame('UTC', ReportingTimezone::for($provider, $context)->getName());

        $provider->origin = Capabilities::ORIGIN_PAID;
        $this->assertSame('Asia/Tokyo', ReportingTimezone::for($provider, $context)->getName());

        $provider->reportingTimezone = 'America/Los_Angeles';
        $this->assertSame('America/Los_Angeles', ReportingTimezone::for($provider, $context)->getName());
    }
}
