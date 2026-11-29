<script lang="ts">
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /**
     * Выбор пользователя с фильтром (TZ_AI.md 7.10: получатель DMail).
     * Ищет через `GET /users/search?q=` (только `id` и `name`), значение —
     * `number | null` (внутренний id пользователя).
     */
    let {
        value = $bindable<number | null>(null),
        disabled = false,
        placeholder = '',
    }: {
        value?: number | null;
        disabled?: boolean;
        placeholder?: string;
    } = $props();

    type Candidate = { id: number; handle: string; name: string };

    let query = $state('');
    let results = $state<Candidate[]>([]);
    let open = $state(false);
    let loading = $state(false);
    let selectedName = $state('');
    let selfMatched = $state(false);

    $effect(() => {
        const term = query.trim();

        if (!open || term.length < 2) {
            results = [];
            return;
        }

        let cancelled = false;

        const timer = setTimeout(async () => {
            loading = true;

            try {
                const response = await fetch(
                    `/users/search?q=${encodeURIComponent(term)}`,
                    { headers: { Accept: 'application/json' } },
                );

                // Н14 пост-ревью 2026-11-23: без этой проверки 419/500 давали
                // необработанный reject (`response.json()` на HTML-ошибке).
                if (!response.ok) {
                    if (!cancelled) {
                        results = [];
                        selfMatched = false;
                    }

                    return;
                }

                const payload = (await response.json()) as {
                    data?: Candidate[];
                    self_matched?: boolean;
                };

                if (!cancelled) {
                    results = payload.data ?? [];
                    selfMatched = payload.self_matched ?? false;
                }
            } catch {
                if (!cancelled) {
                    results = [];
                    selfMatched = false;
                }
            } finally {
                if (!cancelled) {
                    loading = false;
                }
            }
        }, 250);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    });

    function choose(candidate: Candidate): void {
        value = candidate.id;
        selectedName = `${candidate.handle} (${candidate.name})`;
        query = candidate.handle;
        open = false;
    }

    function reset(): void {
        value = null;
        selectedName = '';
        query = '';
        results = [];
        selfMatched = false;
    }
</script>

<div class="relative" data-slot="user-picker">
    <div class="flex gap-2">
        <Input
            bind:value={query}
            {placeholder}
            {disabled}
            onfocus={() => (open = true)}
            oninput={() => (open = true)}
            onkeydown={(event) => {
                if (event.key === 'Escape') {
                    open = false;
                }
            }}
        />

        {#if value !== null}
            <button
                type="button"
                class="text-muted-foreground hover:text-foreground text-xs"
                onclick={reset}
            >
                {$t('users.recipient_reset')}
            </button>
        {/if}
    </div>

    {#if value !== null && selectedName !== ''}
        <p class="text-muted-foreground mt-1 text-xs">
            {$t('users.recipient_selected')}: {selectedName}
        </p>
    {/if}

    {#if open && query.trim().length >= 2}
        <ul
            class="bg-popover absolute z-50 mt-1 max-h-56 w-full overflow-x-hidden overflow-y-auto rounded-md border p-1 shadow"
        >
            {#if loading && results.length === 0}
                <li class="text-muted-foreground px-2 py-1 text-xs">
                    {$t('users.loading')}
                </li>
            {:else if results.length === 0}
                <li class="text-muted-foreground px-2 py-1 text-xs">
                    {selfMatched
                        ? $t('users.recipient_self')
                        : $t('users.recipient_not_found')}
                </li>
            {:else}
                {#each results as candidate (candidate.id)}
                    <li>
                        <button
                            type="button"
                            class="hover:bg-accent w-full rounded px-2 py-1 text-left text-sm"
                            onclick={() => choose(candidate)}
                        >
                            <span class="font-mono text-xs">
                                {candidate.handle}
                            </span>
                            <span class="text-muted-foreground">
                                ({candidate.name})
                            </span>
                        </button>
                    </li>
                {/each}
            {/if}
        </ul>
    {/if}
</div>
