<?php

namespace App\Notifications\Account;

use App\Models\Customer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Password reset link for a storefront customer (broker `customers`).
 */
class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(Customer $customer): string
    {
        return route('account.password.reset', ['token' => $this->token, 'email' => $customer->email]);
    }

    public function toMail(Customer $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.customers.expire', 60);

        return (new MailMessage)
            ->subject('Đặt lại mật khẩu tài khoản Toshiko')
            ->greeting('Xin chào '.$notifiable->display_name.',')
            ->line('Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản Toshiko gắn với địa chỉ email này.')
            ->action('Đặt lại mật khẩu', $this->url($notifiable))
            ->line("Liên kết có hiệu lực trong {$minutes} phút và chỉ dùng được một lần.")
            ->line('Nếu bạn không yêu cầu, hãy bỏ qua email này: mật khẩu của bạn vẫn được giữ nguyên.')
            ->salutation('Trân trọng, Toshiko');
    }
}
