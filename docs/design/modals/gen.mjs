import { writeFileSync } from 'node:fs';

const nav = [
  ['Панель управления'], ['Посты', 'posts'], ['Теги'], ['Художники', 'artists'], ['Форум', 'forum'],
  ['Пулы', 'pools'], ['Личные сообщения'], ['Профиль'], ['Задачи очереди'], ['Админка'],
];

const shell = ({ active, title, subtitle, action, content, overlay, mobile }) => `<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><title>${title}</title>
<link rel="stylesheet" href="styles.css"></head>
<body>
<div class="app">
  <aside class="side">
    <div class="brand"><span class="logo">L</span> Larabooru</div>
    ${nav.map(([label, key]) => `<div class="nav-item ${active === key ? 'active' : ''}"><span class="nav-dot"></span>${label}</div>`).join('')}
  </aside>
  <main class="main">
    <div class="crumbs">Larabooru / ${title}</div>
    <div class="head">
      <div><h1>${title}</h1>${subtitle ? `<div class="sub">${subtitle}</div>` : ''}</div>
      <div>${action ?? ''}</div>
    </div>
    ${content}
  </main>
</div>
${overlay ?? ''}
</body></html>`;

const table = (head, rows) => `<div class="card"><table><thead><tr>${head.map((h) => `<th>${h}</th>`).join('')}</tr></thead><tbody>
${rows.map((r) => `<tr>${r.map((c) => `<td>${c}</td>`).join('')}</tr>`).join('')}
</tbody></table></div>`;

const poolsList = table(['Название', 'Постов', 'Автор', 'Обновлён'], [
  ['<b>Осенняя коллекция</b><div class="hint">Сезонные подборки</div>', '128', '<span class="avatar">R</span> raziel', '2 дня назад'],
  ['<b>Механизмы</b>', '64', '<span class="avatar">C</span> catherine', '5 дней назад'],
  ['<b>Архитектура</b><div class="hint">Города и интерьеры</div>', '311', '<span class="avatar">A</span> alice', 'вчера'],
  ['<b>Аниме-скриншоты</b>', '1 024', '<span class="avatar">B</span> bob', '12 часов назад'],
]);

const artistsList = table(['Художник', 'Постов', 'Ссылки', 'Действия'], [
  ['<span class="avatar">S</span> <b>sakimichan</b>', '412', '<span class="pill outline">pixiv</span> <span class="pill outline">x</span>', '<span class="btn sm ghost">Изменить</span>'],
  ['<span class="avatar">W</span> <b>wlop</b>', '238', '<span class="pill outline">artstation</span>', '<span class="btn sm ghost">Изменить</span>'],
  ['<span class="avatar">G</span> <b>guweiz</b>', '97', '<span class="pill outline">instagram</span>', '<span class="btn sm ghost">Изменить</span>'],
]);

const postsGrid = `<div class="card" style="padding:14px;display:grid;grid-template-columns:repeat(4,1fr);gap:12px">
${Array.from({ length: 8 }, (_, i) => `<div style="border:1px solid var(--border);border-radius:10px;overflow:hidden">
<div style="height:120px;background:linear-gradient(135deg,#e9e9ec,#d6d6db)"></div>
<div style="padding:8px 10px;font-size:12px" class="muted">post #${String(i + 1).padStart(2, '0')}… <span class="badge ${i % 3 === 0 ? 'blue' : i % 3 === 1 ? 'green' : 'amber'}">${i % 3 === 0 ? 'safe' : i % 3 === 1 ? 'questionable' : 'explicit'}</span></div></div>`).join('')}
</div>`;

const forumList = table(['Тема', 'Ответов', 'Автор', 'Последний'], [
  ['<b>Предложения по тегам</b>', '42', 'raziel', '5 минут назад'],
  ['<b>Баги после обновления</b> <span class="badge amber">закреплена</span>', '17', 'catherine', 'час назад'],
  ['<b>Правила раздела</b>', '0', 'test', '3 дня назад'],
]);

const footer = (primary, { danger, hint } = {}) => `<div class="m-foot">
  ${danger ? `<div class="left">${danger}</div>` : ''}
  ${hint ? `<div class="left">${hint}</div>` : ''}
  <span class="btn">Отмена</span>
  <span class="btn primary">${primary}</span>
