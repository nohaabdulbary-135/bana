<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Message;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes a customer account on their own request (App Store rule).
 * Personal and medical data go: prescriptions and their photos, chats and their photos, addresses, favorites,
 * notifications, devices and sessions, and the prescription values copied into their orders.
 * Orders stay for the accounting record, linked to an anonymous customer row with no name or phone.
 */
class AccountDeleter
{
    public const OPEN_STATUSES = ['pending', 'confirmed', 'preparing', 'ready'];

    public function hasOpenOrders(Customer $customer): bool
    {
        return $customer->orders()->whereIn('status', self::OPEN_STATUSES)->exists();
    }

    /**
     * Deletes the account now, or, while an order is still open, records the request so that staff are never left with
     * an order nobody owns. Says whether the account is gone.
     */
    public function request(Customer $customer): bool
    {
        if ($this->hasOpenOrders($customer)) {
            $customer->forceFill(['deletion_requested_at' => $customer->deletion_requested_at ?? now()])->save();

            return false;
        }

        $this->delete($customer);

        return true;
    }

    public function cancelRequest(Customer $customer): void
    {
        $customer->forceFill(['deletion_requested_at' => null])->save();
    }

    /** Finishes the requests whose orders are all completed or cancelled. Returns how many accounts were deleted. */
    public function finishRequested(): int
    {
        $deleted = 0;

        Customer::query()->whereNotNull('deletion_requested_at')->whereNull('deleted_at')
            ->whereDoesntHave('orders', fn (Builder $orders) => $orders->whereIn('status', self::OPEN_STATUSES))
            ->chunkById(100, function (Collection $customers) use (&$deleted): void {
                foreach ($customers as $customer) {
                    // Read again: the customer may have changed their mind or ordered since the list was made.
                    $fresh = $customer->fresh();
                    if ($fresh?->deletion_requested_at === null || $this->hasOpenOrders($fresh)) {
                        continue;
                    }
                    $this->delete($fresh);
                    $deleted++;
                }
            });

        return $deleted;
    }

    public function delete(Customer $customer): void
    {
        $files = [];

        DB::transaction(function () use ($customer, &$files): void {
            $files = [
                ...$customer->prescriptions()->whereNotNull('image_path')->pluck('image_path')->all(),
                ...Message::query()->whereIn('conversation_id', $customer->conversations()->select('id'))->whereNotNull('image_path')->pluck('image_path')->all(),
            ];

            OrderItem::query()->whereIn('order_id', $customer->orders()->select('id'))->update(['prescription' => null]);
            // Notes are the customer's own words.
            $customer->orders()->update(['address' => null, 'notes' => null]);

            $customer->prescriptions()->delete();
            $customer->conversations()->delete();
            $customer->addresses()->delete();
            $customer->favorites()->delete();
            $customer->pushTokens()->delete();
            $customer->notifications()->delete();
            $customer->tokens()->delete();

            // Not AuditLog::record(): that takes the signed-in user, which here is the customer, not a staff member.
            AuditLog::create(['user_id' => null, 'action' => 'customer.deleted', 'subject_type' => $customer->getMorphClass(), 'subject_id' => $customer->id, 'ip' => request()->ip()]);

            if ($customer->orders()->exists()) {
                // phone is unique: a marker that can never match a real number, so the number can register again.
                $customer->forceFill(['name' => null, 'phone' => 'deleted-'.$customer->id, 'phone_verified_at' => null, 'deletion_requested_at' => null, 'deleted_at' => now()])->save();
            } else {
                $customer->delete();
            }
        });

        // Files only after the rows are gone, so a failed transaction never leaves records without their photos.
        Storage::disk('local')->delete($files);
    }
}
