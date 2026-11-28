<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { UserAvatar } from '@/components/users';
    import { Button } from '@/components/ui/button';
    import { t } from '@/stores/locale';

    /** Props — `Profile/Show` (docs/props-contract.md; добавлена в AI-Фазе 7.2). */
    interface Props {
        user: {
            id: number;
            name: string;
            handle: string;
            email: string;
            avatar: string | null;
            bio: string | null;
            roles: string[];
            created_at: string | null;
        };
        stats: { posts: number; favorites: number; comments: number };
        can: { update: boolean };
    }

    let { user, stats }: Props = $props();
</script>

<AppHead title={$t('common.profile')} />

<div class="flex flex-col gap-5" data-page="profile-show">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <UserAvatar name={user.name} src={user.avatar} size="lg" />
            <div class="grid gap-1">
                <h1 class="text-lg font-semibold">{user.name}</h1>
                <p class="text-muted-foreground font-mono text-sm">
                    @{user.handle}
                </p>
                <p class="text-muted-foreground text-sm">
                    {user.email}
                    {#if user.roles.length > 0}
                        · {$t('common.roles')}: {user.roles.join(', ')}
                    {/if}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" asChild>
                {#snippet children(buttonProps)}
                    <Link href="/profile/edit" {...buttonProps}>
                        {$t('users.profile_edit')}
                    </Link>
                {/snippet}
            </Button>
            <Button variant="outline" size="sm" asChild>
                {#snippet children(buttonProps)}
                    <Link href="/profile/blacklist" {...buttonProps}>
                        {$t('users.profile_blacklist')}
                    </Link>
                {/snippet}
            </Button>
            <Button variant="outline" size="sm" asChild>
                {#snippet children(buttonProps)}
                    <Link href="/profile/subscriptions" {...buttonProps}>
                        {$t('users.profile_subscriptions')}
                    </Link>
                {/snippet}
            </Button>
            <Button variant="outline" size="sm" asChild>
                {#snippet children(buttonProps)}
                    <Link href="/dmails" {...buttonProps}>
                        {$t('common.dmails')}
                    </Link>
                {/snippet}
            </Button>
        </div>
    </header>

    {#if user.bio}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('users.bio')}</h2>
            <p class="max-w-2xl text-sm whitespace-pre-line">{user.bio}</p>
        </section>
    {/if}

    <dl class="grid gap-2 sm:grid-cols-3">
        <div class="rounded-lg border p-3">
            <dt class="text-muted-foreground text-xs">{$t('common.posts')}</dt>
            <dd class="text-lg font-semibold">{stats.posts}</dd>
        </div>
        <div class="rounded-lg border p-3">
            <dt class="text-muted-foreground text-xs">
                {$t('common.favorites')}
            </dt>
            <dd class="text-lg font-semibold">{stats.favorites}</dd>
        </div>
        <div class="rounded-lg border p-3">
            <dt class="text-muted-foreground text-xs">
                {$t('common.comments')}
            </dt>
            <dd class="text-lg font-semibold">{stats.comments}</dd>
        </div>
    </dl>
</div>
