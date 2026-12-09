<?php

namespace App\Notifications;

use App\Models\Prescription;

/**
 * Tells the customer the result of a review. The body never contains medical values.
 */
class PrescriptionReviewedNotification extends CustomerNotification
{
    public function __construct(public readonly Prescription $prescription) {}

    public function toPush(object $notifiable): array
    {
        $approved = $this->prescription->status === 'approved';

        return [
            'title' => 'مراجعة الوصفة',
            'body' => $approved ? 'تم اعتماد وصفتك.' : 'لم نستطع اعتماد وصفتك، افتح التطبيق لمعرفة السبب.',
            'data' => ['type' => 'prescription', 'id' => $this->prescription->id],
        ];
    }
}
