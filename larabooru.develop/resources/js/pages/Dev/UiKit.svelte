<script module lang="ts">
    export const layout = {
        breadcrumbs: [{ title: 'UI kit', href: '/dev/ui-kit' }],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import AppearanceTabs from '@/components/AppearanceTabs.svelte';
    import ColorSchemeTabs from '@/components/ColorSchemeTabs.svelte';
    import InputError from '@/components/InputError.svelte';
    import { FormField } from '@/components/forms';
    import { NoteOverlay } from '@/components/notes';
    import { PostCard, PostGrid } from '@/components/posts';
    import { DataTable } from '@/components/tables';
    import { TagInput, TagPill } from '@/components/tags';
    import { UserAvatar } from '@/components/users';
    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import {
        Card,
        CardContent,
        CardDescription,
        CardHeader,
        CardTitle,
    } from '@/components/ui/card';
    import { Checkbox } from '@/components/ui/checkbox';
    import {
        Dialog,
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogTitle,
        DialogTrigger,
    } from '@/components/ui/dialog';
    import {
        DropdownMenu,
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuTrigger,
    } from '@/components/ui/dropdown-menu';
    import { EmptyState } from '@/components/ui/empty-state';
    import { Input } from '@/components/ui/input';
    import { Pagination } from '@/components/ui/pagination';
    import { Radio, RadioGroup } from '@/components/ui/radio';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { Spinner } from '@/components/ui/spinner';
    import {
        Tabs,
        TabsContent,
        TabsList,
        TabsTrigger,
    } from '@/components/ui/tabs';
    import { Textarea } from '@/components/ui/textarea';
    import {
        Tooltip,
        TooltipContent,
        TooltipProvider,
        TooltipTrigger,
    } from '@/components/ui/tooltip';
    import { t } from '@/stores/locale';
    import type { Snippet } from 'svelte';
    import type { CursorPaginationMeta } from '@/types/pagination';
    import type { NoteData, PostCardData } from '@/types/post';
    import type { DataTableColumn } from '@/types/table';
    import type { TagCategory } from '@/types/tag';

    // --- Демо-данные -------------------------------------------------------

    let textValue = $state('Текст в textarea');
    let selectValue = $state('safe');
    let checked = $state(true);
    let radioValue = $state('public');
    let tabValue = $state('general');
    let tagValue = $state('cat_ears 1girl');
    let page = $state(1);

    const categories: TagCategory[] = [
        'general',
        'artist',
        'copyright',
        'character',
        'meta',
    ];

    /**
     * Демо-картинка в виде SVG data-URI: страница приёмки не зависит от того,
     * есть ли в dev-БД реальные медиа и отвечает ли `GET /media/...` (иначе
     * карточки показывали пустые рамки — 404 на плейсхолдерных путях).
     */
    const placeholder = (label: string, color = '#0f766e'): string =>
        `data:image/svg+xml;utf8,${encodeURIComponent(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400">' +
                `<rect width="400" height="400" fill="${color}"/>` +
                `<text x="200" y="205" font-family="sans-serif" font-size="26" fill="#ffffff" text-anchor="middle">${label}</text>` +
                '</svg>',
        )}`;

    const post = (overrides: Partial<PostCardData>): PostCardData => ({
        id: 1,
        ulid: '01HZZZZZZZZZZZZZZZZZZZZZZZ',
        preview_url: placeholder('preview'),
        sample_url: placeholder('sample'),
        width: 1200,
        height: 1600,
        rating: 'safe',
        score: 12,
        tags: ['1girl', 'cat_ears', 'blue_eyes'],
        is_favorited: false,
        file_ext: 'jpg',
        ...overrides,
    });

    const posts: PostCardData[] = [
        post({}),
        post({
            ulid: '01HZZZZZZZZZZZZZZZZZZZZZZY',
            rating: 'questionable',
            score: 3,
            is_favorited: true,
        }),
        post({
            ulid: '01HZZZZZZZZZZZZZZZZZZZZZZX',
            rating: 'explicit',
            score: -1,
            tags: ['1boy'],
        }),
        post({
            ulid: '01HZZZZZZZZZZZZZZZZZZZZZZW',
            file_ext: 'webm',
            preview_url: placeholder('кадр видео', '#1e3a8a'),
            // Источник намеренно пуст: в приёмке важен постер (кадр), без автовоспроизведения.
            sample_url: null,
        }),
    ];

    const notes: NoteData[] = [
        {
            ulid: 'note-rectangle',
            type: 'rectangle',
            geometry: { x: 0.1, y: 0.1, w: 0.3, h: 0.15 },
            body: 'Прямоугольник',
            is_active: true,
        },
        {
            ulid: 'note-point',
            type: 'point',
            geometry: { x: 0.6, y: 0.3 },
            body: 'Точка',
            is_active: true,
        },
        {
            ulid: 'note-polygon',
            type: 'polygon',
            geometry: {
                points: [
                    [0.2, 0.5],
                    [0.5, 0.55],
                    [0.35, 0.75],
                ],
            },
            body: 'Полигон',
            is_active: true,
        },
        {
            ulid: 'note-link',
            type: 'link',
            geometry: { from: [0.6, 0.6], to: [0.85, 0.85] },
            body: 'Ссылка',
            is_active: true,
        },
        {
            ulid: 'note-inactive',
            type: 'rectangle',
            geometry: { x: 0.7, y: 0.05, w: 0.2, h: 0.1 },
            body: 'Неактивная — не рендерится',
            is_active: false,
        },
    ];

    const columns: DataTableColumn[] = [
        { key: 'name', label: 'Тег' },
        { key: 'category', label: 'Категория' },
        { key: 'post_count', label: 'Постов', class: 'text-right' },
    ];

    const rows: Record<string, unknown>[] = [
        { name: 'cat_ears', category: 'general', post_count: 120 },
        { name: 'some_artist', category: 'artist', post_count: 45 },
    ];

    const firstPage: CursorPaginationMeta = {
        next_cursor: 'next-1',
        prev_cursor: null,
        has_more: true,
    };
    const middlePage: CursorPaginationMeta = {
        next_cursor: 'next-2',
        prev_cursor: 'prev-1',
        has_more: true,
    };
    const lastPage: CursorPaginationMeta = {
        next_cursor: null,
        prev_cursor: 'prev-2',
        has_more: false,
    };
</script>

<!-- Каждая секция — снипет `demo` + тело; так страница остаётся читаемой. -->
{#snippet demo(title: string, body: Snippet)}
    <section class="grid gap-3 rounded-lg border p-4" data-slot="demo-section">
        <h2 class="text-sm font-semibold">{title}</h2>
        <div class="flex flex-wrap items-start gap-3">
            {@render body()}
        </div>
    </section>
{/snippet}

{#snippet schemes()}
    <div class="grid w-full max-w-3xl gap-4">
        <div class="grid gap-2">
            <p class="text-muted-foreground text-xs">
                {$t('common.appearance_label')}
            </p>
            <AppearanceTabs />
        </div>
        <div class="grid gap-2">
            <p class="text-muted-foreground text-xs">
                {$t('common.color_scheme_title')}
            </p>
            <ColorSchemeTabs />
        </div>
    </div>
{/snippet}

{#snippet buttons()}
    <Button>default</Button>
    <Button variant="secondary">secondary</Button>
    <Button variant="destructive">danger</Button>
    <Button variant="outline">outline</Button>
    <Button variant="ghost">ghost</Button>
    <Button variant="link">link</Button>
    <Button size="sm">sm</Button>
    <Button size="lg">lg</Button>
    <Button size="icon" aria-label="icon">★</Button>
    <Button loading>loading</Button>
    <Button disabled>disabled</Button>
{/snippet}

{#snippet badges()}
    <Badge>default</Badge>
    <Badge variant="secondary">secondary</Badge>
    <Badge variant="destructive">destructive</Badge>
    <Badge variant="outline">outline</Badge>
    {#each categories as category (category)}
        <Badge variant={category}>{category}</Badge>
    {/each}
{/snippet}

{#snippet fields()}
    <div class="grid w-72 max-w-full gap-3">
        <Input placeholder="Input" />
        <Input value="Со значением" />
        <Input disabled value="disabled" />
        <Textarea bind:value={textValue} placeholder="Textarea" />
        <Select bind:value={selectValue}>
            <SelectTrigger>Рейтинг: {selectValue}</SelectTrigger>
            <SelectContent>
                <SelectItem value="safe">safe</SelectItem>
                <SelectItem value="questionable">questionable</SelectItem>
                <SelectItem value="explicit">explicit</SelectItem>
            </SelectContent>
        </Select>
        <label class="flex items-center gap-2 text-sm">
            <Checkbox bind:checked />
            Checkbox
        </label>
        <RadioGroup bind:value={radioValue} class="gap-2">
            <Radio
                value="public"
                label="public"
                description="Виден всем (ADR-0020)"
            />
            <Radio value="unlisted" label="unlisted" />
            <Radio value="private" label="private" />
            <Radio value="disabled" label="disabled" disabled />
        </RadioGroup>
    </div>
{/snippet}

{#snippet overlays()}
    <Dialog>
        <DialogTrigger asChild>
            {#snippet children(triggerProps)}
                <Button {...triggerProps}>Modal (Dialog)</Button>
            {/snippet}
        </DialogTrigger>
        <DialogContent>
            <div class="grid gap-1.5">
                <DialogTitle>Modal</DialogTitle>
                <DialogDescription>
                    portal, закрытие по ESC, focus trap — из bits-ui
                </DialogDescription>
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <DialogClose asChild>
                    {#snippet children(closeProps)}
                        <Button variant="outline" {...closeProps}>
                            {$t('common.cancel')}
                        </Button>
                    {/snippet}
                </DialogClose>
                <DialogClose asChild>
                    {#snippet children(closeProps)}
                        <Button {...closeProps}>{$t('common.close')}</Button>
                    {/snippet}
                </DialogClose>
            </div>
        </DialogContent>
    </Dialog>

    <DropdownMenu>
        <DropdownMenuTrigger asChild>
            {#snippet children(triggerProps)}
                <Button variant="outline" {...triggerProps}>Dropdown</Button>
            {/snippet}
        </DropdownMenuTrigger>
        <DropdownMenuContent>
            <DropdownMenuItem>Первый пункт</DropdownMenuItem>
            <DropdownMenuItem>Второй пункт</DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>

    <!-- Tooltip в проекте — re-export примитивов bits-ui (Root/Trigger/Provider). -->
    <TooltipProvider>
        <Tooltip>
            <TooltipTrigger>Tooltip</TooltipTrigger>
            <TooltipContent>Подсказка</TooltipContent>
        </Tooltip>
    </TooltipProvider>

    <Spinner class="size-6" />
{/snippet}

{#snippet feedback()}
    <div class="grid w-96 max-w-full gap-3">
        <Alert>
            <AlertTitle>Alert</AlertTitle>
            <AlertDescription>Обычное сообщение</AlertDescription>
        </Alert>
        <Alert variant="destructive">
            <AlertTitle>Alert (destructive)</AlertTitle>
            <AlertDescription>Ошибка</AlertDescription>
        </Alert>
        <FormField
            label="Поле с подсказкой"
            for="demo-hint"
            hint="Например, cat_ears"
        >
            <Input id="demo-hint" placeholder="Значение" />
        </FormField>
        <FormField
            label="Обязательное поле"
            for="demo-required"
            required
            error="Поле обязательно"
        >
            <Input id="demo-required" aria-invalid="true" />
        </FormField>
        <InputError message="Сообщение FormError (InputError)" />
    </div>
{/snippet}

{#snippet cardsAndTabs()}
    <Card class="w-72 max-w-full">
        <CardHeader>
            <CardTitle>Card</CardTitle>
            <CardDescription>Описание карточки</CardDescription>
        </CardHeader>
        <CardContent>Содержимое</CardContent>
    </Card>

    <Tabs bind:value={tabValue} class="w-72 max-w-full">
        <TabsList>
            <TabsTrigger value="general">general</TabsTrigger>
            <TabsTrigger value="artist">artist</TabsTrigger>
        </TabsList>
        <TabsContent value="general">Вкладка general</TabsContent>
        <TabsContent value="artist">Вкладка artist</TabsContent>
    </Tabs>
{/snippet}

{#snippet paginations()}
    <div class="grid gap-3">
        <Pagination meta={firstPage} onPrev={() => {}} onNext={() => {}} />
        <Pagination meta={middlePage} onPrev={() => {}} onNext={() => {}} />
        <Pagination meta={lastPage} onPrev={() => {}} onNext={() => {}} />
        <Pagination
            meta={middlePage}
            onPrev={() => {}}
            onNext={() => {}}
            disabled
        />
    </div>
{/snippet}

{#snippet empties()}
    <EmptyState
        title="Ничего не найдено"
        description="Пустое состояние с описанием"
        class="w-96 max-w-full"
    />
{/snippet}

{#snippet avatars()}
    <UserAvatar name="Raziel" size="sm" />
    <UserAvatar name="Raziel" />
    <UserAvatar
        name="Raziel Art"
        size="lg"
        src={placeholder('avatar', '#7c3aed')}
    />
{/snippet}

{#snippet table()}
    <div class="w-full max-w-xl">
        <DataTable {columns} {rows} caption="DataTable с данными" />
    </div>
    <div class="w-full max-w-xl">
        <DataTable
            {columns}
            rows={[]}
            emptyTitle="Пустая таблица"
            emptyDescription="DataTable + EmptyState"
        />
    </div>
{/snippet}

{#snippet tagPills()}
    <TagPill name="cat_ears" />
    {#each categories as category (category)}
        <TagPill name={`tag_${category}`} {category} postCount={10} />
    {/each}
    <TagPill name="linked_tag" href="/dev/ui-kit" />
    <TagPill name="removable_tag" removable onRemove={() => {}} />
{/snippet}

{#snippet tagInputs()}
    <div class="grid w-96 max-w-full gap-3">
        <TagInput bind:value={tagValue} placeholder="Добавить тег…" />
        <TagInput
            value=""
            placeholder="Пустой (автодополнение через API)"
            limit={5}
            max={3}
        />
    </div>
{/snippet}

{#snippet postCards()}
    <div class="grid w-full grid-cols-2 gap-3 sm:grid-cols-4">
        {#each posts as item (item.ulid)}
            <PostCard post={item} eager />
        {/each}
    </div>
{/snippet}

{#snippet postGrids()}
    <div class="w-full">
        <PostGrid {posts} />
    </div>
    <div class="w-full">
        <PostGrid
            posts={[]}
            emptyTitle="Постов нет"
            emptyDescription="EmptyState внутри PostGrid"
        />
    </div>
{/snippet}

{#snippet noteOverlay()}
    <div
        class="relative aspect-video w-full overflow-hidden rounded-lg border bg-muted"
    >
        <NoteOverlay {notes} />
        <p
            class="text-muted-foreground absolute inset-0 grid place-content-center text-xs"
        >
            4 типа геометрии (заметка с is_active=false не рендерится)
        </p>
    </div>
{/snippet}

<AppHead title="UI kit" />

<div class="flex flex-col gap-4" data-slot="ui-kit">
    <header class="grid gap-1">
        <h1 class="text-lg font-semibold">UI kit — приёмка AI-Фазы 6</h1>
        <p class="text-muted-foreground text-sm">
            Страница доступна только в <code>local</code> (маршрут не регистрируется
            вне local).
        </p>
    </header>

    {@render demo(
        'Цветовые схемы (ADR-0022) — применяются ко всему приложению',
        schemes,
    )}
    {@render demo('6.1 Button — варианты, размеры, loading, disabled', buttons)}
    {@render demo('6.1 Badge — общие варианты и категории тегов', badges)}
    {@render demo('6.1 Input, Textarea, Select, Checkbox, Radio', fields)}
    {@render demo('6.1 Modal, Dropdown, Tooltip, Spinner', overlays)}
    {@render demo('6.1 Alert, Card, Tabs, EmptyState', cardsAndTabs)}
    {@render demo('6.1 EmptyState', empties)}
    {@render demo(
        '6.1 Pagination — первая / средняя / последняя / disabled',
        paginations,
    )}
    {@render demo('6.2 FormField, FormError (InputError)', feedback)}
    {@render demo('6.2 DataTable — данные и пустое состояние', table)}
    {@render demo('6.3 UserAvatar — размеры, без аватара и с ним', avatars)}
    {@render demo(
        '6.3 TagPill — категории, счётчик, ссылка, удаление',
        tagPills,
    )}
    {@render demo('6.3 TagInput — заполненный и пустой', tagInputs)}
    {@render demo(
        '6.3 PostCard — изображения, видео, рейтинги, избранное',
        postCards,
    )}
    {@render demo('6.3 PostGrid — сетка и пустое состояние', postGrids)}
    {@render demo('6.3 NoteOverlay — 4 типа геометрии', noteOverlay)}
</div>
