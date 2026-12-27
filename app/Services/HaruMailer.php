<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\EmailLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class HaruMailer
{
    public function sendOrderConfirmation(Order $order, string $paymentId): void
    {
        $order->loadMissing('items');
        $frontendUrl = rtrim((string) config('haru.frontend_url', 'http://localhost:3000'), '/');
        $adminEmail = trim((string) config('haru.admin_email', 'info.vishwjeetkumar@gmail.com'));

        // 1. Customer order confirmation
        $customerSubject = "Your Vishu eStore downloads are ready — {$order->order_number}";
        $this->sendAndLog(
            to: $order->customer_email,
            subject: $customerSubject,
            category: 'Order Receipt',
            view: 'emails.order-confirmation',
            data: [
                'emailTitle' => $customerSubject,
                'badgeText' => 'Vishu eStore · Order Receipt',
                'order' => $order,
                'paymentId' => $paymentId,
                'forAdmin' => false,
                'ctaUrl' => "{$frontendUrl}/account",
            ],
            preview: "Total ₹{$order->total} · Payment {$paymentId} · Signed links valid for 30 days."
        );

        // 2. Admin notification copy
        if ($adminEmail !== '') {
            $adminSubject = "[Haru Admin] New Paid Order {$order->order_number} (₹{$order->total})";
            $this->sendAndLog(
                to: $adminEmail,
                subject: $adminSubject,
                category: 'Order Receipt',
                view: 'emails.order-confirmation',
                data: [
                    'emailTitle' => $adminSubject,
                    'badgeText' => 'Admin Order Alert · 하루',
                    'order' => $order,
                    'paymentId' => $paymentId,
                    'forAdmin' => true,
                    'ctaUrl' => "{$frontendUrl}/dashboard",
                ],
                preview: "Paid by {$order->customer_name} ({$order->customer_email}) · ₹{$order->total} · {$paymentId}"
            );
        }
    }

    public function sendPaymentFailed(Order $order, string $reason): void
    {
        $frontendUrl = rtrim((string) config('haru.frontend_url', 'http://localhost:3000'), '/');
        $adminEmail = trim((string) config('haru.admin_email', 'info.vishwjeetkumar@gmail.com'));
        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Payment was cancelled or could not be verified.';

        // 1. Customer failure notice
        $customerSubject = "Payment incomplete for order {$order->order_number} — Vishu eStore";
        $this->sendAndLog(
            to: $order->customer_email,
            subject: $customerSubject,
            category: 'Payment Failed',
            view: 'emails.payment-failed',
            data: [
                'emailTitle' => $customerSubject,
                'badgeText' => 'Vishu eStore · Payment Update',
                'order' => $order,
                'reason' => $cleanReason,
                'forAdmin' => false,
                'ctaUrl' => "{$frontendUrl}/checkout",
            ],
            preview: "Order {$order->order_number} (₹{$order->total}) failed: {$cleanReason}"
        );

        // 2. Admin failure alert
        if ($adminEmail !== '') {
            $adminSubject = "[Haru Admin] Payment Failed — {$order->order_number} (₹{$order->total})";
            $this->sendAndLog(
                to: $adminEmail,
                subject: $adminSubject,
                category: 'Payment Failed',
                view: 'emails.payment-failed',
                data: [
                    'emailTitle' => $adminSubject,
                    'badgeText' => 'Admin Alert · Payment Failed',
                    'order' => $order,
                    'reason' => $cleanReason,
                    'forAdmin' => true,
                    'ctaUrl' => "{$frontendUrl}/dashboard",
                ],
                preview: "Customer {$order->customer_email} · ₹{$order->total} · {$cleanReason}"
            );
        }
    }

    public function sendEmailVerification(User $user): void
    {
        $verifyUrl = URL::temporarySignedRoute(
            'api.v1.auth.verify-email',
            now()->addHours(24),
            [
                'id' => $user->id,
                'hash' => sha1($user->email),
            ]
        );

        $subject = 'Welcome to Vishu eStore — Please verify your email';
        $this->sendAndLog(
            to: $user->email,
            subject: $subject,
            category: 'Verification',
            view: 'emails.verify-email',
            data: [
                'emailTitle' => $subject,
                'badgeText' => 'Vishu eStore · 하루',
                'user' => $user,
                'verifyUrl' => $verifyUrl,
            ],
            preview: "Verification link sent to {$user->email} (expires in 24h)."
        );
    }

    public function sendPasswordReset(User $user, string $resetUrl): void
    {
        $subject = 'Reset your password — Vishu eStore';
        $this->sendAndLog(
            to: $user->email,
            subject: $subject,
            category: 'Password Reset',
            view: 'emails.reset-password',
            data: [
                'emailTitle' => $subject,
                'badgeText' => 'Vishu eStore · Password Reset',
                'user' => $user,
                'resetUrl' => $resetUrl,
            ],
            preview: "Password reset link sent to {$user->email} (expires in 60 minutes)."
        );
    }

    public function sendWelcomeCoupon(string $email, Coupon $coupon): void
    {
        $frontendUrl = rtrim((string) config('haru.frontend_url', 'http://localhost:3000'), '/');
        $subject = "Your {$coupon->discount_percent}% off welcome gift — {$coupon->code} | Vishu eStore";

        $this->sendAndLog(
            to: $email,
            subject: $subject,
            category: 'Welcome Coupon',
            view: 'emails.welcome-coupon',
            data: [
                'emailTitle' => $subject,
                'badgeText' => 'Vishu eStore · Welcome Gift',
                'coupon' => $coupon,
                'ctaUrl' => "{$frontendUrl}/shop",
            ],
            preview: "Sent one-time welcome coupon {$coupon->code} ({$coupon->discount_percent}% off) to {$email}."
        );
    }

    private function sendAndLog(
        string $to,
        string $subject,
        string $category,
        string $view,
        array $data,
        string $preview
    ): void {
        $statusNote = 'Sent';
        try {
            $replyToAddress = (string) config('mail.from.address');
            $replyToName = (string) config('mail.from.name', 'Vishu eStore');
            Mail::send($view, $data, function ($message) use ($to, $subject, $replyToAddress, $replyToName) {
                $message->to($to)->subject($subject);
                if ($replyToAddress !== '') {
                    $message->replyTo($replyToAddress, $replyToName);
                }
            });
        } catch (\Throwable $e) {
            $statusNote = 'Logged (SMTP error: ' . mb_substr($e->getMessage(), 0, 80) . ')';
            Log::warning('HaruMailer send failed', [
                'to' => $to,
                'subject' => $subject,
                'error' => $e->getMessage(),
            ]);
        }

        EmailLog::create([
            'external_id' => 'eml-' . time() . '-' . substr(bin2hex(random_bytes(3)), 0, 5),
            'to' => $to,
            'subject' => $subject,
            'category' => $category,
            'body_preview' => mb_substr("[{$statusNote}] {$preview}", 0, 480),
            'sent_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
        ]);
    }
}
