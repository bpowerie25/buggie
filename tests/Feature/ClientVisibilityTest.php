<?php

namespace Tests\Feature;

use App\Actions\AddComment;
use App\Enums\IssueVisibility;
use App\Enums\WorkspaceRole;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The client visibility plane. A client seeing an internal note is the failure this
 * whole design is arranged against, so it is tested from the outside, over HTTP.
 */
class ClientVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: \App\Models\Workspace, 1: User, 2: User, 3: Project, 4: Issue} */
    private function scenario(): array
    {
        [$workspace, $staff] = $this->workspaceWithMember(WorkspaceRole::Member, 'acme');

        $client = User::factory()->create(['name' => 'Client Person']);
        $workspace->members()->attach($client->id, [
            'role' => WorkspaceRole::Client->value,
            'joined_at' => now(),
        ]);

        [$project, $issue] = app(Tenancy::class)->run($workspace, function () {
            $project = Project::factory()->create(['key' => 'WEB']);

            return [$project, Issue::factory()->clientVisible()->create([
                'project_id' => $project->id,
            ])];
        });

        $project->clients()->attach($client->id, ['role' => 'client_manager']);

        return [$workspace, $staff, $client, $project, $issue];
    }

    #[Test]
    public function a_client_never_receives_internal_comments(): void
    {
        [$workspace, $staff, $client, , $issue] = $this->scenario();

        app(Tenancy::class)->run($workspace, function () use ($issue, $staff) {
            app(AddComment::class)->handle($issue, [
                'body' => $this->doc('Dave broke the migration again'),
                'is_internal' => true,
            ], $staff);

            app(AddComment::class)->handle($issue, [
                'body' => $this->doc('We are looking into this now'),
                'is_internal' => false,
            ], $staff);
        });

        $this->actingAs($staff)
            ->get($this->workspaceUrl($workspace, '/issues/'.$issue->key))
            ->assertInertia(fn ($page) => $page->has('comments', 2));

        $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, '/issues/'.$issue->key))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('comments', 1)
                ->where('comments.0.is_internal', false))
            // Belt and braces: the internal text must not appear anywhere in the payload.
            ->assertDontSee('Dave broke the migration', false);
    }

    #[Test]
    public function a_clients_brief_and_export_leave_out_internal_notes_and_diagnostics(): void
    {
        [$workspace, $staff, $client, $project, $issue] = $this->scenario();

        app(Tenancy::class)->run($workspace, function () use ($issue, $staff, $project) {
            app(AddComment::class)->handle($issue, ['body' => $this->doc('Dave broke the migration again'), 'is_internal' => true], $staff);
            app(AddComment::class)->handle($issue, ['body' => $this->doc('We are looking into this now'), 'is_internal' => false], $staff);

            \App\Models\Report::factory()->withError('SECRET_STACK_MESSAGE')->create([
                'project_id' => $project->id,
                'issue_id' => $issue->id,
                'console' => [['level' => 'error', 'message' => 'SECRET_CONSOLE_LINE']],
            ]);
        });

        $one = $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, "/issues/{$issue->key}/brief"))
            ->assertOk()
            ->getContent();

        \ob_start();
        $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, '/issues/export?format=md'))
            ->assertOk()
            ->sendContent();
        $bulk = (string) \ob_get_clean();

        foreach ([$one, $bulk] as $text) {
            $this->assertStringContainsString('We are looking into this now', $text);
            $this->assertStringNotContainsString('Dave broke the migration', $text);
            $this->assertStringNotContainsString('SECRET_STACK_MESSAGE', $text);
            $this->assertStringNotContainsString('SECRET_CONSOLE_LINE', $text);
            $this->assertStringNotContainsString("What the reporter's browser saw", $text);
            $this->assertStringNotContainsString($staff->name, $text);
        }
    }

    #[Test]
    public function a_client_cannot_fetch_the_brief_of_an_issue_not_shared_with_them(): void
    {
        [$workspace, , $client, $project] = $this->scenario();

        $hidden = app(Tenancy::class)->run($workspace, fn () => Issue::factory()->create(['project_id' => $project->id]));

        $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, "/issues/{$hidden->key}/brief"))
            ->assertNotFound();
    }

    #[Test]
    public function a_client_cannot_post_an_internal_note(): void
    {
        [$workspace, , $client, , $issue] = $this->scenario();

        $this->actingAs($client)
            ->post($this->workspaceUrl($workspace, '/issues/'.$issue->key.'/comments'), [
                'body' => $this->doc('Sneaking this in'),
                'is_internal' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('comments', 0);
    }

    #[Test]
    public function a_clients_comment_is_public_even_if_the_form_says_otherwise(): void
    {
        [$workspace, , $client, , $issue] = $this->scenario();

        $this->actingAs($client)
            ->post($this->workspaceUrl($workspace, '/issues/'.$issue->key.'/comments'), [
                'body' => $this->doc('Still broken for us'),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('comments', [
            'user_id' => $client->id,
            'is_internal' => false,
        ]);
    }

    #[Test]
    public function an_internal_issue_is_invisible_to_a_client(): void
    {
        [$workspace, , $client, $project] = $this->scenario();

        $internal = app(Tenancy::class)->run(
            $workspace,
            fn () => Issue::factory()->create([
                'project_id' => $project->id,
                'visibility' => IssueVisibility::Internal->value,
            ]),
        );

        $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, '/issues/'.$internal->key))
            ->assertNotFound();

        // And it is absent from the list, not merely hidden in the UI.
        $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, '/issues'))
            ->assertInertia(fn ($page) => $page->has('issues', 1));
    }

    #[Test]
    public function a_client_visible_issue_in_another_project_is_still_hidden(): void
    {
        [$workspace, , $client] = $this->scenario();

        // Client-visible, but in a project this client was never granted.
        $other = app(Tenancy::class)->run(
            $workspace,
            fn () => Issue::factory()->clientVisible()->create(),
        );

        $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, '/issues/'.$other->key))
            ->assertNotFound();
    }

    #[Test]
    public function a_client_cannot_change_an_issues_state(): void
    {
        [$workspace, , $client, $project, $issue] = $this->scenario();

        $done = $project->statuses()->where('category', 'done')->first();

        $this->actingAs($client)
            ->patch($this->workspaceUrl($workspace, '/issues/'.$issue->key), [
                'status_id' => $done->id,
            ])
            ->assertForbidden();

        $this->assertSame($issue->status_id, $issue->fresh()->status_id);
    }

    #[Test]
    public function an_issue_a_client_files_stays_visible_to_them(): void
    {
        [$workspace, , $client, $project] = $this->scenario();

        $this->actingAs($client)
            ->post($this->workspaceUrl($workspace, '/issues'), [
                'project_id' => $project->id,
                'title' => 'The export button is broken',
                // Even though the payload asks for internal, which would hide it
                // from the person who just reported it.
                'visibility' => IssueVisibility::Internal->value,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('issues', [
            'title' => 'The export button is broken',
            'visibility' => IssueVisibility::Client->value,
            'reporter_id' => $client->id,
        ]);
    }

    #[Test]
    public function internal_activity_events_are_withheld_from_clients(): void
    {
        // Where their issue has got to is theirs to see; how the team organises the
        // work — priority, who holds it — is not.
        [$workspace, $staff, $client, $project, $issue] = $this->scenario();

        $done = $project->statuses()->where('category', 'done')->first();

        $this->actingAs($staff)->patch(
            $this->workspaceUrl($workspace, '/issues/'.$issue->key),
            ['status_id' => $done->id, 'priority' => $issue->priority->value === 4 ? 1 : 4, 'assignee_id' => $staff->id],
        );

        $staffEvents = collect($this->actingAs($staff)
            ->get($this->workspaceUrl($workspace, '/issues/'.$issue->key))
            ->viewData('page')['props']['events'])->pluck('type');

        $clientEvents = collect($this->actingAs($client)
            ->get($this->workspaceUrl($workspace, '/issues/'.$issue->key))
            ->viewData('page')['props']['events'])->pluck('type');

        $this->assertContains('priority_changed', $staffEvents);
        $this->assertContains('assigned', $staffEvents);

        $this->assertContains('status_changed', $clientEvents);
        $this->assertContains('closed', $clientEvents);
        $this->assertNotContains('priority_changed', $clientEvents);
        $this->assertNotContains('assigned', $clientEvents);
    }

    #[Test]
    public function a_clients_daily_email_carries_no_internal_text(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        [$workspace, $staff, $client, , $issue] = $this->scenario();
        $client->forceFill(['notification_settings' => ['email_frequency' => 'daily']])->save();

        app(Tenancy::class)->run($workspace, function () use ($issue, $staff, $client) {
            $issue->watch($client, \App\Enums\WatchReason::Manual);

            app(AddComment::class)->handle($issue, [
                'body' => $this->doc('Dave broke the migration again'),
                'is_internal' => true,
            ], $staff);
            app(AddComment::class)->handle($issue, [
                'body' => $this->doc('We are looking into this now'),
                'is_internal' => false,
            ], $staff);
        });

        $this->artisan('notifications:daily', ['--now' => true])->assertSuccessful();

        \Illuminate\Support\Facades\Notification::assertSentTo($client, \App\Notifications\DailyDigest::class,
            function (\App\Notifications\DailyDigest $digest) use ($client) {
                $body = (string) $digest->toMail($client)->render();

                $this->assertStringNotContainsString('Dave broke the migration', $body);
                $this->assertStringNotContainsString('Dave', json_encode($digest->sections, JSON_PARTIAL_OUTPUT_ON_ERROR));

                return true;
            });
    }

    #[Test]
    public function an_issue_withdrawn_from_a_client_overnight_is_left_out_of_their_daily_email(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        [$workspace, $staff, $client, , $issue] = $this->scenario();
        $client->forceFill(['notification_settings' => ['email_frequency' => 'daily']])->save();

        app(Tenancy::class)->run($workspace, function () use ($issue, $staff, $client) {
            $issue->watch($client, \App\Enums\WatchReason::Manual);
            app(AddComment::class)->handle($issue, [
                'body' => $this->doc('A public update'),
                'is_internal' => false,
            ], $staff);

            // Pulled back to the team after the notification was recorded.
            $issue->forceFill(['visibility' => IssueVisibility::Internal->value])->save();
        });

        $this->artisan('notifications:daily', ['--now' => true])->assertSuccessful();

        \Illuminate\Support\Facades\Notification::assertNotSentTo($client, \App\Notifications\DailyDigest::class);
    }

    /** @return array<string, mixed> */
    private function doc(string $text): array
    {
        return [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => $text]],
            ]],
        ];
    }

    #[Test]
    public function a_client_never_receives_the_diagnostics(): void
    {
        // The console and network tables are whatever the client's own application
        // logged about their own users. Staff see it; the client does not.
        [$workspace, $staff, $client, $project, $issue] = $this->scenario();

        app(Tenancy::class)->run($workspace, function () use ($issue, $project) {
            \App\Models\Report::withoutGlobalScopes()->where('id', '>', 0)->delete();

            $report = \App\Models\Report::factory()->create([
                'project_id' => $project->id,
                'issue_id' => $issue->id,
            ]);

            $report->forceFill([
                'console' => [['level' => 'error', 'message' => 'Dave broke it again']],
                'network' => [['method' => 'POST', 'url' => 'https://acme.test/pay', 'status' => 500]],
                'environment' => ['url' => 'https://acme.test/checkout', 'user_agent' => 'Firefox'],
            ])->save();
        });

        $this->actingAs($staff)
            ->get($this->workspaceUrl($workspace, "/issues/{$issue->key}"))
            ->assertInertia(fn ($page) => $page->where(
                'diagnostics.console.0.message',
                'Dave broke it again',
            ));

        $this->actingAs($client)
            ->get($this->workspaceUrl($workspace, "/issues/{$issue->key}"))
            ->assertInertia(fn ($page) => $page->where('diagnostics', null));
    }
}