</div>`;

const x = '<span class="x">✕</span>';

// 00 — размеры
const sizes = `<!doctype html><html lang="ru"><head><meta charset="utf-8"><title>Размеры модалок</title>
<link rel="stylesheet" href="styles.css"></head><body style="padding:28px;background:#fafafa">
<h1 style="font-size:20px;margin-bottom:4px">Модальные формы — размеры</h1>
<p class="muted" style="margin-bottom:22px">Один компонент «Dialog» + четыре размера. Ширина ограничена, высота — не больше 90vh, тело скроллится.</p>
<div style="display:grid;grid-template-columns:1fr 1fr 1.5fr;gap:20px;align-items:start">
  ${[['S — 480px', 'Подтверждения, 1–2 поля: создание пула, бан, IP-бан', 480], ['M — 560px', 'Большинство форм: художник, тег, DMail, тема форума', 560], ['L/XL — 720/900px', 'Посты: загрузка и редактирование, две колонки или табы', 900]].map(([label, desc, w]) => `
  <div>
    <div style="font-weight:650;font-size:13px;margin-bottom:2px">${label}</div>
    <div class="hint" style="margin-bottom:10px">${desc}</div>
    <div style="border:1px solid var(--border);border-radius:12px;background:#fff;box-shadow:0 10px 30px rgba(0,0,0,.08);overflow:hidden;max-width:min(100%, ${w}px)">
      <div class="m-head"><div><div class="m-title">Заголовок формы</div><div class="m-sub">Короткое пояснение</div></div>${x}</div>
      <div class="m-body">
        <div class="field"><span class="label">Поле</span><div class="input"></div></div>
        <div class="field"><span class="label">Ещё поле</span><div class="input"></div></div>
      </div>
      <div class="m-foot"><span class="btn">Отмена</span><span class="btn primary">Сохранить</span></div>
    </div>
  </div>`).join('')}
</div>
<div class="note" style="margin-top:24px;max-width:760px"><b>Правило:</b> форма не «прыгает» при появлении ошибок — место под текст ошибки резервируется, кнопка сохранения показывает спиннер и блокируется.</div>
</body></html>`;

// 01 — пул, создание
const poolCreate = shell({
  active: 'pools', title: 'Пулы', subtitle: 'Подборки постов по темам',
  action: '<span class="btn primary">Создать пул</span>',
  content: poolsList,
  overlay: `<div class="overlay"><div class="modal sm">
  <div class="m-head"><div><div class="m-title">Новый пул</div><div class="m-sub">Пулы объединяют посты по темам и сериям</div></div>${x}</div>
  <div class="m-body">
    <div class="field"><span class="label">Название <span style="color:var(--danger)">*</span></span><div class="input" style="color:#a1a1aa">Например, «Осенняя коллекция»</div></div>
    <div class="field"><span class="label">Описание</span><div class="textarea" style="color:#a1a1aa">Что объединяет посты в этом пуле</div><span class="hint">Необязательно, до 1000 символов</span></div>
    <div class="check"><span class="box on"></span> Публичный пул <span class="hint">— виден всем, иначе только по ссылке</span></div>
  </div>
  ${footer('Создать пул')}
</div></div>`,
});

// 02 — художник, редактирование
const artistEdit = shell({
  active: 'artists', title: 'Художники', subtitle: 'Авторы и их ссылки',
  action: '<span class="btn primary">Добавить художника</span>',
  content: artistsList,
  overlay: `<div class="overlay"><div class="modal md">
  <div class="m-head"><div><div class="m-title">Художник: sakimichan</div><div class="m-sub">Изменения сразу видны в карточках постов</div></div>${x}</div>
  <div class="m-body">
    <div class="field"><span class="label">Имя <span style="color:var(--danger)">*</span></span><div class="input">sakimichan</div></div>
    <div class="field"><span class="label">Группа / студия</span><div class="input" style="color:#a1a1aa">Необязательно</div></div>
    <div class="field"><span class="label">Ссылки</span>
      <div class="stack">
        <div class="clip"><div class="stack" style="gap:2px"><span class="hint">pixiv</span><span class="mono">pixiv.net/users/123456</span></div><span class="btn sm ghost">Удалить</span></div>
        <div class="clip"><div class="stack" style="gap:2px"><span class="hint">x</span><span class="mono">x.com/sakimichan</span></div><span class="btn sm ghost">Удалить</span></div>
      </div>
      <span class="btn sm" style="align-self:flex-start">＋ Добавить ссылку</span>
    </div>
    <div class="field"><span class="label">Алиас для</span><div class="select">— не алиас —</div><span class="hint">Если это дубликат, укажите основного художника — посты перенесутся</span></div>
  </div>
  ${footer('Сохранить', { danger: '<span class="btn sm ghost" style="color:var(--danger)">Объединить с другим…</span>' })}
