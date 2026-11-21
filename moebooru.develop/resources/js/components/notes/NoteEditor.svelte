<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /**
     * Базовая форма заметки (TZ_AI.md 7.9): тип + координаты + текст.
     * Геометрию проверяет `App\Rules\NoteGeometry` на сервере (7.3, ADR-0011).
     */
    let {
        postUlid,
        disabled = false,
    }: {
        postUlid: string;
        disabled?: boolean;
    } = $props();

    const form = useForm({
        type: 'rectangle',
        geometry: { x: 0.1, y: 0.1, w: 0.3, h: 0.2 },
        body: '',
    });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.post(`/posts/${postUlid}/notes`, {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    }
</script>

<form class="grid gap-2" onsubmit={submit} data-slot="note-editor">
    <div class="grid gap-2 sm:grid-cols-2">
        <div class="grid gap-1">
            <label class="text-xs" for="note-type">{$t('common.note_type')}</label>
            <Select bind:value={form.type} disabled={disabled}>
                <SelectTrigger id="note-type" class="w-full">{form.type}</SelectTrigger>
                <SelectContent>
                    <SelectItem value="rectangle">rectangle</SelectItem>
                    <SelectItem value="point">point</SelectItem>
                </SelectContent>
            </Select>
            <InputError message={form.errors.type} />
        </div>

        <div class="grid grid-cols-2 gap-2">
            <div class="grid gap-1">
                <label class="text-xs" for="note-x">x</label>
                <input
                    id="note-x"
                    type="number"
                    step="0.01"
                    min="0"
                    max="1"
                    bind:value={form.geometry.x}
                    disabled={disabled}
                    class="border-input h-9 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
            <div class="grid gap-1">
                <label class="text-xs" for="note-y">y</label>
                <input
                    id="note-y"
                    type="number"
                    step="0.01"
                    min="0"
                    max="1"
                    bind:value={form.geometry.y}
                    disabled={disabled}
                    class="border-input h-9 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
        </div>
    </div>

    {#if form.type === 'rectangle'}
        <div class="grid grid-cols-2 gap-2">
            <div class="grid gap-1">
                <label class="text-xs" for="note-w">w</label>
                <input
                    id="note-w"
                    type="number"
                    step="0.01"
                    min="0"
                    max="1"
                    bind:value={form.geometry.w}
                    disabled={disabled}
                    class="border-input h-9 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
            <div class="grid gap-1">
                <label class="text-xs" for="note-h">h</label>
                <input
                    id="note-h"
                    type="number"
                    step="0.01"
                    min="0"
                    max="1"
                    bind:value={form.geometry.h}
                    disabled={disabled}
                    class="border-input h-9 rounded-md border bg-transparent px-2 text-sm"
                />
            </div>
        </div>
    {/if}

    <Textarea bind:value={form.body} rows={2} placeholder={$t('common.note_body')} disabled={disabled} />
    <InputError message={form.errors.geometry ?? form.errors.body} />

    <div>
        <Button type="submit" size="sm" loading={form.processing} disabled={disabled}>
            {$t('common.note_add')}
        </Button>
    </div>
</form>