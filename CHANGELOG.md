# Changelog

Notable changes, in the words of somebody explaining them to you rather than a list of
commit subjects. The commit log has the detail; this has the reasons.

## Unreleased

**There are no tagged releases yet.** The hosted service at buggie.eu went up on
19 September 2026 and `main` has been moving quickly since. If you are self-hosting
today you are running `main`, which is honest rather than ideal — see
[Versioning](#versioning) for what changes that.

### Added

- **Updating without Docker.** `deploy/update-baremetal.sh` updates an install that runs
  on the host (PHP-FPM, supervisor, cron): backup, maintenance mode, code, Composer,
  assets, migrations, caches, worker restart and PHP-FPM reload, in that order, as the
  checkout's owner. It stays in maintenance mode if a step fails. See "Without Docker"
  under Upgrading in `docs/SELF_HOSTING.md`.
- **Audit log** (Settings → Audit log, owners and admins). Every create, change and
  delete on projects, issues, comments, labels, statuses, webhooks, keys and the rest is
  recorded with who did it and what it was before and after, plus sign-ins, membership
  changes, API token use and CSV exports. Append-only: the model refuses to update or
  delete a row. Comment text and secrets are never copied in.
- **Triage emails.** Each project has a "Triage emails" list in its settings; those
  people are emailed when a report arrives that nothing could group. Nobody named means
  the workspace's owners and admins. Repeats of a report already waiting send nothing.
- **Project categories**, defined by an admin on the Projects page (Design, Development,
  Consultancy…) with a colour each. They colour the dashboard cards, with a legend that
  doubles as a filter.
- **Assignments** screen: every member against every project in open issues, each number
  a link to exactly those issues, where bulk edit reassigns. The issue list gained
  "Select all".
- **Feature switches.** An admin can turn off Timeline, Time tracking and Workload; the
  links disappear and the pages answer 404. Nothing recorded is deleted.
- **Label editing is admin-only** by default; an admin can delegate it to members.
- **Query language:** `created:`, `closed:` (dates or `from..to`) and `status:"Name"`.
  Insights figures now link to the list they count.
- **Triage accept form:** type, assignee (the project's default) and priority (Medium)
  are chosen before accepting, and the reported date shows beside "22d ago".
- "Board" is now **Kanban Board**; filter chips and the project selector have a clearer
  hover.
- **Backups for installs without Docker.** `deploy/native/backup.sh` backs up the
  database, uploads and `.env` every 15 minutes to an encrypted restic repository, and
  writes the same status file as `deploy/backup.sh`, so operators get the in-app
  warning when backups fail. `deploy/native/restore.sh` lists the backups, loads one
  into a scratch database to compare with the live data, and restores it after
  saving the current state. Setup, including an S3 bucket the server cannot destroy,
  is in `deploy/native/README.md`.
- **buggie.eu runs this repository, and nothing else.** The private repository the
  hosted service used to deploy from is retired; its one addition, the read-only
  operator console at `/operator`, is now here behind the `hosted` middleware and the
  `operate` gate. A self-hosted install answers 404 there, to guests as well:
  hosted-only routes now 404 before sign-in is asked for, so they no longer redirect a
  stranger to the login page. The deploy scripts and runbook clone the public
  repository over HTTPS, with no deploy key.
- **Releases publish an image.** Tagging `vX.Y.Z` runs the full suite, then publishes
  `ghcr.io/bpowerie25/buggie` for amd64 and arm64 and creates a GitHub release. The
  self-host compose file runs that image (`BUGGIE_VERSION` pins one), so upgrading is
  `docker compose pull` rather than a build on your server. `build` still works.
- **Honest install instructions for the SDKs.** None is published yet, and the docs had
  said otherwise. Each README now says how to use it from a checkout: `npm pack` for
  the widget loader, `includeBuild` for Android, a local package for iOS.
- **Issue forms, a code of conduct and Dependabot** for the repository.
- **Unsubscribing.** Every notification email has an unsubscribe link and the
  one-click `List-Unsubscribe` headers Gmail and Yahoo expect. The page it opens can
  stop one issue or all email, and changes nothing until you choose. Notification
  settings gain an **Email me** switch; with it off the in-app list still fills.
- **Failed payments are handled.** The owner is emailed at every declined attempt and
  staff see a banner. The plan is kept for 14 days from the first decline
  (`BUGGIE_PAST_DUE_GRACE_DAYS`) instead of being dropped at once, and a successful
  payment clears it. Stripe's webhook needs `invoice.payment_failed` added; see
  `docs/DEPLOYMENT.md`.
- **"Your password was changed" email**, sent whenever the password changes by any
  route, with a link to reset it.
- **Files emailed in are attached** to the new issue, or to the comment for a reply,
  under the same rules as an upload. Refused files are named in the text.
- **@mentions.** Type `@` in a comment or description to pick a colleague — or, in a
  public comment, a client the issue is shared with. They become a watcher and are
  notified. The server decides who may be mentioned and what the mention says, and a
  client reads the team as the workspace unless it shows staff names.
- **Reports link to Sentry.** When the reporter's page runs Sentry, the widget sends
  the ids of the last Sentry error, the current trace and the session replay. Set the
  project's Sentry organisation in project settings and the diagnostics card links to
  each; the trace is the way to the exception on your server. Bundled Sentry needs
  `buggie.setSentry(Sentry)` (or the npm package's `sentry` option); from the CDN it
  is found automatically. The widget also tags Sentry's scope with the report's
  reference. No credentials are stored and Buggie's servers never contact Sentry.
- **The widget records files that failed to load.** A script, stylesheet, image,
  video or frame that 404s or is blocked now appears in the report's console, e.g.
  "Failed to load script: https://…/app.js". These errors don't reach page scripts
  the usual way, so the widget listens for them directly. Addresses have secrets
  stripped, like every URL the widget sends.
- **Importing is its own page, for all staff.** It moved out of project settings, and
  **Import issues** is now linked from the project page and next to Export on the
  issue list. Any member of staff can import, not only admins; clients still can't.
- **Imports can update.** Rows whose Key is an existing issue (`WEB-12`), or an
  earlier import's key, can update that issue instead of being skipped. You choose on
  the preview, which shows what each matching row would change. Only filled-in cells
  count, and changes appear in the issue's activity. Buggie's own CSV export imports
  straight back, so a filtered list can be exported, edited and re-imported.
- **More columns in and out.**
  - The template and importer read Start, Due, Estimate (hours), Phase (a new name
    creates the phase) and Parent (an issue key, or another row in the same file).
  - Dates written `14/10/2026` are read day first.
  - The CSV export adds start_on, phase and parent.

- **Holidays and leave on Workload.**
  - A *Time off* panel: staff book their own leave, and admins book anybody's and add
    public holidays.
  - Days off reduce that week's hours ("3d off"), and work is spread only over the days
    its assignee is in.
  - Half days: *Morning only* or *Afternoon only* on a single date count as half a day,
    in both the hours and the share of work. A morning and an afternoon make a whole day. Work that falls entirely on days off moves to their next working
    day.
- **A list of disciplines.** Managed under *Disciplines* on the Members screen: add,
  rename (which renames it for everyone who has it), reorder, or remove. Each member's
  discipline is now chosen from the list, and Workload groups people in its order.
- **Workload.** A staff-only screen: each person's remaining estimates, week by week,
  across every project or filtered to one.
  - Work is spread over its working days, and late open work counts from today.
  - Cells are coloured against the weekly hours set on Members, where each member of
    staff now also has a discipline to group by.
  - Open work with no estimate or no dates is counted beside each person, with links to
    the new `no:estimate` and `no:dates` filters. Planned work with nobody on it has its
    own row.
  - Below the grid, estimates are compared with what finished work actually took, and
    logged hours with hours available.
- **Blocker reporting.**
  - Three new filters: `is:blocked`, `is:blocking` and `is:delaying`. A blocker is
    *delaying* when the work waiting on it can't start when planned. An open blocker
    past its date counts as ending today at the earliest.
  - List rows and board cards show "Blocked by KD-12", in red with the days lost
    when it's late, and "Delaying 3 · 5 days" on the blocker itself.
  - Insights gains a **Blockers** panel: open blockers ranked by the delay they're
    causing, then by how much work waits on them, including down a chain.
  - Insights also gains **Delays caused**: work the timeline pushed later because its
    blocker moved, and by how many days.
  - A client is only ever told about blockers they could open themselves.
- **A phases-only timeline for clients.** *Timeline for clients* in project settings
  is now Off, Phases only, or Issues they can open (what "on" used to mean, and what
  it still means for projects already switched on). With phases only, a client sees
  each phase with its dates and a percentage done, worked out from all its issues,
  internal ones included. The payload has no keys, titles, people or counts, so you
  can plan in detail internally and share only the shape of the job.
- **Subtasks from the issue page.** Subtasks existed, and the timeline drew them, but
  the only way to make one was the API. The sidebar now has *New subtask*: type a
  title and press Enter, and it's created under the issue, ready for the next one. It
  also has *Add existing…* and *Make this a subtask of…*, which use the issue picker,
  and an × to detach one. Subtasks stay one level deep and in the parent's project,
  and the reason is shown when a choice breaks that.
- **Pick an issue by what it's about.** Linking issues, marking a duplicate and
  merging a report in the inbox now open a search box instead of asking for a key. It
  suggests recent open work from the same project before anything is typed, then
  matches partial words of the title in any order, or the start of a key. Staff only.
- **Swimlanes and colours on the timeline.** Group rows by phase, project, person or
  status (or not at all), each group with a header you can fold away. Colour bars by
  status or by person instead of open/closed/late; late work keeps a red outline.
  Each row shows the initials of whoever has it. Clients can group by phase or not at
  all, and never see colours or initials, which would name the team to them.
- **Dependencies on the timeline.** Every "blocks" link between two issues on the chart
  is drawn as a line, with late ones still in red; a checkbox limits it to the late ones.
  Staff drag the dot after a bar onto another issue to make it block that one, and click
  a line to remove it. With *move the work waiting on it too* ticked, moving a bar later
  pushes the chain behind it later, only as far as each issue must move. Nothing moves
  earlier by itself, and closed work stays put.
- **No loops of blockers.** Making A block B when B already waits on A, directly or
  through other issues, is refused, on the timeline and on the issue page.
- **Phases.** A project can be split into stages, such as Discovery, Design, Build and
  Launch, in project settings. Put an issue in one from its sidebar, or filter with
  `phase:Design` and `no:phase`. The timeline groups issues under each phase in the
  order the job runs. A phase header spans its work, shows how much of it is done, and
  folds away. The *Client website build* template comes with five phases, and copying a
  project's setup copies its phases.
- **Filters kept when a chip is edited.** The browser's copy of the query language
  didn't know `version:`, `field:` or `parent:`, so clicking a filter chip quietly dropped
  them from the query. A test now keeps the two lists the same.
- **A timeline for clients**, per project and off by default: *Show the timeline to
  clients* in project settings gives clients who hold the project a read-only view of it,
  with only the issues they can already open, no estimates, and no blockers they cannot
  see.
- **Drag on the timeline.** Move a bar, stretch either end, move a one-date diamond, or
  drag an undated issue onto a day; arrow keys do the same for a focused bar. A drag
  made on top of somebody else's change to the same issue is refused and says who, rather
  than overwriting them. Date changes, from the timeline or the issue, now appear in its
  activity for staff.
- **Mark as duplicate.** Closes an issue as not done, says why in its thread, and moves
  its reporter and watchers onto the original, so whoever raised it keeps hearing about
  the fix. A "duplicates" link existed before, but left the duplicate open and its
  reporter waiting on an issue nobody would work.
- **Buggie works on a phone.** Below desktop width the sidebar is a slide-out menu,
  and the board shows one near-full-width column at a time with a strip of column
  names to jump between. On a touch screen, swiping scrolls and press-and-hold picks a
  card up, instead of every swipe dragging whichever card it started on.
- **A board you can work on.** Every status is a column whether or not it has cards,
  so there is always somewhere to drop the first one; *Add card* at the foot of a
  column creates an issue straight into that status; cards finished in the last two
  weeks stay in their column instead of vanishing under `is:open`; and a pinned card
  stays on the board whatever the filter says (within its project, and never past what
  the viewer may see). The board has its own entry in the sidebar, and a card's key
  now opens the issue — it was meant to, and was a hidden link.
- **A spreadsheet template for importing.** Project settings → Import has a *Download a
  template* link: a CSV with exactly the columns the importer reads, example rows in the
  project's own status names, and the accepted values listed beside it. The example rows
  are skipped on import, so an untouched template creates nothing.
- **Reporter identity on widget reports**: anonymous, unverified email, identified (via
  `identify()`), or verified, where your server signs `id:email` with the key's secret.
  A verified report from a client on the project is linked to them on acceptance, so
  they can see it; unverified addresses grant nothing unless the workspace trusts them,
  and staff can link by hand. Keys can require a verified identity. The key's `mode`,
  which existed and did nothing, is now this setting.
- **Reply & await client.** Whose turn it is lives in the status, not the assignee.
  The reply goes out in public, the clients who can see the issue are told, and the
  issue moves to the project's awaiting-client status. The client's answer — in the
  app, by email or through the portal — moves it back, tells the assignee, and puts a
  *Client replied* badge on lists and Triage until somebody on the team looks. Projects
  can remind the client once, and close after a longer wait, both off by default.
- **Who wrote what, and who can read it, on every comment**: a Staff or Client badge, an
  Internal or Visible-to-client badge with the real audience on hover, and coloured
  borders. The composer is now an explicit Comment / Internal note switch with a line
  saying exactly who will see the message.
- **Choosing which clients see an issue.** Visibility is now *Internal only*,
  *Default* (client managers, the reporter and watchers), *All clients on this
  project*, or *Specific clients* (the default plus people you name). Named sharing is
  stored separately from watching, so un-watching never takes access away. The badge
  says who can actually see the issue — "Visible to: Jane, Mia", "All Kennco clients" —
  and only staff are shown it; a client sees "Shared with you". The rule lives in one
  scope that the list, the issue page, search, export, the API and notifications all
  use, and the issue policy now asks that scope rather than repeating it.
- **A client's tier is set per project on the members screen**, saving as it changes,
  and chosen when the client is invited (defaulting to their own issues only). Every
  change is listed under *Recent changes* on the same screen.
- **An issue's type can be changed from its sidebar**, like status and priority, and
  the activity feed says what it changed from and to. Staff only; a client sees it.
- **Client issues start in "New" and appear in Triage.** An issue a client filed used
  to start in the project's default status — the team's ready queue, "Scoped" on the
  client website template — as though somebody had already looked at it. Every
  project now has a **New** status, added at the top of existing workflows on upgrade,
  and the Triage screen lists client issues waiting in it. Staff issues are unchanged.
- **A registration mode**: open, by invitation, or by invitation and on request, set
  under Settings → Instance or with `BUGGIE_REGISTRATION`. In `request` mode a
  workspace's sign-in page offers *Request access*; its owners and admins are emailed
  and decide, approving sends the ordinary invitation, and operators see every request
  as the fallback. See the security entry below for why this exists.
- **`buggie:operator`**, to promote, create, revoke or list operators from the command
  line, and **`buggie:audit-signups`**, which lists accounts in no workspace and
  workspaces no operator owns. The audit reports and never deletes.
- **An in-app notification list.** Notifications existed only as email, and mail is
  unconfigured on a great many installs, so in practice they existed nowhere: the
  activity was recorded, the digest was assembled, and it went to a mail server that
  was not there. There is now a list of what has happened to you, an unread count in
  the sidebar, and a mark-all-read. What it shows is decided against the issue policy
  when you read it, not when the row was written, so losing a workspace, a project
  grant or a client-visible flag takes the notifications with it.
- **A board that can be ordered.** Cards drag into the order you mean rather than
  sitting in priority order, and a status can carry a work-in-progress limit. The
  limit is shown and counted but never enforced: a limit that refuses the drop turns a
  prompt to finish something into an obstacle to be routed around.
- **Custom fields**, per project, with their own filter syntax (`field:key=value`).
  Internal unless you say otherwise, and an internal field cannot be filtered on by a
  client — filtering leaks a value as surely as printing it.
- **Time tracking.** Hours against an issue, estimates beside them, totals per client
  and per person. Stored as whole minutes; exported as both minutes and hours, because
  twenty minutes is 0.333… hours and a column of those does not add up.
- **Insights.** Opened against closed, backlog over time, median time to close.
- **Due-date chasing.** Reminders on a ladder before and after the date, settling to
  weekly, so three weeks overdue is six messages rather than twenty-one.
- **Two-factor authentication**, TOTP with recovery codes, on every plan and in the
  self-hosted build.
- **Slack and Teams** notifications, with issue descriptions and comment text
  deliberately never sent to either.
- **White-labelling** the reporter portal and panel, per project.
- **Importing** from Jira, MantisBT or a CSV, with a preview before anything is
  created.
- **Subtasks.** An issue can be part of another one, exactly one level deep, filtered
  with `parent:` and `no:parent`. Deleting a parent never takes its children with it.
- **Deleted issues can be recovered.** Issues have been soft-deleted from the
  beginning and nothing ever read them again — no screen, no route, no `withTrashed`
  anywhere — so a delete looked careful and behaved permanently.
- **A security policy** ([`SECURITY.md`](SECURITY.md)) and this file.

### Changed

- **A self-hosted install no longer shows Buggie's marketing page.** A signed-out
  visitor to the root is sent to sign in, and every page carries
  `X-Robots-Tag: noindex, nofollow`, so your install is not in search results as a
  copy of buggie.eu. The hosted service is unchanged.
- **Only staff can be assigned an issue.** A client could be made the assignee as a way
  of asking them a question, which made the agency's work say it belonged to the
  client — "Matrix assigned this to Brian Power". Every way in now refuses a client:
  the sidebar, the list, bulk edit, the API, triage, import and a project's default
  assignee. `buggie:client-assignees` lists any issue already assigned to a client and
  changes nothing. Reply & await client replaces the old way of asking.
- **Clients now see status changes** in their thread, alongside the issue being created
  and the conversation. Assignment, priority, visibility, audience, time and estimates
  stay out of their payload entirely, and they see the team as the workspace's name
  unless the workspace chooses to show its staff.

### Fixed

- **Screenshots on sites using modern CSS colours.** html2canvas 1.4.1 throws on the
  first `oklab()`, `oklch()` or `lab()` it meets, so on Tailwind 4 and current
  WordPress themes the reporter said "Screenshot unavailable" every time. The widget
  now loads html2canvas-pro 1.6.7, a maintained fork with the same API, from your own
  domain first and jsDelivr second (pinned by hash), instead of cdnjs.
- **Deleting a workspace cancels its subscription.** It used to leave the Stripe
  subscription renewing. If Stripe cannot confirm the cancellation, nothing is deleted.
- **Spaces around formatting survive saving.** Text straight after bold, a link, code
  or a mention lost its leading space ("**bold** text" became "boldtext"), because
  every string in the request was trimmed, including fragments of rich text.
- **Editing a comment (`PATCH /comments/{id}`) no longer fails** with a server error.
  There is still no button for it on the issue page.
- **CSV export broke off on projects with custom fields.** An issue that left a field
  empty, which is most of them, raised an error partway through the file. Only
  projects with custom fields were affected, such as ones made from the *Client
  website build* template.

- **CSV export columns were misaligned.** The header listed `estimate` and
  `time_spent`, but rows never filled them in, so `url` and every custom field sat two
  columns to the left of their headings. Both now have values. A client's export
  leaves them, and parent keys, blank.

- **A client could open a project and see how the team works.** The project page showed
  every status in the workflow with its work-in-progress limit, the project's total issue
  count, and a per-release count that included internal issues. The Projects screens are
  now the team's alone — a client opening a project gets their issues in it — and the
  status list is no longer sent to a client's issue list, board or issue page.
- **Backups were never reported, including a failed one.** `deploy/backup.sh` wrote
  its status file to `storage/app`, and the application reads it from `storage/app/private`,
  the root of its local disk. Operators were told no backup had ever run, every night
  one did, and would have been told the same on the night one failed.
- **Marking up a screenshot on a scrolled page drew the box far from the pointer** —
  above it by exactly as far as the page was scrolled, so on a long page often off the
  image altogether. html2canvas leaves a translation by the scroll position set on the
  canvas it returns; the widget now works on a clean copy of the image.
- **The screenshot is of what the reporter is looking at.** On a scrolled page it could
  be of a different part of the page altogether — further off the further down — and
  text in it looked wrong. The capture copied the widget's own stylesheet into its copy
  of the page, which resized every padded or bordered element on it. The widget is now
  left out of the copy entirely. *Mark up* also floats over the screenshot and stays in
  view however the report form is scrolled.
- A client on "own issues only" did not see issues they had reported through the widget
  with their own address, because the link to their account was only made when a
  report was accepted, and only for a trusted identity. Turning on *Trust unverified
  emails* now links the widget issues already accepted as well, and
  `buggie:link-widget-reporters` does the same from the command line, with a dry run.
- Marking up a screenshot was hard to aim. The capture carried its own inline size,
  which beat the widget's styles: the preview in the panel showed a zoomed-in crop of
  one corner, and the full-screen editor squashed the image to fit, so a box never
  seemed to land where it was drawn. The image now keeps its shape in both, the editor's
  tools sit at the top right of the screen where they are always visible, and on a
  touch screen a drag draws instead of scrolling the page.
- The widget key settings card called its routes with the numeric id while the routes
  bind by public key, so every toggle, the allowed origins and the revoke button failed
  with a 404 while looking saved. A failed save now says so on the card.
- A client's copy of an issue included the full watcher list, which could name other
  clients, and the titles of related, parent and child issues they could not open.
- A client filing an issue could set its starting status by adding `status_id` to the
  request — straight into "Done" — although the form never offered one. And any
  issue could be created in a status belonging to another project of the workspace.
- The board rendered empty columns when grouped by anything other than status, and
  drops were silently inert. It resolved every drop to a status by name regardless of
  the grouping.
- Client invitations were created but never consumed, so an invited client landed on
  "create a workspace" instead of the workspace they were invited to.
- The API skipped the client-visibility rule the UI applied. The rule now lives in the
  action, so every entry point gets it.
- Non-euro subscribers were not recognised on webhook, because the plan lookup searched
  only the default currency. They would have paid and received nothing.
- **Deleting a project broke the issue list for the whole workspace.** Projects
  soft-delete, and the `cascadeOnDelete` on `issues.project_id` only fires on a real
  DELETE — so the issues stayed in every list belonging to a project that no longer
  resolved, and the list threw on the first one it rendered. One click, no way back,
  because projects have no restore path either. Issues of a deleted project are now
  hidden rather than destroyed, so restoring the project would bring them back.
- Settings → Billing returned a 500 for every owner. Nothing covered the successful
  load; the two tests touching the route asserted a 403 and a 404.
- Prices showed without a period or a VAT note whenever Stripe was unconfigured,
  because "what this costs" and "can you buy it right now" were the same flag.

### Removed

- `issues.severity`. The idea was sound — severity is how bad a thing is, priority is
  when it gets fixed — but it was never built beyond the column. Nothing wrote it,
  nothing read it, and the CSV importer maps a Mantis "severity" column onto
  *priority* instead, so not one row in any install had a value in it. A column that
  exists only in the schema misleads whoever reads the model next.

### Security

- **Email addresses are verified.** New accounts get a confirmation link, sent from the
  queue so mail trouble can't break sign-up. A confirmed address is required to create
  a workspace on the hosted service (`BUGGIE_REQUIRE_VERIFIED_EMAIL`, on when hosted),
  and to be an operator through `BUGGIE_OPERATORS`. Accepting an invitation confirms
  the address. Existing accounts count as confirmed.
- **Changing a password signs out every other session.**
- **Two-factor lockout:** after twenty wrong codes in a day, the challenge stops for a
  day. The five-a-minute limit stays.
- **Webhooks and chat messages connect to the address that was checked,** so a DNS
  answer changed in between can't point them at an internal service. IPv6 forms of
  internal addresses (NAT64, 6to4, IPv4-mapped, unique-local) are refused too.
- **Widget reports:**
  - capped at 256KB;
  - only the fields the widget sends are kept, each bounded in size;
  - page addresses that aren't http(s) are dropped.
- **Inbound email:** each signed delivery is accepted once.
- **Clients can no longer use filters to learn about work they can't see.**
  - `parent:` and `no:parent` treat an internal parent as no parent.
  - `no:estimate` is staff-only.
  - `assignee:` matches only this workspace's members.
- **Marking a duplicate** only moves watchers who can already open the original. The
  comment names the original only when nobody is left out, and the team is told who
  wasn't added.
- **A portal reply no longer makes an internal issue client-visible.** The portal
  data carries the status category but not the team's status name, and shows staff
  as the workspace.
- **Staff are named as the workspace to clients** in digest emails, the notification
  list, the CSV export and the timeline's "No dates" list.
- **Nothing else sent to clients about the workspace:** no trial date, no unreleased
  version names.
- **Small restrictions:**
  - clients' saved views stay private;
  - a client's API token is refused;
  - project settings pages answer clients with 404, not 403;
  - the export's header lists only fields from projects the client holds.
- **Security headers on every page:** HSTS over HTTPS, a content security policy that
  bars framing, `<base>` and plugins, `nosniff`, and a referrer policy.
- **The widget's screenshot library** loads with an integrity hash.
- **More CSV columns are protected against spreadsheet formulas.**
- **Backups** are readable only by the account that makes them.
- **The self-host example** marks the session cookie HTTPS-only.
- **The production example and runbook** use the right name for the email-in signing
  key.

- **Removing a member reached into other workspaces.** It deleted the person's
  project grants on the whole install, and accepted any user id. Editing a client's
  projects did the same through `sync()`. Both now touch only this workspace's grants,
  and removal needs the person to be a member here.
- **Invitation links could be used by anyone who saw them.** The Members screen
  showed every pending link, admin and owner invitations included, to all staff, and
  accepting never checked the address. Links now go only to those who can invite. An
  invitation, and invite-only sign-up, work only for the address it was sent to.
- **Clients could file issues into projects they don't hold,** on the web and through
  the API, and learn those projects' keys. The New issue page could show them another
  customer's project. Both now use only the projects a person can see. A client's
  parent key is refused in the same words whether or not the key exists.
- **Digest emails could reach people who can't open the issue.** This covered
  mentions in internal notes, internal issues a client once watched, and access removed
  during the digest delay. Every notification now checks the recipient can open the
  issue when it's recorded, and again when the digest is sent.
- **Email-in trusted the sender's `From:` header.** Replies now go to an address
  signed for one issue and one recipient, and are posted as that person. Old reply
  addresses stop working. Emailed new issues are no longer attributed from the header:
  they arrive internal and unassigned for triage.
- **Sign-in is rate limited:** five wrong passwords a minute per address and IP
  address, twenty per IP address.
- **Files on internal comments** can no longer be downloaded by clients.

- **Self-hosted installs no longer let strangers sign up.** Until now anybody could
  register on a self-hosted install and create workspaces of their own — storage,
  outbound mail and a subdomain of somebody else's domain to put content on. It was
  not a leak between workspaces, which are membership-gated, but it was an open door
  on a server whose owner never meant to run a public service. A self-hosted install
  is now invitation-only by default, and one upgraded without having chosen a mode
  becomes invitation-only too. Only operators create workspaces, enforced on the
  route, the form and the action rather than by hiding a button. Nobody already in a
  workspace loses anything, invitations already sent still work, and the hosted
  service stays open. After upgrading, run `buggie:audit-signups` to see what was set
  up while the door was open; to reopen it deliberately, choose *Open* on
  Settings → Instance or set `BUGGIE_REGISTRATION=open`.
- **Operators are stored, not inferred.** With nobody named in `BUGGIE_OPERATORS`, a
  self-hosted install treated the lowest user id as its operator on every check, so
  deleting that account silently handed the install to whoever came next. The upgrade
  marks the same person the old rule chose, and from then on it is a recorded fact.
- **The first registration on an empty install is race-safe.** Exactly one wins, and
  the exception is never offered again, even after every account is deleted.
- Webhook and chat URLs are checked against private address ranges when saved **and
  again at send time**, because a name that resolved somewhere public yesterday can
  resolve somewhere else today.
- Chat integrations no longer announce internal issues to a channel that has not been
  marked as the team's own.
- The production server's address was removed from the deployment runbook, where it sat
  beside the SSH user, the paths and the deploy procedure.

## Versioning

Releases will be tagged `MAJOR.MINOR.PATCH` once self-hosting is something this project
promises rather than something it permits. The first tag is `0.1.0` and the trigger for
it is an upgrade path worth relying on: migrations that have been run forward from the
previous tag on a database with real data in it.

Until then, **`main` is the only thing to run**, and it can move under you.

A change is **breaking** — and so a major version — if it changes any of:

- the HTTP API under `/api/v1`,
- the webhook payload shape documented in `docs/help/webhooks.md`,
- the widget snippet's contract with the page it is embedded in,
- or the meaning of an existing database column.

Renaming a thing in the interface is not breaking. Adding a field to a payload is not
breaking. Removing one is.
