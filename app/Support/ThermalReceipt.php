<?php

namespace App\Support;

use App\Models\Transaction;
use Illuminate\Support\Facades\Auth;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\Printer;

/**
 * Builds an ESC/POS byte stream for a 58mm thermal receipt. The layout mirrors
 * resources/views/pdf/transaction_report.blade.php so both prints agree.
 */
class ThermalReceipt
{
    public static function bytes(Transaction $transaction): string
    {
        $transaction->loadMissing(['outlet', 'payment']);

        $width = (int) config('thermal.paper_chars', 32);
        $connector = new DummyPrintConnector;
        $printer = new Printer($connector);
        $details = LegacyIsiLabel::applyAll(
            array_map(fn ($item): object => (object) $item, $transaction->transaction_details ?? []),
        );

        $lineDiscount = collect($details)->sum(fn (object $item): int => (int) ($item->discount_per ?? 0));
        $totalItems = collect($details)->sum(fn (object $item): int => (int) ($item->amount ?? 1));
        $divider = str_repeat('-', $width)."\n";

        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text(self::ascii($transaction->outlet->name ?? 'Bakpia')."\n");
        $printer->setEmphasis(false);
        $printer->setJustification(Printer::JUSTIFY_LEFT);

        $printer->text($divider);
        $printer->text(self::row('Tanggal', $transaction->created_at?->format('d M Y H:i') ?? '-', $width));
        $printer->text(self::row('No. Transaksi', (string) $transaction->id_transaction, $width));
        $printer->text(self::row('Kasir', Auth::user()->name ?? 'Umum', $width));
        $printer->text($divider);

        $printer->setEmphasis(true);
        $printer->text("Detail transaksi:\n");
        $printer->setEmphasis(false);

        foreach ($details as $item) {
            $name = trim(($item->product_name ?? 'Item Name').(isset($item->isi) ? ' '.$item->isi : '')).' ('.($item->amount ?? 1).'x)';
            $printer->text(self::row($name, self::rupiah((int) ($item->price_per ?? 0)), $width));

            if ((int) ($item->discount_per ?? 0) > 0) {
                $printer->text(self::row('  Diskon item', '-'.self::rupiah((int) $item->discount_per), $width));
            }
        }

        $printer->text($divider);
        $printer->text(self::row('Total item', (string) $totalItems, $width));
        $printer->text(self::row('Total', self::rupiah((int) $transaction->total_price), $width));

        if ($lineDiscount > 0) {
            $printer->text(self::row('Diskon item', self::rupiah($lineDiscount), $width));
        }

        if ((int) $transaction->discount > 0) {
            $printer->text(self::row('Diskon transaksi', self::rupiah((int) $transaction->discount), $width));
        }

        $printer->setEmphasis(true);
        $printer->text(self::row('Grand Total', self::rupiah($transaction->grandTotal()), $width));
        $printer->setEmphasis(false);

        $printer->text($divider);
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text('Metode Pembayaran: '.self::ascii($transaction->payment->name ?? 'CASH')."\n");
        $printer->text("Terima Kasih Atas Kunjungan Anda!\n");
        $printer->text("Barang yang sudah dibeli tidak dapat dikembalikan\n");
        $printer->feed(3);
        $printer->cut();

        $bytes = $connector->getData();
        $printer->close();

        return $bytes;
    }

    private static function row(string $left, string $right, int $width): string
    {
        $left = self::ascii($left);
        $room = max(0, $width - mb_strlen($right) - 1);
        $left = mb_strimwidth($left, 0, $room);
        $gap = max(1, $width - mb_strlen($left) - mb_strlen($right));

        return $left.str_repeat(' ', $gap).$right."\n";
    }

    private static function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    private static function ascii(string $text): string
    {
        return iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    }
}
