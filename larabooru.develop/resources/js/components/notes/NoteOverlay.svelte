<script lang="ts">
    import { cn } from '@/lib/utils';
    import type { NoteData, NoteGeometry } from '@/types/post';

    let {
        notes,
        class: className = '',
    }: {
        /** Заметки поста (TZ_DEVELOPER.md 7.3, ADR-0011). */
        notes: NoteData[];
        class?: string;
    } = $props();

    const active = $derived(notes.filter((note) => note.is_active));
    const boxNotes = $derived(
        active.filter(
            (note) => note.type === 'rectangle' || note.type === 'point',
        ),
    );
    const shapeNotes = $derived(
        active.filter(
            (note) => note.type === 'polygon' || note.type === 'link',
        ),
    );

    /** Координаты нормализованы (0..1) — переводим в проценты/единицы viewBox. */
    const pct = (value: number): string => `${value * 100}%`;
    const unit = (value: number): number => value * 100;
</script>

<!-- Оверлей накладывается на изображение: родитель должен быть `relative`. -->
<div
    data-slot="note-overlay"
    class={cn('pointer-events-none absolute inset-0', className)}
>
    {#each boxNotes as note (note.ulid)}
        {#if note.type === 'rectangle'}
            {@const geometry = note.geometry as Extract<
                NoteGeometry,
                { w: number }
            >}
            <div
                class="absolute border border-amber-400/80 bg-amber-300/25"
                style="left:{pct(geometry.x)};top:{pct(geometry.y)};width:{pct(
                    geometry.w,
                )};height:{pct(geometry.h)}"
                title={note.body ?? ''}
                data-slot="note-rectangle"
            ></div>
        {:else}
            {@const geometry = note.geometry as Extract<
                NoteGeometry,
                { x: number; y: number }
            >}
            <div
                class="absolute size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-amber-400 ring-1 ring-amber-600/60"
                style="left:{pct(geometry.x)};top:{pct(geometry.y)}"
                title={note.body ?? ''}
                data-slot="note-point"
            ></div>
        {/if}
    {/each}

    {#if shapeNotes.length > 0}
        <svg
            class="absolute inset-0 size-full"
            viewBox="0 0 100 100"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            {#each shapeNotes as note (note.ulid)}
                {#if note.type === 'polygon'}
                    {@const geometry = note.geometry as Extract<
                        NoteGeometry,
                        { points: [number, number][] }
                    >}
                    <polygon
                        points={geometry.points
                            .map(([x, y]) => `${unit(x)},${unit(y)}`)
                            .join(' ')}
                        class="fill-amber-300/25 stroke-amber-400"
                        stroke-width="0.4"
                        vector-effect="non-scaling-stroke"
                        data-slot="note-polygon"
                    />
                {:else}
                    {@const geometry = note.geometry as Extract<
                        NoteGeometry,
                        { from: [number, number] }
                    >}
                    <line
                        x1={unit(geometry.from[0])}
                        y1={unit(geometry.from[1])}
                        x2={unit(geometry.to[0])}
                        y2={unit(geometry.to[1])}
                        class="stroke-amber-400"
                        stroke-width="0.4"
                        vector-effect="non-scaling-stroke"
                        data-slot="note-link"
                    />
                {/if}
            {/each}
        </svg>
    {/if}
</div>
