<?php

namespace App\Console\Commands;

use App\Models\PendingNotification;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\DailyDigest;
use App\Notifications\IssueDigest;
use App\Support\Reports\TriageAlert;
use App\Support\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * One email each morning for people who chose that over a message per issue.
 *
 * Runs every hour and sends to whoever it is currently eight o'clock for, in their own
 * timezone. Everything that has gathered since is in it, across every workspace they
 * belong to, and a day with nothing in it sends nothing.
 */
class SendDailyDigests extends Command
{
    protected $signature = 'notifications:daily {--now : Ignore the hour and send to everybody on the daily email}';

    protected $description = 'Send the morning digest to people who chose a daily email';

    public function handle(Tenancy $tenancy): int
    {
        $sent = 0;

        User::query()
            ->whereRaw("notification_settings->>'email_frequency' = ?", [User::FREQUENCY_DAILY])
            ->each(function (User $user) use ($tenancy, &$sent) {
                if (! $user->emailsDaily() || (! $this->option('now') && ! $this->isMorningFor($user))) {
                    return;
                }

                $sections = [];

                foreach ($user->workspaces as $workspace) {
                    $section = $tenancy->run($workspace, fn () => $this->section($user, $workspace));

                    if ($section !== null) {
                        $sections[] = $section;
                    }
                }

                if ($sections !== []) {
                    $user->notify(new DailyDigest($sections));
                    $sent++;
                }
            });

        $this->info("Sent {$sent} daily digest".($sent === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }

    private function isMorningFor(User $user): bool
    {
        try {
            return now($user->timezone ?: 'UTC')->hour === User::DAILY_DIGEST_HOUR;
        } catch (\Throwable) {
            // A timezone name nothing recognises: treat it as UTC rather than never sending.
            return now('UTC')->hour === User::DAILY_DIGEST_HOUR;
        }
    }

    /**
     * What happened in one workspace, or null when there is nothing to say. Entries
     * are deleted as they are taken, whether or not the person may still see the
     * issue, exactly as the instant digest does.
     *
     * @return array{workspace: Workspace, issues: array<int, array<string, mixed>>, triage: array<int, array<string, mixed>>}|null
     */
    private function section(User $user, Workspace $workspace): ?array
    {
        return DB::transaction(function () use ($user, $workspace) {
            $entries = PendingNotification::with(['actor:id,name', 'issue.project', 'issue.workspace'])
                ->where('user_id', $user->id)
                ->where('created_at', '<=', now())
                ->lockForUpdate()
                ->orderBy('created_at')
                ->get();

            $issues = [];

            foreach ($entries->groupBy('issue_id') as $group) {
                $issue = $group->first()->issue;

                // Asked again now: a day is long enough for access to change.
                if ($issue === null || ! Gate::forUser($user)->allows('view', $issue)) {
                    continue;
                }

                $issues[] = [
                    'key' => $issue->key,
                    'title' => $issue->title,
                    'url' => workspace_url($workspace->slug, 'issues/'.$issue->key),
                    'lines' => (new IssueDigest($issue, $group))->lines($user),
                ];
            }

            PendingNotification::whereIn('id', $entries->pluck('id'))->delete();

            $triage = $this->triage($user, $workspace);

            return $issues === [] && $triage === []
                ? null
                : ['workspace' => $workspace, 'issues' => $issues, 'triage' => $triage];
        });
    }

    /**
     * Reports that arrived in the last day for projects this person triages. Counted
     * the way the instant alert counts: a repeat of a bug already waiting is one.
     *
     * @return array<int, array<string, mixed>>
     */
    private function triage(User $user, Workspace $workspace): array
    {
        if (! ($user->membershipIn($workspace)?->isStaff() ?? false)) {
            return [];
        }

        return Report::awaitingTriage()
            ->with('project')
            ->where('created_at', '>=', now()->subDay())
            ->get()
            ->groupBy('project_id')
            ->map(function ($reports) use ($user, $workspace) {
                $project = $reports->first()->project;

                if (! TriageAlert::recipients($project, $workspace)->contains('id', $user->id)) {
                    return null;
                }

                return [
                    'project' => $project->name,
                    'count' => $reports->unique(fn (Report $r) => $r->fingerprint ?? 'r'.$r->id)->count(),
                    'url' => workspace_url($workspace->slug, 'inbox'),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
