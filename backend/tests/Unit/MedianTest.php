<?php

namespace Tests\Unit;

use App\Support\Median;
use PHPUnit\Framework\TestCase;

class MedianTest extends TestCase
{
    public function test_median(): void
    {
        $this->assertNull(Median::of([]));
        $this->assertSame(5.0, Median::of([5]));
        $this->assertSame(3.0, Median::of([9, 1, 3]));
        $this->assertSame(6.0, Median::of([4, 8, 4, 8]));
        $this->assertSame(2.5, Median::of([1, 2, 3, 4]));
    }
}
