<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Provider\ResponseData;

final class ResponseDataTest extends TestCase
{
    public function testOnlyObjectsWithAnIdAreKept(): void
    {
        $rows = ResponseData::rows([['id' => 7], 'text', null, ['name' => 'x'], ['id' => ''], ['id' => ['a']], ['id' => '0']]);

        $this->assertSame([['id' => 7], ['id' => '0']], $rows);
        $this->assertSame([], ResponseData::rows(null));
        $this->assertSame([], ResponseData::rows('error'));
    }

    public function testUnreadableTimesAreNull(): void
    {
        $this->assertSame('2026-05-01T07:00:00+0000', ResponseData::time('2026-05-01T07:00:00+0000')?->format(DATE_ISO8601));

        foreach ([null, '', 'now', 'tomorrow', '2026-99-99T00:00:00Z', 5, ['x']] as $value) {
            $this->assertNull(ResponseData::time($value));
        }

        $this->assertSame(1700000000, ResponseData::unixTime('1700000000123', 1000)?->getTimestamp());
        $this->assertNull(ResponseData::unixTime('soon'));
        $this->assertNull(ResponseData::unixTime(0));
    }
}
