<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** The daily email with low-stock items and batches that are expiring or expired. */
class StockAlertDigest extends Notification
{
    public function __construct(
        private Collection $lowStock,
        private Collection $expiring,
        private Collection $expired,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('CoreStock24 daily stock digest: :low low, :expiring expiring, :expired expired', [
                'low' => $this->lowStock->count(), 'expiring' => $this->expiring->count(), 'expired' => $this->expired->count(),
            ]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        if ($this->lowStock->isNotEmpty()) {
            $mail->line(__('**Low stock** (on hand at or below reorder level):'));
            foreach ($this->lowStock->take(40) as $l) {
                $mail->line(__('- :product at :store: :qty on hand, reorder at :reorder', [
                    'product' => $l->product->name.($l->variant ? ' '.$l->variant->name : ''), 'store' => $l->store->name, 'qty' => $l->on_hand + 0, 'reorder' => $l->effectiveReorderLevel(),
                ]));
            }
        }
        if ($this->expiring->isNotEmpty()) {
            $mail->line(__('**Expiring soon**:'));
            foreach ($this->expiring->take(40) as $b) {
                $mail->line(__('- :product batch :batch at :store expires :date (:qty on hand)', [
                    'product' => $b->product->name, 'batch' => $b->batch_number, 'store' => $b->store->name, 'date' => $b->expires_at->toDateString(), 'qty' => $b->on_hand + 0,
                ]));
            }
        }
        if ($this->expired->isNotEmpty()) {
            $mail->line(__('**Expired, still in stock**:'));
            foreach ($this->expired->take(40) as $b) {
                $mail->line(__('- :product batch :batch at :store expired :date (:qty on hand)', [
                    'product' => $b->product->name, 'batch' => $b->batch_number, 'store' => $b->store->name, 'date' => $b->expires_at->toDateString(), 'qty' => $b->on_hand + 0,
                ]));
            }
        }

        return $mail->action(__('Open the Low stock list'), route('alerts.low-stock'));
    }
}
