<?php

namespace Tests\Unit;

use App\Models\Outlet;
use App\Models\Payment;
use App\Models\Transaction;
use App\Support\ThermalReceipt;
use Carbon\Carbon;
use Tests\TestCase;

class ThermalReceiptTest extends TestCase
{
    public function test_it_builds_a_receipt_with_header_items_and_totals(): void
    {
        $bytes = ThermalReceipt::bytes($this->transaction());

        $this->assertStringContainsString('TRX_261223001', $bytes);
        $this->assertStringContainsString('Bakpia Pusat', $bytes);
        $this->assertStringContainsString('Bakpia Keju isi 8 (2x)', $bytes);
        $this->assertStringContainsString('Rp 40.000', $bytes);
        $this->assertStringContainsString('Diskon transaksi', $bytes);
        $this->assertStringContainsString('Metode Pembayaran: CASH', $bytes);
    }

    public function test_it_computes_grand_total_for_legacy_rows_without_stored_net_columns(): void
    {
        $bytes = ThermalReceipt::bytes($this->transaction());

        $this->assertStringContainsString('Grand Total', $bytes);
        $this->assertStringContainsString('Rp 35.000', $bytes);
    }

    public function test_it_ends_with_a_paper_cut_command(): void
    {
        $bytes = ThermalReceipt::bytes($this->transaction());

        $this->assertStringContainsString("\x1D\x56", $bytes);
    }

    private function transaction(): Transaction
    {
        $outlet = new Outlet;
        $outlet->name = 'Bakpia Pusat';

        $payment = new Payment;
        $payment->name = 'CASH';

        $transaction = new Transaction;
        $transaction->id_transaction = 'TRX_261223001';
        $transaction->created_at = Carbon::parse('2026-12-23 10:15:00');
        $transaction->total_price = 40000;
        $transaction->discount = 5000;
        $transaction->transaction_details = [
            [
                'product_type' => 'BAKPIA',
                'product_name' => 'Bakpia Keju',
                'box_varian' => 'box_8',
                'amount' => 2,
                'price_per' => 40000,
            ],
        ];
        $transaction->setRelation('outlet', $outlet);
        $transaction->setRelation('payment', $payment);

        return $transaction;
    }
}
