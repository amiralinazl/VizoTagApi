<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $code, public string $adminName) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'کد تایید ورود به پنل مدیریت ویزوتگ',
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: "<div dir='rtl' style='font-family:Tahoma,sans-serif;padding:20px;border:1px solid #eee;border-radius:10px;'>
                <h3>سلام {$this->adminName} عزیز،</h3>
                <p>کد تایید ۶ رقمی شما برای ورود به پنل مدیریت کل ویزوتگ:</p>
                <div style='font-size:28px;font-weight:bold;letter-spacing:6px;background:#f4f6f8;padding:12px 20px;display:inline-block;border-radius:8px;color:#111;'>{$this->code}</div>
                <p style='color:#666;font-size:12px;margin-top:16px;'>این کد تا ۳ دقیقه آینده معتبر است. در صورتی که شما درخواست ورود نداده‌اید، این ایمیل را نادیده بگیرید.</p>
            </div>"
        );
    }
}