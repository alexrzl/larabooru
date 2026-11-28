<script lang="ts">
    import { Link, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ForumTopicModal from '@/components/forum/ForumTopicModal.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    type TopicRow = {
        ulid: string;
        title: string;
        creator_name: string | null;
        is_sticky: boolean;
        is_locked: boolean;
        response_count: number;
        created_at: string | null;
    };

    /** Props — `Forum/Index` (docs/props-contract.md; добавлена в AI-Фазе 7.7). */
    interface Props {
        topics: {
            data: TopicRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        can: { create: boolean };
    }

    let { topics, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={$t('common.forum')} />

<div class="flex flex-col gap-4" data-page="forum-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.forum')}
            <span class="text-muted-foreground text-sm font-normal">
                {topics.meta.total}
            </span>
        </h1>

        {#if can.create}
            <Button type="button" onclick={() => openModal('create')}>
                {$t('forum.forum_new_topic')}
            </Button>
        {/if}
    </header>

    {#if topics.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.title')}</th>
                        <th class="p-2 font-medium">{$t('common.author')}</th>
                        <th class="p-2 text-right font-medium">
                            {$t('forum.replies')}
                        </th>
                        <th class="p-2 font-medium">
                            {$t('common.created_at')}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {#each topics.data as topic (topic.ulid)}
                        <tr class="border-t">
                            <td class="p-2">
                                <Link
                                    href={`/forum/${topic.ulid}`}
                                    class="hover:underline"
                                >
                                    {topic.title}
                                </Link>
                                {#if topic.is_sticky}
                                    <span class="text-muted-foreground text-xs">
                                        · {$t('forum.forum_sticky')}
                                    </span>
                                {/if}
                                {#if topic.is_locked}
                                    <span class="text-muted-foreground text-xs">
                                        · {$t('forum.forum_locked')}
                                    </span>
                                {/if}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {topic.creator_name ?? '—'}
                            </td>
                            <td class="p-2 text-right">
                                {topic.response_count}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {formatDate(topic.created_at)}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={topics.links} />
</div>

{#if modal.name === 'create'}
    <ForumTopicModal mode="create" />
{/if}