</div></div>`,
});

// 03 — загрузка поста
const postUpload = shell({
  active: 'posts', title: 'Посты', subtitle: 'Лента изображений и видео',
  action: '<span class="btn primary">Загрузить пост</span>',
  content: postsGrid,
  overlay: `<div class="overlay"><div class="modal xl">
  <div class="m-head"><div><div class="m-title">Загрузка поста</div><div class="m-sub">Файл обработается в очереди: превью, сэмпл, кадры</div></div>${x}</div>
  <div class="m-body" style="display:grid;grid-template-columns:1.05fr 1fr;gap:18px;align-items:start">
    <div class="stack">
      <div class="drop"><div><div class="ico">⇪</div><div style="font-weight:600">Перетащите файл или нажмите</div><div class="hint" style="margin-top:4px">PNG, JPG, GIF, WEBP, AVIF, MP4, WEBM — до 500 МБ</div></div></div>
      <div class="clip"><div class="thumb"></div><div class="stack" style="gap:2px;flex:1"><span style="font-size:12.5px;font-weight:550">autumn.png</span><span class="hint">1,8 МБ · 1920×1080</span></div><span class="btn sm ghost">Убрать</span></div>
      <div class="note"><span>ⓘ</span><span>После загрузки можно закрыть окно — обработка продолжится, прогресс будет в «Задачах очереди».</span></div>
    </div>
    <div class="stack">
      <div class="field"><span class="label">Теги <span style="color:var(--danger)">*</span></span>
        <div class="tags"><span class="tag"><b>1girl</b><span class="rm">✕</span></span><span class="tag"><b>autumn</b><span class="rm">✕</span></span><span class="tag"><b>scenery</b><span class="rm">✕</span></span><span class="hint">добавить тег…</span></div>
        <span class="hint">Enter — добавить, стрелки — подсказки</span>
      </div>
      <div class="field"><span class="label">Рейтинг</span>
        <div class="radios"><span class="radio"><span class="dot on"></span> Safe</span><span class="radio"><span class="dot"></span> Questionable</span><span class="radio"><span class="dot"></span> Explicit</span></div>
      </div>
      <div class="row">
        <div class="field"><span class="label">Источник</span><div class="input" style="color:#a1a1aa">https://…</div></div>
        <div class="field"><span class="label">Родительский пост</span><div class="input" style="color:#a1a1aa">ULID</div></div>
      </div>
      <div class="field"><span class="label">Видимость</span><div class="select">Публичный</div></div>
    </div>
  </div>
  ${footer('Загрузить', { hint: 'Файл уйдёт в очередь после сохранения' })}
</div></div>`,
});

// 04 — редактирование поста
const postEdit = shell({
  active: 'posts', title: 'Посты', subtitle: 'Лента изображений и видео',
  action: '<span class="btn primary">Загрузить пост</span>',
  content: postsGrid,
  overlay: `<div class="overlay"><div class="modal xl">
  <div class="m-head"><div style="display:flex;align-items:center;gap:10px"><div class="m-title">Пост 01M89V1Y…</div><span class="badge green">active</span><span class="badge blue">public</span></div>${x}</div>
  <div class="tabs"><span class="tab on">Основное</span><span class="tab">Теги</span><span class="tab">Служебное</span></div>
  <div class="m-body" style="display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start">
    <div class="stack">
      <div class="field"><span class="label">Рейтинг</span>
        <div class="radios"><span class="radio"><span class="dot on"></span> Safe</span><span class="radio"><span class="dot"></span> Questionable</span><span class="radio"><span class="dot"></span> Explicit</span></div>
      </div>
      <div class="field"><span class="label">Источник</span><div class="input">https://www.pixiv.net/artworks/123456</div></div>
      <div class="field"><span class="label">Родительский пост</span><div class="input" style="color:#a1a1aa">Не указан</div></div>
      <div class="field"><span class="label">Видимость</span><div class="select">Публичный</div></div>
    </div>
    <div class="stack">
      <div class="field"><span class="label">Теги</span>
        <div class="tags"><span class="tag"><b>1girl</b><span class="rm">✕</span></span><span class="tag"><b>autumn</b><span class="rm">✕</span></span><span class="tag"><b>scenery</b><span class="rm">✕</span></span><span class="hint">добавить…</span></div>
        <span class="hint">Алиасы и импликации применятся автоматически</span>
      </div>
      <div class="note"><span>ⓘ</span><span>Удаление поста — отдельное подтверждение. Здесь только правка полей.</span></div>
      <div class="field"><span class="label">Заметки</span><span class="hint">3 заметки на пост — управление на странице поста</span></div>
    </div>
  </div>
  <div class="m-foot"><div class="left"><span class="btn sm ghost" style="color:var(--danger)">Удалить пост</span></div><span class="btn">Отмена</span><span class="btn primary">Сохранить</span></div>
