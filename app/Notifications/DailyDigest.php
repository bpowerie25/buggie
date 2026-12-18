<?php

namespace App\Notifications;

use App\Http\Controllers\UnsubscribeController;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * Everything since yesterday morning, in one email.
 *
 * Built from plain arrays by SendDailyDigests, which has already decided what this
 * person may see. Nothing here asks again.
 */
class DailyDigest extends Notification
{
    use Queueable;

    /** @param array<int, array<string, mixed>> $sections One per workspace. */
    public function __construct(public array $sections) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $issues = collect($this->sections)->sum(fn ($s) => count($s['issues']));
        $reports = collect($this->sections)->sum(fn ($s) => collect($s['triage'])->sum('count'));

        $parts = array_filter([
            $issues ? $issues.' '.($issues === 1 ? 'issue' : 'issues').' with activity' : null,
            $reports ? $reports.' new '.($reports === 1 ? 'report' : 'reports').' to triage' : null,
        ]);

        $mail = (new MailMessage)
            ->subject('Your daily summary: '.implode(', ', $parts))
            ->greeting('Good morning');

        foreach ($this->sections as $section) {
            if (count($this->sections) > 1) {
                $mail->line('## '.AccessRequested::plain($section['workspace']->name));
            }

            foreach ($section['triage'] as $row) {
                $mail->line("**Triage** · {$row['count']} new in ".AccessRequested::plain($row['project']).": [Open Triage]({$row['url']})");
            }

            foreach ($section['issues'] as $issue) {
                $mail->line("**[{$issue['key']}]({$issue['url']})** {$issue['title']}");

                foreach ($issue['lines'] as $line) {
                    $mail->line('- '.$line);
                }
            }
        }

        $unsubscribe = UnsubscribeController::url($notifiable);

        return $mail
            ->line('You get this once a day. You can change that, or stop it, in [your notification settings]('
                .workspace_url($this->sections[0]['workspace']->slug, 'settings/notifications').').')
            ->line("[Unsubscribe from all email]({$unsubscribe}).")
            ->withSymfonyMessage(function (Email $message) use ($unsubscribe) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
