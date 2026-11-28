<script lang="ts">
    import { Link, router, usePage } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import DmailModal from '@/components/dmails/DmailModal.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { useAuth } from '@/composables/useAuth';
    import { useEcho } from '@/composables/useEcho';
    import { dmailCount } from '@/stores/notifications';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import { channels } from '@/types/events';

    type ThreadRow = {
        ulid: string;
        subject: string;
        created_at: string | null;
    };

    /** Props — `Dmails/Index` (docs/props-contract.md; добавлена в AI-Фазе 7.10). */
    interface Props {
        threads: {
            data: ThreadRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        /** Непрочитанные по ULID треда. */
        unread: Record<string, number>;
        /** Всего непрочитанных — синхронизирует счётчик уведомлений. */
        unreadTotal: number;
        can: { create: boolean };
    }

    let { threads, unread, unreadTotal, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));

    // Держим глобальный счётчик в актуальном состоянии (бейдж в навигации — батч D).
    // `untrack` — синхронизируем стор с текущим значением props, а не подписываемся.
    dmailCount.set(untrack(() => unreadTotal));

    // Real-time «Входящие» (Dev-Фаза 11): `DmailReceived` вещается в приватный
    // `user.{id}` (ADR-0021), но страница его не слушала — новое письмо
    // появлялось только после перезагрузки. Обновляем только props списка.
    const { user } = useAuth();
    const currentUserId = untrack(() => user()?.id);

    if (currentUserId !== undefined) {
        useEcho(
            'private',
            channels.user(currentUserId),
            'DmailReceived',
            () => {
                router.reload({ only: ['threads', 'unread', 'unreadTotal'] });
            },
        );
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={$t('common.dmails')} />

<div class="flex flex-col gap-4" data-page="dmails-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('dmails.inbox')}
            <span class="text-muted-foreground text-sm font-normal">
                {threads.meta.total}
            </span>
        </h1>

        {#if can.create}
            <Button type="button" onclick={() => openModal('create')}>
                {$t('dmails.new_dmail')}
            </Button>
        {/if}
    </header>

    {#if threads.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <ul class="grid gap-1">
            {#each threads.data as thread (thread.ulid)}
                <li
                    class="flex items-center justify-between gap-2 rounded-lg border p-2 text-sm"
                >
                    <Link
                        href={`/dmails/${thread.ulid}`}
                        class="hover:underline"
                    >
                        {thread.subject}
                    </Link>
                    <span class="flex items-center gap-2">
                        {#if (unread[thread.ulid] ?? 0) > 0}
                            <span
                                class="rounded bg-primary/10 px-1.5 py-0.5 text-xs"
                            >
                                {$t('common.unread')}: {unread[thread.ulid]}
                            </span>
                        {/if}
                        <span class="text-muted-foreground text-xs">
                            {formatDate(thread.created_at)}
                        </span>
                    </span>
                </li>
            {/each}
        </ul>
    {/if}

    <PaginationLinks links={threads.links} />
</div>

{#if modal.name === 'create'}
    <DmailModal />
{/if}
