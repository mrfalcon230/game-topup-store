<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The receipt that matters: the codes the customer paid for. Built as inline
 * HTML so the mail works before any theme exists, and queued so a slow SMTP
 * server cannot hold up delivery.
 */
class OrderDeliveredMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'أوردرك جاهز — '.$this->order->reference);
    }

    public function build(): self
    {
        $order = $this->order->loadMissing('items.codes');

        $rows = '';

        foreach ($order->items as $item) {
            $codes = e($item->codes->pluck('code')->implode(', '));
            $rows .= '<tr>'
                .'<td style="padding:8px 12px;border-bottom:1px solid #eee">'.e($item->product_name).'</td>'
                .'<td style="padding:8px 12px;border-bottom:1px solid #eee">'.$item->quantity.'</td>'
                .'<td style="padding:8px 12px;border-bottom:1px solid #eee;font-family:monospace">'.$codes.'</td>'
                .'</tr>';
        }

        $places = $order->currency->exponent();
        $amount = number_format($order->total_minor / (10 ** $places), $places, '.', '');
        $symbol = $order->currency->symbol();
        $url = route('orders.show', $order->reference);
        $reference = $order->reference;

        return $this->html(<<<HTML
            <div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;color:#141a22">
                <h2>أوردرك اتسلّم</h2>
                <p>شكرًا لشرائك. دي الأكواد بتاعتك:</p>
                <table style="border-collapse:collapse;width:100%">
                    <thead>
                        <tr>
                            <th style="text-align:right;padding:8px 12px;background:#f6f7f9">المنتج</th>
                            <th style="text-align:right;padding:8px 12px;background:#f6f7f9">الكمية</th>
                            <th style="text-align:right;padding:8px 12px;background:#f6f7f9">الكود</th>
                        </tr>
                    </thead>
                    <tbody>{$rows}</tbody>
                </table>
                <p style="margin-top:16px">الإجمالي: <strong>{$amount} {$symbol}</strong></p>
                <p><a href="{$url}">افتح الأوردر في المتجر</a></p>
                <p style="color:#5b6472;font-size:12px">رقم الأوردر: {$reference}</p>
            </div>
            HTML);
    }
}
