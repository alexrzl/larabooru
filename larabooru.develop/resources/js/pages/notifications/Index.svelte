<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { dateTimeAttr, formatDateTime } from '@/lib/datetime';
    import { t } from '@/stores/locale';

    /**
     * Форма строки повторяет shared-prop `notifications` (см.
     * `HandleInertiaRequests`): тип уведомления лежит внутри `data.type`.
     */
    type NotificationRow = {
        id: string;
        data: {
            type?: string;
            author?: { handle: string | null; name: string | null };
            excerpt?: string;
            url?: string;
        };
        read_at: string | null;
        created_at: string | null;
    };

    /** Props — `notifications/Index` (docs/props-contract.md; волна 7, 2026-12-01). */
    interface Props {
        notifications: {
            data: NotificationRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        filters: { filter: 'all' | 'unread' };
        unread: number;
    }

    let { notifications, filters, unread }: Props = $props();

    function markRead(item: NotificationRow): void {
        router.post(
            `/notifications/${item.id}/read`,
            {},
            { preserveScroll: true, preserveState: true },
        );
    }

    function markAllRead(): void {
        router.post(
            '/notifications/read-all',
            {},
            { preserveScroll: true, preserveState: true },
        );
    }
</script>

<AppHead title={$t('common.notifications')} />

<div class="flex flex-col gap-4" data-page="notifications-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.notifications')}
            <span class="text-muted-foreground text-sm font-normal">
                {notifications.meta.total}
            </span>
        </h1>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Фильтр — обычные ссылки: отбор живёт в query, пагинация его
                 сохраняет (`withQueryString` на сервере). -->
            <Button
                variant={filters.filter === 'all' ? 'default' : 'outline'}
                size="sm"
                asChild
            >
                {#snippet children(props)}
                    <Link
                        href="/notifications"
                        {...props}
                        data-test="notifications-filter-all"
                    >
                        {$t('common.notifications_filter_all')}
                    </Link>
                {/snippet}
            </Button>
            <Button
                variant={filters.filter === 'unread' ? 'default' : 'outline'}
                size="sm"
                asChild
            >
                {#snippet children(props)}
                    <Link
                        href="/notifications?filter=unread"
                        {...props}
                        data-test="notifications-filter-unread"
                    >
                        {$t('common.notifications_filter_unread')}
                    </Link>
                {/snippet}
            </Button>

            {#if unread > 0}
                <Button
                    variant="outline"
                    size="sm"
                    data-test="notifications-page-read-all"
                    onclick={markAllRead}
                >
                    {$t('common.notifications_read_all')}
                </Button>
            {/if}
        </div>
    </header>

    {#if notifications.data.length === 0}
        <p
            class="text-muted-foreground text-sm"
            data-test="notifications-empty"
        >
            {$t('common.notifications_empty')}
        </p>
    {:else}
        <ul class="grid gap-2">
            {#each notifications.data as item (item.id)}
                <li
                    class="rounded-lg border p-3"
                    data-test="notifications-item"
                    data-notification-id={item.id}
                    data-unread={item.read_at === null ? 'true' : undefined}
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0 flex-1">
                            <p
                                class="flex flex-wrap items-center gap-1.5 text-sm"
                            >
                                <span class="font-medium">
                                    {item.data.author?.name ?? '—'}
                                </span>
                                {#if item.data.type === 'forum_reply'}
                                    <span class="text-muted-foreground">
                                        {$t('common.notification_forum_reply')}
                                    </span>
                                {:else if item.data.type === 'comment_reply'}
                                    <span class="text-muted-foreground">
                                        {$t(
                                            'common.notification_comment_reply',
                                        )}
                                    </span>
                                {/if}
                                {#if item.read_at === null}
                                    <span
                                        class="bg-primary inline-block size-2 shrink-0 rounded-full"
                                        data-test="notification-unread-dot"
                                    >
                                        <span class="sr-only">
                                            {$t(
                                                'common.notifications_filter_unread',
                                            )}
                                        </span>
                                    </span>
                                {/if}
                            </p>
                            <Link
                                href={item.data.url ?? '/posts'}
                                class="text-muted-foreground hover:text-foreground line-clamp-2 text-sm break-words"
                            >
                                {item.data.excerpt ?? ''}
                            </Link>
                        </div>

                        <div
                            class="flex shrink-0 flex-col items-end gap-1 sm:flex-row sm:items-center"
                        >
                            <time
                                class="text-muted-foreground text-xs"
                                datetime={dateTimeAttr(item.created_at)}
                            >
                                {formatDateTime(item.created_at)}
                            </time>
                            {#if item.read_at === null}
                                <Button
                                    size="sm"
                                    variant="outline"
                                    data-test="notification-read"
                                    onclick={() => markRead(item)}
                                >
                                    {$t('common.notifications_mark_read')}
                                </Button>
                            {/if}
                        </div>
                    </div>
                </li>
            {/each}
        </ul>
    {/if}

    <PaginationLinks links={notifications.links} />
</div>
