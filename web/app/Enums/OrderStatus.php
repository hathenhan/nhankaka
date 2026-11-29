<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Order lifecycle: pending → confirmed → processing → shipping → completed,
 * with cancelled and refunded as exits (see {@see self::canTransitionTo()}).
 */
enum OrderStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case Shipping = 'shipping';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ xác nhận',
            self::Confirmed => 'Đã xác nhận',
            self::Processing => 'Đang xử lý',
            self::Shipping => 'Đang giao',
            self::Completed => 'Hoàn thành',
            self::Cancelled => 'Đã huỷ',
            self::Refunded => 'Đã hoàn tiền',
        };
    }

    /**
     * Filament badge colour.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed => 'info',
            self::Processing => 'primary',
            self::Shipping => 'info',
            self::Completed => 'success',
            self::Cancelled => 'danger',
            self::Refunded => 'gray',
        };
    }

    /**
     * Statuses this one may move to.
     *
     * Cancelling is possible until the goods leave the warehouse. A refund follows a
     * completed order or a cancelled one; whether a cancelled order was actually paid
     * is checked by Order::transitionTo(), the enum only knows the shape of the flow.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Processing, self::Cancelled],
            self::Processing => [self::Shipping, self::Cancelled],
            self::Shipping => [self::Completed],
            self::Completed => [self::Refunded],
            self::Cancelled => [self::Refunded],
            self::Refunded => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /**
     * No further move is possible.
     */
    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * Still being worked on (not completed, cancelled or refunded).
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::Processing, self::Shipping], true);
    }
}
