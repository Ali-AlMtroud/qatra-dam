<?php

namespace Modules\EmergencyNotification\Listeners;

use App\Events\InventoryEvent;
use Modules\EmergencyNotification\Services\PushSender;

/** Push alerts for the facility staff: shortages and blood transfers (inventory), new bags to test (laboratory). */
class NotifyStaffOfInventoryEvent
{
    public function __construct(private PushSender $push) {}

    public function handle(InventoryEvent $event): void
    {
        $d = $event->data;
        [$title, $message] = match ($event->type) {
            'shortage' => ['نقص في المخزون', "المخزون أقل من حد الأمان: {$d['items']}. افتح شاشة النقل لاقتراح مصادر."],
            'transfer_requested' => ['طلب نقل دم', "{$d['to']} يطلب {$d['count']} كيس ({$d['blood_type']} {$d['product']}). جهّزها وامسحها عند الإرسال."],
            'transfer_sent' => ['أكياس في الطريق إليك', "أرسل {$d['from']} الكيس {$d['barcode']}. امسحه عند الاستلام."],
            'transfer_late' => ['نقل متأخر', "الكيس {$d['barcode']} في الطريق من {$d['from']} إلى {$d['to']} منذ أكثر من {$d['hours']} ساعات."],
            'bags_to_test' => ['أكياس جديدة للفحص', "انتهى سحب تبرع: {$d['count']} كيس قيد الفحص ({$d['barcodes']})."],
            default => [null, null],
        };
        if (! $title) {
            return;
        }
        foreach ($event->staffIds as $staffId) {
            $this->push->send('staff', (int) $staffId, 'Transfer Alert', $title, $message);
        }
    }
}
