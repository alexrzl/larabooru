<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /**
     * Базовая форма заметки (TZ_AI.md 7.9): тип + координаты + текст.
     * Геометрию проверяет `App\Rules\NoteGeometry` на сервере (7.3, ADR-0011).
     */
    let {
        postUlid,
        imageUrl = null,
        disabled = false,
    }: {
        postUlid: string;
        /** Превью поста для рисования прямоугольника мышью (TZ 6.3). */
        imageUrl?: string | null;
        disabled?: boolean;
    } = $props();

    const form = useForm({
        type: 'rectangle',
        geometry: { x: 0.1, y: 0.1, w: 0.3, h: 0.2 },
        body: '',
    });

    let canvas = $state<HTMLElement | null>(null);
    let start = $state<{ x: number; y: number } | null>(null);
    let end = $state<{ x: number; y: number } | null>(null);

    const selection = $derived.by(() => {
        if (start === null || end === null) {
            return null;
        }

        return {
            x: Math.min(start.x, end.x),
            y: Math.min(start.y, end.y),
            w: Math.abs(end.x - start.x),
            h: Math.abs(end.y - start.y),
        };
    });

    function relative(event: PointerEvent): { x: number; y: number } {
        const element = canvas;

        if (element === null) {
            return { x: 0, y: 0 };
        }

        const box = element.getBoundingClientRect();

        return {
            x: Math.min(1, Math.max(0, (event.clientX - box.left) / box.width)),
            y: Math.min(1, Math.max(0, (event.clientY - box.top) / box.height)),
        };
    }

    function onPointerDown(event: PointerEvent): void {
        if (disabled) {
            return;
        }

        start = relative(event);
        end = start;
        (event.currentTarget as HTMLElement).setPointerCapture?.(
            event.pointerId,
        );
    }

    function onPointerMove(event: PointerEvent): void {
        if (start !== null) {
            end = relative(event);
        }
    }

    function onPointerUp(): void {
        const box = selection;

        if (box !== null && box.w > 0.01 && box.h > 0.01) {
            form.type = 'rectangle';
            form.geometry = { x: box.x, y: box.y, w: box.w, h: box.h };
        }

        start = null;
        end = null;
    }

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.post(`/posts/${postUlid}/notes`, {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    }
</script>

<form class="grid gap-2" onsubmit={submit} data-slot="note-editor">
    {#if imageUrl}
        <div
            bind:this={canvas}
            class="bg-muted relative w-full max-w-sm cursor-crosshair touch-none overflow-hidden rounded-md select-none"
            onpointerdown={onPointerDown}
            onpointermove={onPointerMove}
            onpointerup={onPointerUp}
            role="presentation"
            data-slot="note-canvas"
        >
            <img
                src={imageUrl}
                alt=""
                class="pointer-events-none block w-full"
                draggable="false"
            />
            {#if selection}
                <div
                    class="absolute border border-amber-400 bg-amber-300/25"
                    style="left:{selection.x * 100}%;top:{selection.y *
                        100}%;width:{selection.w * 100}%;height:{selection.h *
                        100}%"
                ></div>
            {/if}
        </div>
        <p class="text-muted-foreground text-xs">
            {$t('notes.note_draw_hint')}
        </p>
    {/if}
    <div class="grid gap-2 sm:grid-cols-2">
        <div class="grid gap-1">
            <label class="text-xs" for="note-type">
                {$t('notes.note_type')}
            </label>
            <Select bind:value={form.type} {disabled}>
                <SelectTrigger id="note-type" class="w-full">
                    {form.type}
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="rectangle">rectangle</SelectItem>
                    <SelectItem value="point">point</SelectItem>
                </SelectContent>
            </Select>
            <InputError message={form.errors.type} />
        </div>

        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <div class="grid gap-1">
                <label class="text-xs" for="note-x">x</label>
                <input
                    id="note-x"
                    type="number"
                    step="any"
                    min="0"
                    max="1"
                    bind:value={form.geometry.x}
                    {disabled}
                    class="border-input h-11 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
            <div class="grid gap-1">
                <label class="text-xs" for="note-y">y</label>
                <input
                    id="note-y"
                    type="number"
                    step="any"
                    min="0"
                    max="1"
                    bind:value={form.geometry.y}
                    {disabled}
                    class="border-input h-11 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
        </div>
    </div>

    {#if form.type === 'rectangle'}
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <div class="grid gap-1">
                <label class="text-xs" for="note-w">w</label>
                <input
                    id="note-w"
                    type="number"
                    step="any"
                    min="0"
                    max="1"
                    bind:value={form.geometry.w}
                    {disabled}
                    class="border-input h-11 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
            <div class="grid gap-1">
                <label class="text-xs" for="note-h">h</label>
                <input
                    id="note-h"
                    type="number"
                    step="any"
                    min="0"
                    max="1"
                    bind:value={form.geometry.h}
                    {disabled}
                    class="border-input h-11 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
        </div>
    {/if}

    <Textarea
        bind:value={form.body}
        rows={2}
        placeholder={$t('notes.note_body')}
        {disabled}
    />
    <InputError message={form.errors.geometry ?? form.errors.body} />

    <div>
        <Button type="submit" size="sm" loading={form.processing} {disabled}>
            {$t('notes.note_add')}
        </Button>
    </div>
</form>
