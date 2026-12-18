<?php

namespace App\Jobs;

use App\Models\PortalToken;
use App\Models\Workspace;
use App\Notifications\PortalAccess;
use App\Support\Tenancy\Tenancy;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Emails a reporter the links to their reports — once for however many were accepted
 * while this job waited, not once per report. Someone who files a dozen snags in an
 * afternoon should get one message, not a dozen.
 *
 * Unique until it starts, so the first acceptance schedules it and the rest within
 * the window simply join it; one accepted after it starts schedules the next.
 */
class SendPortalAccess implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $workspaceId,
        public string $email,
    ) {}

    public function uniqueId(): string
    {
        return $this->workspaceId.':'.strtolower($this->email);
    }

    public function handle(Tenancy $tenancy): void
    {
        $workspace = Workspace::find($this->workspaceId);

        if ($workspace === null) {
            return;
        }

        $tenancy->run($workspace, function () {
            $tokens = PortalToken::where('email', $this->email)
                ->whereNull('notified_at')
                ->where('expires_at', '>', now())
                ->with('issue')
                ->oldest('id')
                ->get()
                ->filter(fn (PortalToken $token) => $token->issue !== null)
                ->values();

            if ($tokens->isEmpty()) {
                return;
            }

            Notification::route('mail', $this->email)->notify(new PortalAccess($tokens));

            PortalToken::whereKey($tokens->modelKeys())->update(['notified_at' => now()]);
        });
    }
}
