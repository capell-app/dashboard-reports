<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Notifications;

use Capell\DashboardReports\Data\Dashboard\WeeklyDigestData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class DashboardReportDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string|null  $siteName  The one site the recipient works on, named in the header; null names the application.
     */
    public function __construct(public readonly WeeklyDigestData $digest, public readonly ?string $siteName = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * The HTML part is a self-contained email layout with inline styles; the
     * plain-text part carries the same figures as lines of text.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('capell-dashboard-reports::dashboard.digest_subject', [
                'from' => $this->digest->rangeStart->toFormattedDateString(),
                'to' => $this->digest->lastDay()->toFormattedDateString(),
            ]))
            ->view([
                'html' => 'capell-dashboard-reports::mail.weekly-digest-html',
                'text' => 'capell-dashboard-reports::mail.weekly-digest-text',
            ], ['digest' => $this->digest, 'siteName' => $this->siteName]);
    }
}
