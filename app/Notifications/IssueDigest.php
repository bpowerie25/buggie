<?php

namespace App\Notifications;

use App\Enums\NotificationReason;
use App\Http\Controllers\UnsubscribeController;
use App\Models\Issue;
use App\Models\PendingNotification;
use App\Models\User;
use App\Support\Issues\AuthorLabel;
use App\Support\Mail\ReplyAddress;
use App\Support\Notifications\ActivitySentence;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Symfony\Component\Mime\Email;

/**
 * Everything that happened to one issue, for one person, since the last send.
 */
class IssueDigest extends Notification
{
    use Queueable;

    /** @param Collection<int, PendingNotification> $entries */
    public function __construct(
        public Issue $issue,
        public Collection $entries,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        // Somebody who unsubscribed still has the in-app list; only the email stops.
        return $notifiable instanceof User && ! $notifiable->wantsEmail()
            ? ['database']
            : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lines = $this->lines($notifiable);

        $mail = (new MailMessage)
            ->subject("[{$this->issue->key}] {$this->issue->title}")
            // Replies come back to this comment thread rather than to a no-reply void.
            ->replyTo(ReplyAddress::for($this->issue, $notifiable))
            ->greeting("{$this->issue->key}: {$this->issue->title}");

        foreach ($lines as $line) {
            $mail->line($line);
        }

        $unsubscribe = UnsubscribeController::url($notifiable, $this->issue);

        return $mail
            ->action('Open issue', workspace_url($this->issue->workspace->slug, 'issues/'.$this->issue->key))
            ->line('Reply to this email to comment on the issue.')
            ->line("Too much email? [Stop watching this issue, or unsubscribe]({$unsubscribe}).")
            // What mail clients turn into their own unsubscribe button, and what Gmail
            // and Yahoo require of anyone sending in volume. One click means all email.
            ->withSymfonyMessage(function (Email $message) use ($unsubscribe) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'issue_key' => $this->issue->key,
            'issue_title' => $this->issue->title,
            'reasons' => $this->entries->pluck('reason')->unique()->values()->all(),
            'lines' => $this->lines($notifiable),
        ];
    }

    /** @return array<int, string> */
    public function lines(object $notifiable): array
    {
        // A client reads the team as the workspace, as on every screen they see,
        // unless the workspace chooses to show its staff by name.
        $workspace = $this->issue->workspace;
        $staff = $notifiable instanceof User && ($notifiable->membershipIn($workspace)?->isStaff() ?? false);

        return $this->entries
            ->map(fn ($entry): string => ActivitySentence::for(
                NotificationReason::from($entry->reason),
                $entry->actor ? AuthorLabel::for($entry->actor, $workspace, readerIsStaff: $staff) : null,
                $entry->data ?? [],
            ))
            ->unique()
            ->values()
            ->all();
    }
}
