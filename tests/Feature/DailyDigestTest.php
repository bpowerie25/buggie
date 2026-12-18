<?php

namespace Tests\Feature;

use App\Actions\AddComment;
use App\Enums\WatchReason;
use App\Enums\WorkspaceRole;
use App\Models\Issue;
use App\Models\PendingNotification;
use App\Models\Project;
use App\Models\User;
use App\Notifications\DailyDigest;
use App\Notifications\IssueDigest;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DailyDigestTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: \App\Models\Workspace, 1: User, 2: User} */
    private function setUpBusyIssue(string $frequency, string $timezone = 'UTC'): array
    {
        [$workspace, $actor] = $this->workspaceWithMember(slug: 'acme');

        $watcher = User::factory()->create([
            'timezone' => $timezone,
            'notification_settings' => ['email_frequency' => $frequency],
        ]);
        $workspace->members()->attach($watcher->id, ['role' => WorkspaceRole::Member->value, 'joined_at' => now()]);

        app(Tenancy::class)->run($workspace, function () use ($actor, $watcher) {
            $issue = Issue::factory()->create(['project_id' => Project::factory()->create()->id]);
            $issue->watch($watcher, WatchReason::Manual);

            foreach (range(1, 3) as $i) {
                app(AddComment::class)->handle($issue, ['body' => $this->doc("note {$i}"), 'is_internal' => true], $actor);
            }
        });

        return [$workspace, $actor, $watcher];
    }

    #[Test]
    public function a_daily_person_is_left_out_of_the_instant_flush(): void
    {
        Notification::fake();
        $this->setUpBusyIssue('daily');

        Carbon::setTestNow(now()->addMinutes(10));
        $this->artisan('notifications:flush')->assertSuccessful();

        Notification::assertNothingSent();
        $this->assertSame(3, PendingNotification::withoutGlobalScopes()->count());
    }

    #[Test]
    public function an_instant_person_still_gets_the_instant_digest(): void
    {
        Notification::fake();
        [, , $watcher] = $this->setUpBusyIssue('instant');

        Carbon::setTestNow(now()->addMinutes(10));
        $this->artisan('notifications:flush')->assertSuccessful();

        Notification::assertSentTo($watcher, IssueDigest::class);
    }

    #[Test]
    public function the_daily_email_goes_at_eight_in_their_timezone_and_only_then(): void
    {
        Notification::fake();
        [, , $watcher] = $this->setUpBusyIssue('daily', 'Europe/Dublin');

        // 07:00 UTC in December is 07:00 in Dublin: not yet.
        Carbon::setTestNow(Carbon::parse('2026-12-19 07:00:00', 'UTC'));
        $this->artisan('notifications:daily')->assertSuccessful();
        Notification::assertNothingSent();

        Carbon::setTestNow(Carbon::parse('2026-12-19 08:00:00', 'UTC'));
        $this->artisan('notifications:daily')->assertSuccessful();

        Notification::assertSentToTimes($watcher, DailyDigest::class, 1);
        $this->assertSame(0, PendingNotification::withoutGlobalScopes()->count());

        // Nothing new, nothing sent.
        $this->artisan('notifications:daily')->assertSuccessful();
        Notification::assertSentToTimes($watcher, DailyDigest::class, 1);
    }

    #[Test]
    public function the_daily_email_lists_each_issue_once_with_all_its_activity(): void
    {
        Notification::fake();
        [, , $watcher] = $this->setUpBusyIssue('daily');

        $this->artisan('notifications:daily', ['--now' => true])->assertSuccessful();

        Notification::assertSentTo($watcher, DailyDigest::class, function (DailyDigest $mail) {
            return count($mail->sections) === 1 && count($mail->sections[0]['issues']) === 1;
        });
    }

    #[Test]
    public function someone_who_switched_email_off_gets_neither(): void
    {
        Notification::fake();
        [, , $watcher] = $this->setUpBusyIssue('daily');
        $watcher->forceFill(['notification_settings' => ['email' => false, 'email_frequency' => 'daily']])->save();

        $this->artisan('notifications:daily', ['--now' => true])->assertSuccessful();

        Notification::assertNotSentTo($watcher, DailyDigest::class);
    }

    #[Test]
    public function the_choice_is_saved_from_the_preferences_page(): void
    {
        [$workspace] = $this->workspaceWithMember(slug: 'acme');
        $user = User::factory()->create();
        $workspace->members()->attach($user->id, ['role' => WorkspaceRole::Member->value, 'joined_at' => now()]);

        $this->actingAs($user)
            ->patch($this->workspaceUrl($workspace, '/settings/notifications'), ['reasons' => [], 'frequency' => 'daily'])
            ->assertRedirect();

        $this->assertTrue($user->fresh()->emailsDaily());
    }

    #[Test]
    public function the_timezone_is_saved_and_a_made_up_one_is_refused(): void
    {
        [$workspace] = $this->workspaceWithMember(slug: 'acme');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $workspace->members()->attach($user->id, ['role' => WorkspaceRole::Member->value, 'joined_at' => now()]);
        $url = $this->workspaceUrl($workspace, '/settings/notifications');

        $this->actingAs($user)->patch($url, ['reasons' => [], 'timezone' => 'Europe/Dublin'])->assertRedirect();
        $this->assertSame('Europe/Dublin', $user->fresh()->timezone);

        $this->actingAs($user)->patch($url, ['reasons' => [], 'timezone' => 'Mars/Olympus'])->assertSessionHasErrors('timezone');
        $this->assertSame('Europe/Dublin', $user->fresh()->timezone);
    }

    /** @return array<string, mixed> */
    private function doc(string $text): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    }
}
