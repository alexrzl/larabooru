<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import Bell from '@lucide/svelte/icons/bell';
    import UnreadBadge from '@/components/UnreadBadge.svelte';
    import { Button } from '@/components/ui/button';
    import {
        DropdownMenu,
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuLabel,
        DropdownMenuSeparator,
        DropdownMenuTrigger,
    } from '@/components/ui/dropdown-menu';
    import { useEcho } from '@/composables/useEcho';
    import { t } from '@/stores/locale';
    import { channels } from '@/types/events';

    /**
     * Колокольчик уведомлений в шапке.
     *
     * Источник — shared-prop `notifications` (`HandleInertiaRequests`): число
     * непрочитанных + последние 10. Живое обновление — событие
     * `UserNotificationCreated` в приватном канале `user.{id}`: после него
     * перезагружаем только этот prop.
     */
    type NotificationEntry = {
        id: string;
        data: {
            type: string;
            post_ulid: string | null;
            comment_ulid: string | null;
            parent_comment_ulid: string | null;
            author: { handle: string | null; name: string | null };
            excerpt: string;
            url: string;
        };
        read_at: string | null;
        created_at: string | null;
    };

    const notifications = $derived(
        (page.props.notifications ?? { unread: 0, items: [] }) as {
            unread: number;
            items: NotificationEntry[];
        },
    );
    const userId = $derived(Number(page.props.auth?.user?.id ?? 0));

    // Колокольчик рендерится только для авторизованного (см. AppHeader).
    // svelte-ignore state_referenced_locally
    useEcho('private', channels.user(userId), 'UserNotificationCreated', () =>
        router.reload({ only: ['notifications'] }),
    );

    function markAllRead(): void {
        router.post(
            '/notifications/read-all',
            {},
            { preserveScroll: true, preserveState: true },
        );
    }
</script>

<DropdownMenu>
    <!-- `asChild`: без него примитив рендерил свой <button> вокруг <Button>,
         получался невалидный <button><button> (V13). -->
    <DropdownMenuTrigger asChild>
        {#snippet children(props)}
            <Button
                variant="ghost"
                size="icon"
                class="group relative h-11 w-11 cursor-pointer"
                data-test="notifications-bell"
                aria-label={notifications.unread > 0
                    ? $t('common.notifications_unread', {
                          count: notifications.unread,
                      })
                    : $t('common.notifications')}
                {...props}
            >
                <Bell class="size-5 opacity-80 group-hover:opacity-100" />
                <UnreadBadge
                    count={notifications.unread}
                    class="absolute -top-0.5 -right-0.5"
                    testId="notifications-badge"
                />
            </Button>
        {/snippet}
    </DropdownMenuTrigger>

    <DropdownMenuContent
        align="end"
        class="w-80 max-w-[min(20rem,calc(100vw-1rem))]"
    >
        <DropdownMenuLabel class="flex items-center justify-between gap-2">
            <span>{$t('common.notifications')}</span>
            {#if notifications.unread > 0}
                <button
                    type="button"
                    class="text-xs underline-offset-2 hover:underline"
                    data-test="notifications-read-all"
                    onclick={markAllRead}
                >
                    {$t('common.notifications_read_all')}
                </button>
            {/if}
        </DropdownMenuLabel>
        <DropdownMenuSeparator />

        {#if notifications.items.length === 0}
            <p class="text-muted-foreground px-2 py-3 text-sm">
                {$t('common.notifications_empty')}
            </p>
        {:else}
            {#each notifications.items as item (item.id)}
                <DropdownMenuItem asChild>
                    {#snippet children(props)}
                        <Link
                            class={props.class}
                            href={item.data.url}
                            role={props.role}
                            onclick={props.onclick}
                        >
                            <div class="grid gap-0.5">
                                <span class="text-sm">
                                    {item.data.author.name ?? '—'}
                                    {#if item.data.type === 'forum_reply'}
                                        <span class="text-muted-foreground">
                                            {$t(
                                                'common.notification_forum_reply',
                                            )}
                                        </span>
                                    {:else if item.data.type === 'comment_reply'}
                                        <span class="text-muted-foreground">
                                            {$t(
                                                'common.notification_comment_reply',
                                            )}
                                        </span>
                                    {/if}
                                </span>
                                <span
                                    class="text-muted-foreground line-clamp-2 text-xs"
                                >
                                    {item.data.excerpt}
                                </span>
                            </div>
                            {#if item.read_at === null}
                                <span
                                    class="bg-primary ml-auto size-2 shrink-0 rounded-full"
                                ></span>
                            {/if}
                        </Link>
                    {/snippet}
                </DropdownMenuItem>
            {/each}
        {/if}

        <!-- Волна 7: полный список с пагинацией и фильтром «Непрочитанные». -->
        <DropdownMenuSeparator />
        <DropdownMenuItem asChild>
            {#snippet children(props)}
                <Link
                    class={props.class}
                    href="/notifications"
                    role={props.role}
                    onclick={props.onclick}
                    data-test="notifications-all"
                >
                    {$t('common.notifications_all')}
                </Link>
            {/snippet}
        </DropdownMenuItem>
    </DropdownMenuContent>
</DropdownMenu>