</div></div>`,
});

// 05 — тема форума
const forumCreate = shell({
  active: 'forum', title: 'Форум', subtitle: 'Обсуждения и объявления',
  action: '<span class="btn primary">Новая тема</span>',
  content: forumList,
  overlay: `<div class="overlay"><div class="modal lg">
  <div class="m-head"><div><div class="m-title">Новая тема</div><div class="m-sub">Раздел «Обсуждение»</div></div>${x}</div>
  <div class="m-body">
    <div class="field"><span class="label">Заголовок <span style="color:var(--danger)">*</span></span><div class="input" style="color:#a1a1aa">О чём тема</div></div>
    <div class="field"><span class="label">Сообщение <span style="color:var(--danger)">*</span></span>
      <div class="tags" style="min-height:34px;gap:10px;color:#71717a"><span class="mono">B</span><span class="mono" style="font-style:italic">I</span><span class="mono">🔗</span><span class="mono">&lt;/&gt;</span><span class="mono">“ ”</span></div>
      <div class="textarea" style="min-height:130px;color:#a1a1aa">Текст сообщения…</div>
      <span class="hint">Разрешены p, b, i, a, code, blockquote, списки</span>
    </div>
    <div class="check"><span class="box"></span> Закрепить тему <span class="hint">— только для стаффа</span></div>
  </div>
  ${footer('Создать тему')}
</div></div>`,
});

// 06 — мобильный вариант
const mobile = `<!doctype html><html lang="ru"><head><meta charset="utf-8"><title>Мобильная модалка</title>
<link rel="stylesheet" href="styles.css"></head>
<body style="background:#f4f4f5;display:grid;place-items:center;min-height:100vh;padding:24px">
<div style="text-align:center">
  <div class="mobile">
    <div style="position:absolute;inset:0;background:#fff">
      <div style="padding:14px 16px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
        <span style="font-weight:650">Пулы</span><span class="btn sm">＋</span>
      </div>
      <div style="padding:14px 16px" class="stack">
        ${['Осенняя коллекция', 'Механизмы', 'Архитектура', 'Аниме-скриншоты'].map((t) => `<div class="clip"><div class="stack" style="gap:2px"><span style="font-size:13px;font-weight:550">${t}</span><span class="hint">публичный пул</span></div><span class="hint">›</span></div>`).join('')}
      </div>
    </div>
    <div class="overlay" style="background:rgba(9,9,11,.45)">
      <div class="modal" style="max-width:none;width:100%;align-self:end">
        <div class="grab"></div>
        <div class="m-head"><div><div class="m-title">Новый пул</div><div class="m-sub">Полноэкранный лист на телефоне</div></div>${x}</div>
        <div class="m-body">
          <div class="field"><span class="label">Название <span style="color:var(--danger)">*</span></span><div class="input" style="color:#a1a1aa">Название пула</div></div>
          <div class="field"><span class="label">Описание</span><div class="textarea" style="color:#a1a1aa">Необязательно</div></div>
          <div class="check"><span class="box on"></span> Публичный</div>
        </div>
        <div class="m-foot" style="justify-content:stretch;gap:8px"><span class="btn" style="flex:1;justify-content:center">Отмена</span><span class="btn primary" style="flex:1;justify-content:center">Создать</span></div>
      </div>
    </div>
  </div>
  <div class="hint" style="margin-top:12px">Экран <b>&lt; 640px</b>: окно прижимается к низу, кнопки на всю ширину</div>
</div>
</body></html>`;

const files = {
  '00-sizes.html': sizes,
  '01-pool-create.html': poolCreate,
  '02-artist-edit.html': artistEdit,
  '03-post-upload.html': postUpload,
  '04-post-edit.html': postEdit,
  '05-forum-create.html': forumCreate,
  '06-mobile.html': mobile,
};

for (const [name, html] of Object.entries(files)) writeFileSync(new URL(name, import.meta.url), html, 'utf8');
console.log('written', Object.keys(files).length, 'files');