<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes what staff received or gave back. The order row is locked, so two staff recording at once cannot take
 * more than the order's total or give back more than was paid.
 */
class PaymentRecorder
{
    public function receive(Order $order, int $amount, string $method, User $user, ?string $note = null): Payment
    {
        return $this->record($order, 'payment', $amount, $method, $user, $note);
    }

    public function refund(Order $order, int $amount, string $method, User $user, ?string $note = null): Payment
    {
        return $this->record($order, 'refund', $amount, $method, $user, $note);
    }

    private function record(Order $order, string $type, int $amount, string $method, User $user, ?string $note): Payment
    {
        return DB::transaction(function () use ($order, $type, $amount, $method, $user, $note): Payment {
            $fresh = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $limit = $type === 'refund' ? $fresh->paidAmount() : $fresh->remainingAmount();

            if ($amount < 1 || $amount > $limit) {
                throw ValidationException::withMessages(['amount' => $type === 'refund'
                    ? 'المبلغ أكبر من المدفوع أو غير صحيح.'
                    : 'المبلغ أكبر من المتبقي أو غير صحيح.']);
            }

            $payment = $fresh->payments()->create([
                'type' => $type,
                'amount' => $amount,
                'method' => $method,
                'status' => 'paid',
                'user_id' => $user->id,
                'note' => $note,
                'paid_at' => now(),
            ]);
            AuditLog::record("order.{$type}_recorded", $fresh, $user, ['payment_id' => $payment->id, 'amount' => $amount, 'method' => $method]);

            return $payment;
        });
    }
}
