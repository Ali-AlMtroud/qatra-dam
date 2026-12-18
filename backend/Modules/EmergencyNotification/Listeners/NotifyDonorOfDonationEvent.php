<?php

namespace Modules\EmergencyNotification\Listeners;

use App\Events\DonationEvent;
use Modules\EmergencyNotification\Services\PushSender;

/** Turns donation events into push notifications for the donor (Arabic, the platform's default language). */
class NotifyDonorOfDonationEvent
{
    private const NOTIFICATION_TYPE = [
        'booked' => 'Reminder', 'rescheduled' => 'Reminder', 'cancelled' => 'Reminder', 'reminder' => 'Reminder',
        'completed' => 'System', 'deferred' => 'Eligibility', 'tested' => 'System',
        'transfused' => 'Life Saved', 'badge' => 'Reward',
    ];

    public function __construct(private PushSender $push) {}

    public function handle(DonationEvent $event): void
    {
        $d = $event->data;
        [$title, $message] = match ($event->type) {
            'booked' => ['تم تأكيد موعدك', "موعد التبرع في {$d['facility']} يوم {$d['time']}. أظهر رمز QR عند الوصول."],
            'rescheduled' => ['تم تعديل موعدك', "موعدك الجديد في {$d['facility']} يوم {$d['time']}."],
            'cancelled' => ['تم إلغاء موعدك', 'يمكنك حجز موعد جديد في أي وقت.'],
            'reminder' => ['تذكير بموعد التبرع', "موعدك غداً في {$d['facility']} الساعة {$d['time']}."],
            'completed' => ['شكراً لتبرعك', "يمكنك التبرع مجدداً بعد {$d['next']}. سنخبرك عندما يُستخدم دمك."],
            'deferred' => ['تأجيل مؤقت', "شكراً لحضورك. يمكنك التبرع مجدداً بعد {$d['until']}."],
            // never reveal a positive result in a notification: the donor is asked to visit the blood bank
            'tested' => $d['passed']
                ? ['نتائج فحص دمك سليمة', 'كيس دمك أصبح جاهزاً لإنقاذ مريض.']
                : ['يرجى مراجعة بنك الدم', 'نتيجة فحصك الأخير تحتاج متابعة. يرجى زيارة بنك الدم لاستشارة سرية.'],
            'transfused' => ['دمك أنقذ حياة ❤', "كيس الدم الذي تبرعت به نُقل اليوم لمريض في {$d['facility']}. شكراً لك، وحصلت على {$d['points']} نقطة."],
            'badge' => ['شارة جديدة', 'حصلت على: '.implode('، ', $d['badges']).'. شاهد شاراتك في صفحة المكافآت.'],
            default => [null, null],
        };
        if ($title) {
            $this->push->send('donor', $event->donorId, self::NOTIFICATION_TYPE[$event->type], $title, $message);
        }
    }
}
