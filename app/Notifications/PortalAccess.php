<?php

namespace App\Notifications;

use App\Models\PortalToken;
use Illuminate\Support\Collection;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to whoever reported a bug, so they can follow it without being made to create
 * an account.
 */
class PortalAccess extends Notification
{
    use Queueable;

    /** @param  Collection<int, PortalToken>  $tokens One per report; several when they were batched. */
    public function __construct(public Collection $tokens) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->tokens->count() === 1) {
            $token = $this->tokens->first();
            $issue = $token->issue;

            return (new MailMessage)
                ->subject("We're looking into your report: {$issue->title}")
                ->greeting('Thanks for the report')
                ->line("We've logged it as {$issue->key} and you can follow it at the link below.")
                ->action('Follow your report', $token->url())
                ->line('You can reply there, and you will hear from us when it changes.')
                ->line('The link is private to you — please do not forward it.');
        }

        $mail = (new MailMessage)
            ->subject("We're looking into your {$this->tokens->count()} reports")
            ->greeting('Thanks for the reports')
            ->line("We've logged them, and you can follow each one at its link below.");

        foreach ($this->tokens as $token) {
            $mail->line("**{$token->issue->key}** · {$token->issue->title}: [Follow this report]({$token->url()})");
        }

        return $mail
            ->line('You can reply on any of them, and you will hear from us when one changes.')
            ->line('The links are private to you — please do not forward them.');
    }
}
