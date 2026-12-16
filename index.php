<?php
require_once __DIR__ . '/config.php';
blog_studio_require_access();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blog Studio</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #e7eee6;
            --muted: #8d9a90;
            --line: #262d27;
            --panel: #141815;
            --danger: #ff8d86;
            --lime: #c6f54e;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            color: var(--ink);
            background: #0c0f0c;
            font-family: "IBM Plex Sans", "Segoe UI", sans-serif;
        }
        .app { display: grid; grid-template-columns: 250px 1fr; min-height: 100vh; }
        .rail {
            position: sticky;
            top: 0;
            height: 100vh;
            padding: 22px 16px;
            background: #101410;
            border-right: 1px solid var(--line);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .brand {
            font-weight: 600;
            letter-spacing: -0.03em;
            font-size: 1.05rem;
        }
        .brand span {
            display: block;
            margin-top: 4px;
            color: var(--lime);
            font-family: "IBM Plex Mono", monospace;
            font-size: 0.72rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .rail-note { margin: 0 0 8px; color: var(--muted); font-size: 0.84rem; line-height: 1.45; }
        .rail .actions { display: flex; flex-direction: column; gap: 8px; }
        .meta { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; margin-top: 12px; }
        .meta:empty { display: none; }
        .chip {
            background: #1a211b;
            border: 1px solid var(--line);
            border-radius: 4px;
            padding: 4px 8px;
            font-family: "IBM Plex Mono", monospace;
            font-size: 0.7rem;
            color: #c5d2c6;
        }
        .chip.ok { color: #102006; background: var(--lime); border-color: transparent; }
        .chip.bad { color: #3a1210; background: #ffb4ae; border-color: transparent; }
        button, .btn {
            border: 0;
            border-radius: 6px;
            padding: 10px 12px;
            font: inherit;
            font-size: 0.88rem;
            font-weight: 550;
            cursor: pointer;
            text-align: left;
        }
        button:disabled { opacity: 0.55; cursor: not-allowed; }
        .primary { background: var(--lime); color: #12160f; }
        .primary:hover:not(:disabled) { background: #d5ff72; }
        .ghost { background: transparent; color: var(--ink); border: 1px solid #343d35; }
        .ghost:hover:not(:disabled) { border-color: #8d9a90; }
        .danger { background: #ff6b63; color: #2a0d0b; }
        .icon-btn {
            background: #1c241d;
            color: #d7e2d8;
            padding: 6px 10px;
            font-size: 0.78rem;
            border-radius: 4px;
        }
        .icon-btn.danger-text { color: #ffb4ae; background: #2a1614; }
        .stage { padding: 22px 26px 48px; }
        .stage-head {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 16px;
            margin-bottom: 16px;
        }
        .stage-head h1 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 600;
            letter-spacing: -0.03em;
        }
        select.site-select, input[type="search"], input[type="text"], textarea {
            width: 100%;
            border: 1px solid #343d35;
            border-radius: 6px;
            padding: 10px 12px;
            font: inherit;
            color: var(--ink);
            background: #0c0f0c;
        }
        input[type="search"] { width: min(280px, 100%); }
        textarea { min-height: 180px; resize: vertical; line-height: 1.5; }
        label { display: block; font-size: 0.75rem; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
        .field { margin-bottom: 14px; }
        .hint { color: var(--muted); font-size: 0.86rem; line-height: 1.45; }
        .posts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .post-card {
            display: flex;
            flex-direction: column;
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
            overflow: hidden;
        }
        .post-art {
            height: 72px;
            background:
                repeating-linear-gradient(135deg, #1a221c 0 8px, #141a15 8px 16px);
        }
        .post-art img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .post-copy { display: flex; flex-direction: column; gap: 6px; padding: 12px; flex: 1; }
        .post-date { margin: 0; color: var(--lime); font-family: "IBM Plex Mono", monospace; font-size: 0.72rem; }
        .post-copy h2 {
            margin: 0;
            font-size: 0.98rem;
            font-weight: 600;
            letter-spacing: -0.02em;
            line-height: 1.25;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .post-excerpt {
            margin: 0;
            color: var(--muted);
            font-size: 0.8rem;
            line-height: 1.4;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .row-actions { display: flex; gap: 6px; margin-top: auto; padding-top: 8px; }
        .empty, .loading {
            padding: 40px 16px;
            color: var(--muted);
            border: 1px dashed #343d35;
            border-radius: 8px;
        }
        .steps { max-width: 460px; color: var(--ink); }
        .steps ol { margin: 12px 0 0; padding-left: 1.2rem; }
        .steps li { margin: 8px 0; }
        .banner { margin: 0 0 12px; padding: 10px 12px; border-radius: 6px; background: #2a1614; color: #ffb4ae; }
        .overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.62);
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 40px 16px;
            overflow: auto;
            z-index: 20;
        }
        .modal {
            width: min(720px, 100%);
            background: #161b17;
            color: var(--ink);
            border: 1px solid #2c352c;
            border-radius: 12px;
            padding: 20px 20px 16px;
        }
        .modal h2 { margin: 0 0 8px; font-size: 1.2rem; letter-spacing: -0.03em; }
        .modal-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px; }
        .modal-foot button { text-align: center; }
        img.cover { width: 100%; max-height: 220px; object-fit: cover; border-radius: 6px; margin-top: 8px; }
        .spinner {
            width: 32px;
            height: 32px;
            border: 3px solid #2c352c;
            border-top-color: var(--lime);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            margin: 12px auto;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .center { text-align: center; padding: 12px 8px; }
        .hidden { display: none !important; }
        strong { color: #fff; }
        @media (max-width: 980px) {
            .posts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 760px) {
            .app { grid-template-columns: 1fr; }
            .rail { position: static; height: auto; }
            .posts { grid-template-columns: 1fr; }
            .stage-head { flex-direction: column; align-items: stretch; }
        }
    </style>
</head>
<body>
    <div class="app">
        <aside class="rail">
            <div class="brand">Blog Studio<span>Workspace</span></div>
            <p class="rail-note">Choose a live site, then write and publish into it.</p>
            <label for="site-select">Live site</label>
            <select id="site-select" class="site-select" aria-label="Site to post to"></select>
            <div class="actions">
                <button class="primary" id="btn-add" type="button">New post</button>
                <button class="ghost" id="btn-manual" type="button">Write manually</button>
                <button class="ghost" id="btn-setup" type="button">Set up a site</button>
            </div>
            <div class="meta" id="meta"></div>
        </aside>
        <main class="stage">
            <div class="stage-head">
                <h1>Posts on this site</h1>
                <input id="search" type="search" placeholder="Search posts">
            </div>
            <div id="page-error" class="banner hidden"></div>
            <div id="list" class="loading">Loading posts…</div>
        </main>
    </div>

    <div id="overlay" class="overlay hidden"></div>

    <script>
        const listEl = document.getElementById('list');
        const overlay = document.getElementById('overlay');
        const pageError = document.getElementById('page-error');
        const searchEl = document.getElementById('search');
        const metaEl = document.getElementById('meta');

        let blogs = [];
        let sites = [];
        let meta = null;
        let elapsedTimer = null;

        function esc(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function hueFor(title) {
            const palette = [258, 292, 330, 210, 188, 24];
            let n = 0;
            const text = String(title || 'post');
            for (let i = 0; i < text.length; i += 1) n = (n * 33 + text.charCodeAt(i)) >>> 0;
            return palette[n % palette.length];
        }

        function preview(text, max = 140) {
            const t = String(text ?? '').replace(/\s+/g, ' ').trim();
            if (!t) return '—';
            return t.length <= max ? t : t.slice(0, max) + '…';
        }

        function formatDate(value) {
            if (!value) return '—';
            const d = new Date(String(value).replace(' ', 'T'));
            return Number.isNaN(d.getTime()) ? value : d.toLocaleDateString('en-IN');
        }

        function showBanner(message, kind) {
            pageError.textContent = message;
            pageError.className = 'banner';
            pageError.style.background = '';
            pageError.style.color = '';
            pageError.style.borderColor = '';
            if (kind === 'ok') {
                pageError.style.background = '#eef8f4';
                pageError.style.color = '#0a524f';
                pageError.style.borderColor = '#cfe6df';
            }
            pageError.classList.remove('hidden');
        }

        function showPageError(message) {
            showBanner(message, 'error');
        }

        function clearPageError() {
            pageError.classList.add('hidden');
            pageError.textContent = '';
        }

        function selectedSite() {
            const id = document.getElementById('site-select').value;
            return sites.find((site) => site.id === id) || null;
        }

        async function api(type, body) {
            const payload = Object.assign({ site_id: document.getElementById('site-select')?.value || '' }, body || {});
            const res = await fetch('api.php?type=' + encodeURIComponent(type), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            let json;
            try {
                json = await res.json();
            } catch (err) {
                throw new Error('The server returned an unreadable response.');
            }
            if (json.status !== 'success') {
                throw new Error(json.message || 'Request failed');
            }
            return json;
        }

        function filtered() {
            const q = searchEl.value.trim().toLowerCase();
            if (!q) return blogs;
            return blogs.filter((item) =>
                String(item.title || '').toLowerCase().includes(q) ||
                String(item.body || '').toLowerCase().includes(q)
            );
        }

        function renderMeta() {
            if (!meta) {
                metaEl.innerHTML = '';
                return;
            }
            const gemini = meta.gemini_configured
                ? `<span class="chip ok">Gemini ${esc(meta.model)}</span>`
                : `<span class="chip bad">Gemini key missing</span>`;
            const images = meta.gemini_configured
                ? `<span class="chip ok">Pictures created by Gemini</span>`
                : '';
            const dbName = selectedSite()?.database || '';
            const dbChip = dbName ? `<span class="chip">${esc(dbName)}.blogs</span>` : '';
            metaEl.innerHTML = `${dbChip}${gemini}${images}`;
        }

        function renderList() {
            const rows = filtered();
            if (blogs.length === 0) {
                listEl.className = 'empty';
                listEl.textContent = 'No posts yet.';
                return;
            }
            if (rows.length === 0) {
                listEl.className = 'empty';
                listEl.textContent = 'No posts match your search.';
                return;
            }
            listEl.className = 'posts';
            listEl.innerHTML = rows.map((item) => `
                <article class="post-card" style="--hue: ${hueFor(item.title)}">
                    <div class="post-art">${item.imagePreview
                        ? `<img src="${esc(item.imagePreview)}" alt="">`
                        : ''}</div>
                    <div class="post-copy">
                        <p class="post-date">${esc(formatDate(item.createdDate))}</p>
                        <h2>${esc(item.title)}</h2>
                        <p class="post-excerpt">${esc(preview(item.body))}</p>
                        <div class="row-actions">
                            <button class="icon-btn" type="button" data-edit="${item.id}">Edit</button>
                            <button class="icon-btn danger-text" type="button" data-delete="${item.id}">Delete</button>
                        </div>
                    </div>
                </article>`).join('');
        }

        function closeModal() {
            if (elapsedTimer) {
                clearInterval(elapsedTimer);
                elapsedTimer = null;
            }
            overlay.classList.add('hidden');
            overlay.innerHTML = '';
        }

        function openModal(html) {
            overlay.innerHTML = `<div class="modal" role="dialog">${html}</div>`;
            overlay.classList.remove('hidden');
        }

        function fieldError(message) {
            const box = overlay.querySelector('[data-error]');
            if (!box) return;
            if (!message) {
                box.classList.add('hidden');
                box.textContent = '';
                return;
            }
            box.textContent = message;
            box.classList.remove('hidden');
        }

        function openTopic() {
            openModal(`
                <h2>Add new blog</h2>
                <p class="hint">This post will be published on <strong>${esc(selectedSite()?.name || 'the selected site')}</strong>. Gemini writes it for that site and creates a picture from the topic.</p>
                <div class="banner hidden" data-error></div>
                <form id="topic-form">
                    <div class="field">
                        <label for="topic">Blog topic</label>
                        <input id="topic" type="text" maxlength="200" placeholder="e.g. How to keep sourdough starter alive in hot weather" required>
                    </div>
                    <div class="field">
                        <label for="audience">Readers (optional)</label>
                        <input id="audience" type="text" maxlength="200" placeholder="e.g. home bakers, new parents, local football fans">
                    </div>
                    <div class="modal-foot">
                        <button class="ghost" type="button" data-close>Cancel</button>
                        <button class="primary" type="submit">Generate blog</button>
                    </div>
                </form>
            `);
            overlay.querySelector('#topic-form').addEventListener('submit', (event) => {
                event.preventDefault();
                const site = selectedSite();
                const topic = overlay.querySelector('#topic').value.trim();
                const audience = overlay.querySelector('#audience').value.trim();
                if (!site) {
                    fieldError('Set up and select a site first');
                    return;
                }
                if (topic.length < 3) {
                    fieldError('Topic must be at least 3 characters');
                    return;
                }
                generate(site.name, topic, audience);
            });
        }

        async function generate(site, topic, audience) {
            openModal(`
                <h2>Generating blog…</h2>
                <div class="center">
                    <div class="spinner"></div>
                    <p>Writing a post for “${esc(site)}” on “${esc(topic)}” and creating a picture.</p>
                    <p class="hint">This usually takes 15–60 seconds. Elapsed: <span id="elapsed">0</span>s</p>
                </div>
            `);
            let seconds = 0;
            elapsedTimer = setInterval(() => {
                seconds += 1;
                const node = document.getElementById('elapsed');
                if (node) node.textContent = String(seconds);
            }, 1000);
            try {
                const json = await api('generate', { site, topic, audience });
                if (elapsedTimer) clearInterval(elapsedTimer);
                openReview(json.data);
            } catch (err) {
                if (elapsedTimer) clearInterval(elapsedTimer);
                openTopic();
                const topicInput = overlay.querySelector('#topic');
                const audienceInput = overlay.querySelector('#audience');
                if (topicInput) topicInput.value = topic;
                if (audienceInput) audienceInput.value = audience || '';
                fieldError(err.message || 'Failed to generate blog.');
            }
        }

        function openReview(draft) {
            openModal(`
                <h2>Review generated blog</h2>
                <p class="hint">Edit if needed, then post. ${draft.model_used ? 'Model: ' + esc(draft.model_used) + '.' : ''} ${draft.word_count ? esc(draft.word_count) + ' words.' : ''}</p>
                ${draft.grounded === false ? '<p class="hint">Google Search quota was full, so this draft was written without live web search.</p>' : ''}
                <div class="banner hidden" data-error></div>
                ${draft.imagePreview
                    ? `<img class="cover" src="${esc(draft.imagePreview)}" alt="Picture created for this topic"><p class="hint">Picture created for this topic${draft.image_model ? ' · ' + esc(draft.image_model) : ''}.</p>`
                    : `<div class="banner">${esc(draft.image_error || 'No picture was created.')}</div>`}
                <div class="field" style="margin-top:14px">
                    <label for="draft-title">Title</label>
                    <input id="draft-title" type="text" maxlength="255" value="${esc(draft.title)}">
                </div>
                <div class="field">
                    <label for="draft-heading">Heading</label>
                    <input id="draft-heading" type="text" maxlength="255" value="${esc(draft.heading || draft.title)}">
                </div>
                ${draft.meta_description ? `<p class="hint"><strong>SEO summary.</strong> ${esc(draft.meta_description)}</p>` : ''}
                <div class="field">
                    <label for="draft-body">Content</label>
                    <textarea id="draft-body">${esc(draft.body)}</textarea>
                </div>
                <input id="draft-image" type="hidden" value="${esc(draft.imageUrl || '')}">
                <input id="draft-source" type="hidden" value="${esc(draft.source || 'AI-generated via Gemini')}">
                <div class="modal-foot">
                    <button class="ghost" type="button" id="back-topic">Back</button>
                    <button class="ghost" type="button" data-close>Cancel</button>
                    <button class="primary" type="button" id="post-blog">Post to ${esc(selectedSite()?.name || 'site')}</button>
                </div>
            `);
            overlay.querySelector('#back-topic').addEventListener('click', openTopic);
            overlay.querySelector('#post-blog').addEventListener('click', postDraft);
        }

        async function postDraft() {
            const title = overlay.querySelector('#draft-title').value.trim();
            const heading = overlay.querySelector('#draft-heading').value.trim();
            const body = overlay.querySelector('#draft-body').value.trim();
            if (!title || !body) {
                fieldError('Title and content are required.');
                return;
            }
            const button = overlay.querySelector('#post-blog');
            button.disabled = true;
            button.textContent = 'Posting…';
            try {
                const json = await api('post', {
                    title,
                    heading: heading || title,
                    body,
                    imageUrl: overlay.querySelector('#draft-image').value.trim(),
                    source: overlay.querySelector('#draft-source').value.trim(),
                });
                closeModal();
                await load();
                if (json.data?.image_error) {
                    showPageError(json.data.image_error);
                }
            } catch (err) {
                button.disabled = false;
                button.textContent = 'Post to ' + (selectedSite()?.name || 'site');
                fieldError(err.message || 'Failed to post blog.');
            }
        }

        function openForm(item) {
            const editing = Boolean(item);
            openModal(`
                <h2>${editing ? 'Edit post' : 'Write a post'}</h2>
                <div class="banner hidden" data-error></div>
                <div class="field">
                    <label for="form-title">Topic</label>
                    <input id="form-title" type="text" maxlength="255" value="${esc(item?.title || '')}">
                </div>
                <div class="field">
                    <label for="form-heading">Heading</label>
                    <input id="form-heading" type="text" maxlength="255" value="${esc(item?.heading || '')}">
                </div>
                <div class="field">
                    <label for="form-body">Content</label>
                    <textarea id="form-body">${esc(item?.body || '')}</textarea>
                </div>
                ${editing && item?.imagePreview
                    ? `<img class="cover" src="${esc(item.imagePreview)}" alt="">`
                    : `<p class="hint">${editing ? 'The existing picture stays with this post.' : 'A picture is created from the topic when you save.'}</p>`}
                <div class="modal-foot">
                    <button class="ghost" type="button" data-close>Cancel</button>
                    <button class="primary" type="button" id="save-form">${editing ? 'Save changes' : 'Save'}</button>
                </div>
            `);
            overlay.querySelector('#save-form').addEventListener('click', async () => {
                const title = overlay.querySelector('#form-title').value.trim();
                const body = overlay.querySelector('#form-body').value.trim();
                const heading = overlay.querySelector('#form-heading').value.trim();
                if (!title || !body) {
                    fieldError('Topic and content are required.');
                    return;
                }
                const button = overlay.querySelector('#save-form');
                button.disabled = true;
                button.textContent = editing ? 'Saving…' : 'Creating picture…';
                try {
                    if (editing) {
                        await api('edit', {
                            id: item.id,
                            title,
                            heading: heading || title,
                            body,
                            source: item.source || '',
                        });
                    } else {
                        await api('add', { title, heading: heading || title, body });
                    }
                    closeModal();
                    await load();
                } catch (err) {
                    button.disabled = false;
                    fieldError(err.message || 'Save failed.');
                }
            });
        }

        function openDelete(item) {
            openModal(`
                <h2>Delete post?</h2>
                <p>Delete <strong>${esc(item.title)}</strong>? This removes it from ${esc(selectedSite()?.name || 'the selected site')}.</p>
                <div class="banner hidden" data-error></div>
                <div class="modal-foot">
                    <button class="ghost" type="button" data-close>Cancel</button>
                    <button class="danger" type="button" id="confirm-delete">Delete</button>
                </div>
            `);
            overlay.querySelector('#confirm-delete').addEventListener('click', async () => {
                const button = overlay.querySelector('#confirm-delete');
                button.disabled = true;
                try {
                    await api('delete', { id: item.id });
                    closeModal();
                    await load();
                } catch (err) {
                    button.disabled = false;
                    fieldError(err.message || 'Delete failed.');
                }
            });
        }

        function renderSites() {
            const select = document.getElementById('site-select');
            const saved = localStorage.getItem('blogstudio-site');
            select.innerHTML = sites.map((site) =>
                `<option value="${esc(site.id)}">${esc(site.name)} (${esc(site.database)})</option>`
            ).join('');
            if (!sites.length) {
                select.innerHTML = '<option value="">No site set up</option>';
                return;
            }
            if (saved && sites.some((site) => site.id === saved)) {
                select.value = saved;
            } else {
                localStorage.removeItem('blogstudio-site');
            }
        }

        function openSetup() {
            openModal(`
                <h2>Set up a site</h2>
                <p class="hint">Enter the site name and the MySQL database that website already reads. Posts go into that database’s blogs table. If the table is missing, it is created.</p>
                <div class="banner hidden" data-error></div>
                <div class="field">
                    <label for="setup-name">Site name</label>
                    <input id="setup-name" type="text" maxlength="120" placeholder="e.g. Northwind Journal">
                </div>
                <div class="field">
                    <label for="setup-database">Database name</label>
                    <input id="setup-database" type="text" maxlength="64" placeholder="e.g. northwind">
                </div>
                <div class="field">
                    <label for="setup-website">Where it appears (optional)</label>
                    <input id="setup-website" type="text" maxlength="200" placeholder="e.g. http://localhost:5173">
                </div>
                <div class="modal-foot">
                    <button class="ghost" type="button" data-close>Cancel</button>
                    <button class="primary" type="button" id="save-site">Save site</button>
                </div>
            `);
            overlay.querySelector('#save-site').addEventListener('click', async () => {
                const name = overlay.querySelector('#setup-name').value.trim();
                const database = overlay.querySelector('#setup-database').value.trim();
                const website = overlay.querySelector('#setup-website').value.trim();
                if (!name || !database) {
                    fieldError('Site name and database name are required.');
                    return;
                }
                const button = overlay.querySelector('#save-site');
                button.disabled = true;
                try {
                    const json = await api('sites_save', { name, database, website });
                    closeModal();
                    await refreshSites(json.data.site.id);
                    showBanner(json.message, 'ok');
                } catch (err) {
                    button.disabled = false;
                    fieldError(err.message || 'Could not save the site.');
                }
            });
        }

        async function refreshSites(selectId) {
            const json = await api('sites');
            sites = json.data.sites || [];
            if (selectId) {
                localStorage.setItem('blogstudio-site', selectId);
            }
            renderSites();
            await load();
        }

        async function load() {
            clearPageError();
            const site = selectedSite();
            if (!site) {
                blogs = [];
                metaEl.innerHTML = '';
                listEl.className = 'empty';
                listEl.innerHTML = `
                    <div class="steps">
                        <p><strong>Add a website</strong></p>
                        <ol>
                            <li>Click <strong>Set up a site</strong>.</li>
                            <li>Enter the site name and the MySQL database that website already reads.</li>
                            <li>Select that site, then generate or write the post and click <strong>Post</strong>.</li>
                        </ol>
                    </div>`;
                return;
            }
            try {
                const [metaJson, listJson] = await Promise.all([
                    api('meta'),
                    api('list'),
                ]);
                meta = metaJson.data;
                blogs = listJson.data.blogs || [];
                renderMeta();
                renderList();
            } catch (err) {
                listEl.className = 'empty';
                listEl.textContent = 'Could not load posts.';
                showPageError(err.message || 'Could not load posts.');
            }
        }

        document.getElementById('btn-add').addEventListener('click', () => {
            if (!selectedSite()) {
                openSetup();
                return;
            }
            openTopic();
        });
        document.getElementById('btn-manual').addEventListener('click', () => {
            if (!selectedSite()) {
                openSetup();
                return;
            }
            openForm(null);
        });
        document.getElementById('btn-setup').addEventListener('click', openSetup);
        document.getElementById('site-select').addEventListener('change', () => {
            const site = selectedSite();
            if (site) localStorage.setItem('blogstudio-site', site.id);
            load();
        });
        searchEl.addEventListener('input', renderList);
        listEl.addEventListener('click', (event) => {
            const editId = event.target.closest('[data-edit]')?.getAttribute('data-edit');
            const deleteId = event.target.closest('[data-delete]')?.getAttribute('data-delete');
            if (editId) {
                const item = blogs.find((row) => String(row.id) === String(editId));
                if (item) openForm(item);
            }
            if (deleteId) {
                const item = blogs.find((row) => String(row.id) === String(deleteId));
                if (item) openDelete(item);
            }
        });
        overlay.addEventListener('click', (event) => {
            if (event.target === overlay || event.target.closest('[data-close]')) {
                closeModal();
            }
        });

        refreshSites().catch((err) => {
            listEl.className = 'empty';
            listEl.textContent = 'Could not load sites.';
            showPageError(err.message || 'Could not load sites.');
        });
    </script>
</body>
</html>
