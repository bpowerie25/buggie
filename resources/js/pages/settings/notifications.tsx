import { Button } from '@/components/button';
import { AppLayout } from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

interface Reason {
    value: string;
    label: string;
    description: string;
    enabled: boolean;
}

export default function NotificationPreferences({
    reasons,
    email = true,
    frequency = 'instant',
    timezone = 'UTC',
    timezones = ['UTC'],
}: {
    reasons: Reason[];
    /** Off after an unsubscribe: nothing is emailed, the in-app list still fills. */
    email?: boolean;
    frequency?: 'instant' | 'daily';
    timezone?: string;
    timezones?: string[];
}) {
    const { data, setData, patch, processing } = useForm({
        email,
        frequency,
        timezone,
        reasons: Object.fromEntries(reasons.map((r) => [r.value, r.enabled])) as Record<
            string,
            boolean
        >,
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        patch('/settings/notifications', { preserveScroll: true });
    }

    const silent = Object.values(data.reasons).every((on) => !on);

    return (
        <AppLayout title="Notifications">
            <Head title="Notification preferences" />

            <h2 className="text-xl font-semibold tracking-tight text-ink">
                What you are emailed about
            </h2>
            <p className="mt-1 max-w-2xl text-sm text-ink-muted">
                These are yours, not this workspace's. Changing them here changes them
                everywhere you work.
            </p>

            <form onSubmit={submit} className="mt-6 max-w-2xl">
                <label className="mb-4 flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-raised px-4 py-3">
                    <input
                        type="checkbox"
                        checked={data.email}
                        onChange={(e) => setData('email', e.target.checked)}
                        className="mt-0.5"
                    />
                    <span className="min-w-0">
                        <span className="block text-sm text-ink">Email me</span>
                        <span className="text-xs text-ink-subtle">
                            {data.email
                                ? 'The ticked kinds below are emailed to you, a few minutes after things go quiet.'
                                : 'Nothing is emailed. The ticked kinds below still appear in your Notifications list.'}
                        </span>
                    </span>
                </label>

                {data.email && (
                    <fieldset className="mb-4 rounded-xl border border-border bg-raised px-4 py-3">
                        <legend className="px-1 text-xs font-medium text-ink-subtle">
                            How often
                        </legend>
                        {(
                            [
                                ['instant', 'As it happens', 'One email per issue, a few minutes after things go quiet.'],
                                ['daily', 'Once a day', 'A single email at 8am with everything that happened, grouped by issue.'],
                            ] as const
                        ).map(([value, label, hint]) => (
                            <label key={value} className="flex cursor-pointer items-start gap-3 py-1.5">
                                <input
                                    type="radio"
                                    name="frequency"
                                    checked={data.frequency === value}
                                    onChange={() => setData('frequency', value)}
                                    className="mt-0.5"
                                />
                                <span className="min-w-0">
                                    <span className="block text-sm text-ink">{label}</span>
                                    <span className="text-xs text-ink-subtle">{hint}</span>
                                </span>
                            </label>
                        ))}
                        {data.frequency === 'daily' && (
                            <label className="mt-2 block text-xs text-ink-subtle">
                                Your timezone, so 8am is your 8am
                                <select
                                    value={data.timezone}
                                    onChange={(e) => setData('timezone', e.target.value)}
                                    className="mt-1 block w-full rounded-lg border border-border bg-canvas px-2 py-1.5 text-sm text-ink"
                                >
                                    {timezones.map((tz) => (
                                        <option key={tz} value={tz}>
                                            {tz.replaceAll('_', ' ')}
                                        </option>
                                    ))}
                                </select>
                                {data.timezone === 'UTC' && (
                                    <button
                                        type="button"
                                        className="mt-1 text-accent"
                                        onClick={() =>
                                            setData(
                                                'timezone',
                                                Intl.DateTimeFormat().resolvedOptions().timeZone,
                                            )
                                        }
                                    >
                                        Use this device's timezone
                                    </button>
                                )}
                            </label>
                        )}
                    </fieldset>
                )}

                <ul className="divide-y divide-border rounded-xl border border-border bg-raised">
                    {reasons.map((reason) => (
                        <li key={reason.value}>
                            <label className="flex cursor-pointer items-start gap-3 px-4 py-3">
                                <input
                                    type="checkbox"
                                    checked={data.reasons[reason.value] ?? false}
                                    onChange={(e) =>
                                        setData('reasons', {
                                            ...data.reasons,
                                            [reason.value]: e.target.checked,
                                        })
                                    }
                                    className="mt-0.5"
                                />
                                <span className="min-w-0">
                                    <span className="block text-sm text-ink">{reason.label}</span>
                                    <span className="text-xs text-ink-subtle">
                                        {reason.description}
                                    </span>
                                </span>
                            </label>
                        </li>
                    ))}
                </ul>

                {/*
                    Said plainly rather than prevented. Wanting no email at all is a
                    legitimate choice — but it should be a choice, not something
                    discovered a fortnight later when a client says nobody replied.
                */}
                {silent && (
                    <p className="mt-3 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-600 dark:text-amber-500">
                        Everything is off. You will not be emailed about anything, including
                        issues assigned to you.
                    </p>
                )}

                <Button type="submit" className="mt-4" disabled={processing}>
                    {processing ? 'Saving…' : 'Save'}
                </Button>
            </form>
        </AppLayout>
    );
}
