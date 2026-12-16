<?php

namespace Tests\Unit;

use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LoadStatusTest extends TestCase
{
    /**
     * @return array<string, array{int, LoadStatus}>
     */
    public static function bawaanProposal(): array
    {
        return [
            '0 pesanan' => [0, LoadStatus::LANCAR],
            '4 pesanan' => [4, LoadStatus::LANCAR],
            '5 pesanan' => [5, LoadStatus::RAMAI],
            '9 pesanan' => [9, LoadStatus::RAMAI],
            '10 pesanan' => [10, LoadStatus::PENUH],
            '25 pesanan' => [25, LoadStatus::PENUH],
        ];
    }

    #[DataProvider('bawaanProposal')]
    public function test_ambang_bawaan_proposal(int $active, LoadStatus $expected): void
    {
        $this->assertSame($expected, LoadStatus::fromActiveCount($active, 5, 10));
    }

    public function test_transisi_status_pesanan(): void
    {
        $this->assertTrue(OrderStatus::DIBAYAR->canTransitionTo(OrderStatus::DIMASAK));
        $this->assertTrue(OrderStatus::DIMASAK->canTransitionTo(OrderStatus::SIAP_DIAMBIL));
        $this->assertFalse(OrderStatus::MENUNGGU_BAYAR->canTransitionTo(OrderStatus::DIMASAK));
        $this->assertFalse(OrderStatus::SELESAI->canTransitionTo(OrderStatus::DIMASAK));
        $this->assertTrue(OrderStatus::KEDALUWARSA->isFinal());
    }
}
