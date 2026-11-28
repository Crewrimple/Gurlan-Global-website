/* Gurlan Global Mail — webmail client (vanilla JS, no build step). */
(function () {
    'use strict';

    const WM = window.WM || {};
    const t = WM.t || {};
    const $ = (selector, root) => (root || document).querySelector(selector);
    const $$ = (selector, root) => Array.from((root || document).querySelectorAll(selector));

    const FOLDER_ICONS = { inbox: '▣', sent: '➤', drafts: '✎', spam: '⚠', trash: '🗑', archive: '▤', templates: '❏' };

    const state = {
        folders: [],
        folder: 'inbox',
        page: 1,
        pages: 1,
        total: 0,
        q: '',
        filter: '',
        messages: [],
        selected: new Set(),
        openUid: null,
        message: null,
        loadingList: 0,
        composeOpen: false,
        attachments: [],
        pollTimer: null,
        cache: new Map(),
        prefetching: new Set(),
    };

    const el = {
        root: $('[data-wm]'),
        side: $('[data-side]'),
        sideBackdrop: $('[data-side-backdrop]'),
        folders: $('[data-folders]'),
        folderTitle: $('[data-folder-title]'),
        search: $('[data-search]'),
        filters: $$('[data-filter]'),
        bulk: $('[data-bulk]'),
        bulkCount: $('[data-bulk-count]'),
        messages: $('[data-messages]'),
        pager: $('[data-pager]'),
        pageLabel: $('[data-page-label]'),
        readEmpty: $('[data-read-empty]'),
        message: $('[data-message]'),
        compose: $('[data-compose]'),
        composeBackdrop: $('[data-compose-backdrop]'),
        composeForm: $('[data-compose-form]'),
        composeTitle: $('[data-compose-title]'),
        composeFiles: $('[data-compose-files]'),
        composeDrop: $('[data-compose-drop]'),
        composeAttach: $('[data-compose-attach]'),
        composeSend: $('[data-compose-send]'),
        toasts: $('[data-toasts]'),
    };

    // ── Helpers ──────────────────────────────────────────────────────────

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function initials(name, email) {
        const source = (name || email || '?').trim();
        const parts = source.split(/\s+/).filter(Boolean);
        return ((parts[0] || '?')[0] + (parts[1] ? parts[1][0] : '')).toUpperCase();
    }

    function hue(text) {
        let hash = 0;
        for (let i = 0; i < text.length; i++) hash = (hash * 31 + text.charCodeAt(i)) % 360;
        return hash;
    }

    function pad(value) {
        return String(value).padStart(2, '0');
    }

    function formatDate(iso, long) {
        if (!iso) return '';
        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) return '';
        const dmy = `${pad(date.getDate())}.${pad(date.getMonth() + 1)}.${date.getFullYear()}`;
        const hm = `${pad(date.getHours())}:${pad(date.getMinutes())}`;
        if (long) return `${dmy} ${hm}:${pad(date.getSeconds())}`;
        const now = new Date();
        if (date.toDateString() === now.toDateString()) return hm;
        const yesterday = new Date(now); yesterday.setDate(now.getDate() - 1);
        if (date.toDateString() === yesterday.toDateString()) return t.yesterday || 'Yesterday';
        if (date.getFullYear() === now.getFullYear()) return `${pad(date.getDate())}.${pad(date.getMonth() + 1)}`;
        return dmy;
    }

    function formatSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(0) + ' KB';
        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    function folderName(folder) {
        return folder.system && t[folder.key] ? t[folder.key] : folder.name;
    }

    function currentFolder() {
        return state.folders.find((folder) => folder.key === state.folder) || null;
    }

    function toast(message, kind, action) {
        const node = document.createElement('div');
        node.className = 'wm-toast' + (kind ? ' is-' + kind : '');
        node.textContent = message;

        if (action) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = action.label;
            button.addEventListener('click', () => { action.onClick(); dismiss(); });
            node.appendChild(button);
        }

        el.toasts.appendChild(node);
        requestAnimationFrame(() => node.classList.add('is-in'));
        const timer = setTimeout(dismiss, action ? 8000 : 3600);

        function dismiss() {
            clearTimeout(timer);
            node.classList.remove('is-in');
            setTimeout(() => node.remove(), 350);
        }
    }

    async function showSentMessage(subject) {
        if (!state.folders.some((folder) => folder.key === 'sent')) return;
        state.folder = 'sent';
        state.page = 1;
        state.q = '';
        state.filter = '';
        el.search.value = '';
        el.filters.forEach((item) => item.classList.toggle('is-active', item.dataset.filter === ''));
        state.selected.clear();
        renderFolders();
        closeReader();
        closeSide();
        await loadMessages(false, true);
        const match = state.messages.find((item) => (item.subject || '') === (subject || t.no_subject)) || state.messages[0];
        if (match) openMessage(match.uid);
    }

    async function api(path, options) {
        const opts = Object.assign({ headers: {} }, options || {});
        opts.headers = Object.assign({ 'X-CSRF-TOKEN': WM.csrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, opts.headers);
        opts.credentials = 'same-origin';

        if (opts.json) {
            opts.body = JSON.stringify(opts.json);
            opts.headers['Content-Type'] = 'application/json';
            delete opts.json;
        }

        const response = await fetch(WM.routes.api + path, opts);
        let payload = null;
        try { payload = await response.json(); } catch (error) { payload = null; }

        if (response.status === 401) {
            window.location.href = (payload && payload.login) || WM.routes.login;
            throw new Error(t.session_expired || 'Session expired');
        }

        if (!response.ok) {
            const message = payload && (payload.message || (payload.errors && Object.values(payload.errors).flat()[0]));
            throw new Error(message || t.generic_error || 'Error');
        }

        return payload;
    }

    // ── Folders ──────────────────────────────────────────────────────────

    async function loadFolders(quiet, fresh) {
        try {
            const data = await api('/folders' + (fresh ? '?fresh=1' : ''));
            state.folders = data.folders || [];
            if (!currentFolder() && state.folders.length) state.folder = state.folders[0].key;
            renderFolders();
        } catch (error) {
            if (!quiet) toast(error.message, 'error');
        }
    }

    function renderFolders() {
        el.folders.innerHTML = state.folders.map((folder, index) => `
            <button type="button" class="wm-folder ${folder.key === state.folder ? 'is-active' : ''}" data-folder="${escapeHtml(folder.key)}" style="--i:${index}">
                <i aria-hidden="true">${FOLDER_ICONS[folder.key] || '▫'}</i>
                <span>${escapeHtml(folderName(folder))}</span>
                ${folder.unread ? `<b>${folder.unread}</b>` : ''}
            </button>`).join('');
        const active = currentFolder();
        el.folderTitle.textContent = active ? folderName(active) : '';
        document.title = (active ? folderName(active) + (active.unread ? ' (' + active.unread + ')' : '') : '') + ' — ' + (t.brand || 'Mail');
    }

    function selectFolder(key) {
        if (state.folder === key) { loadMessages(); return; }
        state.folder = key;
        state.page = 1;
        state.selected.clear();
        state.openUid = null;
        renderFolders();
        closeReader();
        loadMessages();
        closeSide();
    }

    // ── Message list ─────────────────────────────────────────────────────

    function applyList(data) {
        state.messages = data.messages || [];
        state.total = data.total || 0;
        state.pages = data.pages || 1;
        state.page = data.page || 1;
        renderMessages();
    }

    async function loadMessages(quiet, fresh) {
        const token = ++state.loadingList;
        if (!quiet) el.messages.innerHTML = '<div class="wm-skeleton-list"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>';

        const params = new URLSearchParams({ page: state.page, q: state.q, filter: state.filter });
        if (fresh) { params.set('fresh', '1'); state.cache.clear(); }

        try {
            const data = await api('/folders/' + encodeURIComponent(state.folder) + '/messages?' + params.toString());
            if (token !== state.loadingList) return;
            applyList(data);
        } catch (error) {
            if (token !== state.loadingList) return;
            el.messages.innerHTML = `<div class="wm-empty"><span>!</span><h3>${escapeHtml(error.message)}</h3></div>`;
        }
    }

    /** Folders + first page over one server round trip. */
    async function loadBootstrap(quiet, fresh) {
        const token = ++state.loadingList;
        if (!quiet) el.messages.innerHTML = '<div class="wm-skeleton-list"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>';
        if (fresh) state.cache.clear();

        try {
            const data = await api('/bootstrap?folder=' + encodeURIComponent(state.folder) + (fresh ? '&fresh=1' : ''));
            state.folders = data.folders || [];
            if (!currentFolder() && state.folders.length) state.folder = state.folders[0].key;
            renderFolders();
            if (token !== state.loadingList) return;
            applyList(data.list || {});
        } catch (error) {
            if (token !== state.loadingList) return;
            el.messages.innerHTML = `<div class="wm-empty"><span>!</span><h3>${escapeHtml(error.message)}</h3></div>`;
        }
    }

    function renderMessages() {
        if (!state.messages.length) {
            el.messages.innerHTML = `<div class="wm-empty"><span aria-hidden="true">${state.q ? '⌕' : '✉'}</span><h3>${escapeHtml(state.q ? t.no_results : t.empty_folder)}</h3>${state.q ? '' : `<p>${escapeHtml(t.empty_folder_text)}</p>`}</div>`;
            el.pager.hidden = true;
            renderBulk();
            return;
        }

        const me = (WM.account && WM.account.email) || '';
        const outgoing = ['sent', 'drafts'].includes(state.folder);

        el.messages.innerHTML = state.messages.map((message, index) => {
            const person = outgoing && message.to && message.to.length ? message.to[0] : message.from;
            const name = person.name || person.email || '—';
            const label = outgoing && message.to && message.to.length > 1 ? name + ' +' + (message.to.length - 1) : name;
            return `
            <article class="wm-row ${message.seen ? '' : 'is-unread'} ${message.uid === state.openUid ? 'is-open' : ''} ${state.selected.has(message.uid) ? 'is-selected' : ''}" data-uid="${message.uid}" style="--i:${index}">
                <label class="wm-row-check"><input type="checkbox" data-select="${message.uid}" ${state.selected.has(message.uid) ? 'checked' : ''}><i></i></label>
                <div class="wm-row-avatar" style="--h:${hue(person.email || name)}">${escapeHtml(initials(person.name, person.email))}</div>
                <div class="wm-row-main">
                    <div class="wm-row-top">
                        <strong title="${escapeHtml(person.email)}">${escapeHtml(label)}</strong>
                        <time>${escapeHtml(formatDate(message.date))}</time>
                    </div>
                    <div class="wm-row-subject">
                        ${message.answered ? '<i class="wm-row-flag" title="↩">↩</i>' : ''}
                        <span>${escapeHtml(message.subject || t.no_subject)}</span>
                        ${message.attachments ? '<i class="wm-row-clip" aria-hidden="true">📎</i>' : ''}
                    </div>
                </div>
                <button type="button" class="wm-star ${message.flagged ? 'is-on' : ''}" data-star="${message.uid}" aria-label="${escapeHtml(message.flagged ? t.unstar : t.star)}">${message.flagged ? '★' : '☆'}</button>
            </article>`;
        }).join('');

        el.pager.hidden = state.pages <= 1;
        el.pageLabel.textContent = `${t.page} ${state.page} ${t.of} ${state.pages} · ${state.total} ${t.messages_count}`;
        $('[data-page="prev"]').disabled = state.page <= 1;
        $('[data-page="next"]').disabled = state.page >= state.pages;
        renderBulk();
    }

    function renderBulk() {
        const count = state.selected.size;
        el.bulk.hidden = count === 0;
        el.bulkCount.textContent = count ? `${count} ${t.selected}` : '';
        const deleteButton = $('[data-bulk="delete"]');
        if (deleteButton) deleteButton.title = ['trash', 'spam'].includes(state.folder) ? t.delete_forever : t.delete;
    }

    function patchRow(uid, changes) {
        const message = state.messages.find((item) => item.uid === uid);
        if (message) Object.assign(message, changes);
        const row = $(`.wm-row[data-uid="${uid}"]`);
        if (!row) return;
        if ('seen' in changes) row.classList.toggle('is-unread', !changes.seen);
        if ('flagged' in changes) {
            const star = $('[data-star]', row);
            star.classList.toggle('is-on', changes.flagged);
            star.textContent = changes.flagged ? '★' : '☆';
        }
    }

    // ── Reader ───────────────────────────────────────────────────────────

    function cacheKey(uid, allowImages) {
        return state.folder + ':' + uid + ':' + (allowImages === false ? 0 : 1);
    }

    async function prefetchMessage(uid) {
        const key = cacheKey(uid);
        if (state.cache.has(key) || state.prefetching.has(key)) return;
        state.prefetching.add(key);
        try {
            const data = await api('/folders/' + encodeURIComponent(state.folder) + '/messages/' + uid + '?peek=1');
            state.cache.set(key, data.message);
        } catch (error) { /* prefetch is best-effort */ } finally {
            state.prefetching.delete(key);
        }
    }

    async function openMessage(uid, allowImages) {
        state.openUid = uid;
        $$('.wm-row').forEach((row) => row.classList.toggle('is-open', Number(row.dataset.uid) === uid));
        el.root.classList.add('is-reading');
        el.readEmpty.hidden = true;
        el.message.hidden = false;

        const key = cacheKey(uid, allowImages);
        const cached = state.cache.get(key);
        const row = state.messages.find((item) => item.uid === uid);

        if (cached) {
            state.message = cached;
            renderMessage(cached);
        } else {
            el.message.innerHTML = '<div class="wm-skeleton-message"><i></i><i></i><i></i></div>';
        }

        try {
            const data = await api('/folders/' + encodeURIComponent(state.folder) + '/messages/' + uid + (allowImages === false ? '?images=0' : ''));
            state.cache.set(key, data.message);
            if (state.openUid !== uid) return;
            if (!cached) {
                state.message = data.message;
                renderMessage(data.message);
            } else {
                state.message = data.message;
            }
            if (row && !row.seen && data.message.seen) {
                patchRow(uid, { seen: true });
                bumpUnread(-1);
            }
        } catch (error) {
            if (!cached) el.message.innerHTML = `<div class="wm-empty"><span>!</span><h3>${escapeHtml(error.message)}</h3></div>`;
        }
    }

    function bumpUnread(delta) {
        const folder = currentFolder();
        if (!folder) return;
        folder.unread = Math.max(0, (folder.unread || 0) + delta);
        renderFolders();
    }

    function addressList(list) {
        return (list || []).map((address) => `<span title="${escapeHtml(address.email)}">${escapeHtml(address.name || address.email)}</span>`).join(', ');
    }

    function renderMessage(message) {
        const from = message.from || {};
        const attachmentsHtml = (message.attachments || []).map((attachment) => `
            <a class="wm-attachment" href="${WM.routes.attachment}/${encodeURIComponent(state.folder)}/messages/${message.uid}/attachments/${attachment.index}" target="_blank" rel="noopener">
                <i aria-hidden="true">${attachment.type.startsWith('image/') ? '🖼' : attachment.type === 'application/pdf' ? '📄' : '📎'}</i>
                <span><strong>${escapeHtml(attachment.name)}</strong><small>${formatSize(attachment.size)}</small></span>
            </a>`).join('');

        const inTrash = ['trash', 'spam'].includes(state.folder);

        el.message.innerHTML = `
            <header class="wm-message-head">
                <button type="button" class="wm-icon-btn wm-back-btn" data-action="back" aria-label="back">←</button>
                <h2>${escapeHtml(message.subject || t.no_subject)}</h2>
                <div class="wm-message-tools">
                    <button type="button" class="wm-icon-btn" data-action="reply" title="${escapeHtml(t.reply)}">↩</button>
                    <button type="button" class="wm-icon-btn" data-action="reply-all" title="${escapeHtml(t.reply_all)}">↩↩</button>
                    <button type="button" class="wm-icon-btn" data-action="forward" title="${escapeHtml(t.forward)}">↪</button>
                    <button type="button" class="wm-icon-btn ${message.flagged ? 'is-on' : ''}" data-action="star" title="${escapeHtml(message.flagged ? t.unstar : t.star)}">${message.flagged ? '★' : '☆'}</button>
                    <button type="button" class="wm-icon-btn" data-action="unread" title="${escapeHtml(t.mark_unread)}">●</button>
                    <select class="wm-move" data-action="move" aria-label="${escapeHtml(t.move_to)}">
                        <option value="">${escapeHtml(t.move_to)}</option>
                        ${state.folders.filter((folder) => folder.key !== state.folder).map((folder) => `<option value="${escapeHtml(folder.key)}">${escapeHtml(folderName(folder))}</option>`).join('')}
                    </select>
                    <button type="button" class="wm-icon-btn is-danger" data-action="delete" title="${escapeHtml(inTrash ? t.delete_forever : t.delete)}">🗑</button>
                </div>
            </header>
            <div class="wm-message-meta">
                <div class="wm-row-avatar is-large" style="--h:${hue(from.email || '')}">${escapeHtml(initials(from.name, from.email))}</div>
                <div class="wm-message-people">
                    <strong>${escapeHtml(from.name || from.email)}</strong> <small>&lt;${escapeHtml(from.email)}&gt;</small>
                    <div><b>${escapeHtml(t.to)}:</b> ${addressList(message.to) || '—'}</div>
                    ${message.cc && message.cc.length ? `<div><b>${escapeHtml(t.cc)}:</b> ${addressList(message.cc)}</div>` : ''}
                </div>
                <time>${escapeHtml(formatDate(message.date, true))}</time>
            </div>
            ${message.has_remote_images ? `<div class="wm-images-banner"><span>${escapeHtml(t.images_blocked)}</span><button type="button" data-action="show-images">${escapeHtml(t.show_images)}</button></div>` : ''}
            <div class="wm-message-body"><iframe title="message" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" data-body-frame></iframe></div>
            ${attachmentsHtml ? `<section class="wm-attachments"><h3>${escapeHtml(t.attachments)} · ${message.attachments.length}</h3><div>${attachmentsHtml}</div></section>` : ''}
            <footer class="wm-message-foot">
                <button type="button" class="wm-btn wm-btn-primary" data-action="reply">↩ ${escapeHtml(t.reply)}</button>
                <button type="button" class="wm-btn wm-btn-ghost" data-action="forward">↪ ${escapeHtml(t.forward)}</button>
            </footer>`;

        const frame = $('[data-body-frame]', el.message);
        frame.srcdoc = `<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>
            html,body{margin:0;padding:0}
            body{font:15px/1.6 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#171717;padding:4px 2px 12px;word-wrap:break-word;overflow-wrap:anywhere}
            img{max-width:100%;height:auto} img[data-blocked-src]{display:inline-block;min-width:24px;min-height:24px;background:#eef2f0;border:1px dashed #c9d3ce}
            table{max-width:100%!important} a{color:#0d3e29} blockquote{margin:8px 0;padding-left:12px;border-left:3px solid #d5ded9;color:#555}
            pre{white-space:pre-wrap}
        </style></head><body>${message.html || ''}</body></html>`;
        frame.addEventListener('load', () => resizeFrame(frame));
        requestAnimationFrame(() => el.message.classList.add('is-in'));
    }

    function resizeFrame(frame) {
        try {
            const body = frame.contentDocument && frame.contentDocument.body;
            if (!body) return;
            frame.style.height = Math.max(120, body.scrollHeight + 24) + 'px';
            Array.from(frame.contentDocument.images).forEach((image) => image.addEventListener('load', () => {
                frame.style.height = Math.max(120, body.scrollHeight + 24) + 'px';
            }));
        } catch (error) { /* cross-origin guard */ }
    }

    function closeReader() {
        state.openUid = null;
        state.message = null;
        el.message.hidden = true;
        el.message.classList.remove('is-in');
        el.message.innerHTML = '';
        el.readEmpty.hidden = false;
        el.root.classList.remove('is-reading');
        $$('.wm-row.is-open').forEach((row) => row.classList.remove('is-open'));
    }

    // ── Actions on messages ──────────────────────────────────────────────

    async function setFlags(uids, changes) {
        try {
            await api('/folders/' + encodeURIComponent(state.folder) + '/flags', { method: 'POST', json: Object.assign({ uids }, changes) });
            uids.forEach((uid) => {
                state.cache.delete(cacheKey(uid));
                const before = state.messages.find((item) => item.uid === uid);
                if (before && 'seen' in changes && before.seen !== changes.seen) bumpUnread(changes.seen ? -1 : 1);
                patchRow(uid, changes);
            });
            if (state.message && uids.includes(state.message.uid)) {
                Object.assign(state.message, changes);
                const star = $('[data-action="star"]', el.message);
                if (star && 'flagged' in changes) { star.classList.toggle('is-on', changes.flagged); star.textContent = changes.flagged ? '★' : '☆'; }
            }
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function deleteMessages(uids) {
        const permanent = ['trash', 'spam'].includes(state.folder);
        if (!window.confirm(permanent ? t.confirm_delete_forever : t.confirm_delete)) return;
        try {
            uids.forEach((uid) => { const row = $(`.wm-row[data-uid="${uid}"]`); if (row) row.classList.add('is-leaving'); });
            const data = await api('/folders/' + encodeURIComponent(state.folder) + '/messages', { method: 'DELETE', json: { uids } });
            toast(data.message || t.deleted, 'ok');
            afterRemoval(uids);
        } catch (error) {
            $$('.wm-row.is-leaving').forEach((row) => row.classList.remove('is-leaving'));
            toast(error.message, 'error');
        }
    }

    async function moveMessages(uids, target) {
        try {
            uids.forEach((uid) => { const row = $(`.wm-row[data-uid="${uid}"]`); if (row) row.classList.add('is-leaving'); });
            const data = await api('/folders/' + encodeURIComponent(state.folder) + '/move', { method: 'POST', json: { uids, target } });
            toast(data.message || t.moved, 'ok');
            afterRemoval(uids);
        } catch (error) {
            $$('.wm-row.is-leaving').forEach((row) => row.classList.remove('is-leaving'));
            toast(error.message, 'error');
        }
    }

    function afterRemoval(uids) {
        state.cache.clear();
        state.selected.clear();
        if (state.openUid && uids.includes(state.openUid)) closeReader();
        setTimeout(() => { loadMessages(true); loadFolders(true); }, 260);
    }

    // ── Compose ──────────────────────────────────────────────────────────

    function quoteText(message) {
        const header = `${formatDate(message.date, true)}, ${message.from.name || message.from.email} <${message.from.email}> ${t.wrote}:`;
        const body = (message.text || '').split('\n').map((line) => '> ' + line).join('\n');
        return `\n\n\n${header}\n${body}`;
    }

    function forwardText(message) {
        const to = (message.to || []).map((address) => address.email).join(', ');
        return `\n\n\n---------- ${t.forwarded_message} ----------\n${t.from}: ${message.from.name ? message.from.name + ' <' + message.from.email + '>' : message.from.email}\n${t.date}: ${formatDate(message.date, true)}\n${t.subject}: ${message.subject}\n${t.to}: ${to}\n\n${message.text || ''}`;
    }

    function openCompose(mode, message) {
        const form = el.composeForm;
        form.reset();
        state.attachments = [];
        renderAttachments();
        $$('[data-cc-row]').forEach((row) => { row.hidden = true; });
        form.in_reply_to.value = '';
        form.references.value = '';
        form.reply_folder.value = '';
        form.reply_uid.value = '';

        let title = t.new_message;

        if (mode === 'reply' || mode === 'reply-all') {
            const me = ((WM.account && WM.account.email) || '').toLowerCase();
            const replyTo = (message.reply_to && message.reply_to.length ? message.reply_to : [message.from]).map((address) => address.email);
            form.to.value = replyTo.join(', ');
            if (mode === 'reply-all') {
                const others = [].concat(message.to || [], message.cc || []).map((address) => address.email).filter((email) => email && email.toLowerCase() !== me && !replyTo.includes(email));
                if (others.length) { form.cc.value = Array.from(new Set(others)).join(', '); $$('[data-cc-row]').forEach((row) => { row.hidden = false; }); }
            }
            form.subject.value = /^re:/i.test(message.subject || '') ? message.subject : 'Re: ' + (message.subject || '');
            form.body.value = quoteText(message);
            form.in_reply_to.value = message.message_id || '';
            form.references.value = [message.references, message.message_id].filter(Boolean).join(' ');
            form.reply_folder.value = state.folder;
            form.reply_uid.value = message.uid;
            title = t.reply + ': ' + (message.subject || t.no_subject);
        } else if (mode === 'forward') {
            form.subject.value = /^fwd?:/i.test(message.subject || '') ? message.subject : 'Fwd: ' + (message.subject || '');
            form.body.value = forwardText(message);
            title = t.forward + ': ' + (message.subject || t.no_subject);
        }

        el.composeTitle.textContent = title;
        state.composeOpen = true;
        el.compose.hidden = false;
        el.composeBackdrop.hidden = false;
        el.compose.classList.remove('is-min');
        requestAnimationFrame(() => el.compose.classList.add('is-in'));
        setTimeout(() => (mode ? form.body : form.to).focus(), 220);
        if (mode) { form.body.setSelectionRange(0, 0); }
    }

    function closeCompose() {
        state.composeOpen = false;
        el.compose.classList.remove('is-in');
        el.composeBackdrop.hidden = true;
        setTimeout(() => { el.compose.hidden = true; el.compose.classList.remove('is-min'); }, 260);
    }

    function renderAttachments() {
        el.composeFiles.innerHTML = state.attachments.map((file, index) => `
            <span class="wm-chip"><i aria-hidden="true">📎</i>${escapeHtml(file.name)} <small>${formatSize(file.size)}</small><button type="button" data-remove-file="${index}" aria-label="${escapeHtml(t.remove)}">✕</button></span>`).join('');
    }

    function addFiles(files) {
        Array.from(files || []).forEach((file) => {
            if (file.size > 20 * 1024 * 1024) { toast(t.max_attachment, 'error'); return; }
            if (state.attachments.length >= 10) return;
            state.attachments.push(file);
        });
        renderAttachments();
    }

    function composeFormData() {
        const form = el.composeForm;
        const data = new FormData();
        ['to', 'cc', 'bcc', 'subject', 'body', 'in_reply_to', 'references', 'reply_folder', 'reply_uid'].forEach((name) => {
            if (form[name] && form[name].value !== '') data.append(name, form[name].value);
        });
        state.attachments.forEach((file) => data.append('attachments[]', file, file.name));
        return data;
    }

    async function sendMessage() {
        const button = el.composeSend;
        if (button.classList.contains('is-busy')) return;
        button.classList.add('is-busy');
        $('span', button).textContent = button.dataset.busy;

        try {
            const subject = el.composeForm.subject.value.trim();
            const data = await api('/send', { method: 'POST', body: composeFormData() });
            toast(data.message || t.message_sent, 'ok', { label: t.view_sent, onClick: () => showSentMessage(subject) });
            if (el.composeForm.reply_uid.value) patchRow(Number(el.composeForm.reply_uid.value), { answered: true });
            closeCompose();
            if (state.folder === 'sent') setTimeout(() => loadMessages(true, true), 1200);
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            button.classList.remove('is-busy');
            $('span', button).textContent = button.dataset.label;
        }
    }

    async function saveDraft() {
        try {
            const data = await api('/draft', { method: 'POST', body: composeFormData() });
            toast(data.message || t.draft_saved, 'ok');
            closeCompose();
            if (state.folder === 'drafts') setTimeout(() => loadMessages(true, true), 800);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    // ── Mobile sidebar ───────────────────────────────────────────────────

    function openSide() { el.root.classList.add('is-side-open'); el.sideBackdrop.hidden = false; }
    function closeSide() { el.root.classList.remove('is-side-open'); el.sideBackdrop.hidden = true; }

    // ── Events ───────────────────────────────────────────────────────────

    document.addEventListener('click', (event) => {
        const folderButton = event.target.closest('[data-folder]');
        if (folderButton) { selectFolder(folderButton.dataset.folder); return; }

        const star = event.target.closest('[data-star]');
        if (star) {
            const uid = Number(star.dataset.star);
            const message = state.messages.find((item) => item.uid === uid);
            setFlags([uid], { flagged: !(message && message.flagged) });
            return;
        }

        const row = event.target.closest('.wm-row');
        if (row && !event.target.closest('.wm-row-check')) { openMessage(Number(row.dataset.uid)); return; }

        const removeFile = event.target.closest('[data-remove-file]');
        if (removeFile) { state.attachments.splice(Number(removeFile.dataset.removeFile), 1); renderAttachments(); return; }

        const bulk = event.target.closest('[data-bulk]');
        if (bulk && bulk.dataset.bulk) {
            const uids = Array.from(state.selected);
            switch (bulk.dataset.bulk) {
                case 'read': setFlags(uids, { seen: true }); break;
                case 'unread': setFlags(uids, { seen: false }); break;
                case 'star': setFlags(uids, { flagged: true }); break;
                case 'delete': deleteMessages(uids); break;
                case 'clear': state.selected.clear(); renderMessages(); break;
            }
            return;
        }

        const page = event.target.closest('[data-page]');
        if (page && page.dataset.page) {
            state.page += page.dataset.page === 'next' ? 1 : -1;
            el.messages.scrollTop = 0;
            loadMessages();
            return;
        }

        const action = event.target.closest('[data-action]');
        if (!action || action.tagName === 'SELECT') return;

        switch (action.dataset.action) {
            case 'compose': openCompose(); break;
            case 'compose-close': closeCompose(); break;
            case 'compose-minimize': el.compose.classList.toggle('is-min'); el.composeBackdrop.hidden = el.compose.classList.contains('is-min'); break;
            case 'toggle-cc': $$('[data-cc-row]').forEach((cc) => { cc.hidden = !cc.hidden; }); break;
            case 'save-draft': saveDraft(); break;
            case 'refresh': if (state.page === 1 && !state.q && !state.filter) { loadBootstrap(false, true); } else { loadMessages(false, true); loadFolders(true, true); } break;
            case 'toggle-side': el.root.classList.contains('is-side-open') ? closeSide() : openSide(); break;
            case 'back': closeReader(); break;
            case 'reply': if (state.message) openCompose('reply', state.message); break;
            case 'reply-all': if (state.message) openCompose('reply-all', state.message); break;
            case 'forward': if (state.message) openCompose('forward', state.message); break;
            case 'star': if (state.message) setFlags([state.message.uid], { flagged: !state.message.flagged }); break;
            case 'unread': if (state.message) { setFlags([state.message.uid], { seen: false }); closeReader(); } break;
            case 'delete': if (state.message) deleteMessages([state.message.uid]); break;
            case 'show-images': if (state.message) openMessage(state.message.uid, true); break;
        }
    });

    let hoverTimer = null;
    el.messages.addEventListener('mouseover', (event) => {
        const row = event.target.closest('.wm-row');
        if (!row) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => prefetchMessage(Number(row.dataset.uid)), 120);
    });

    document.addEventListener('change', (event) => {
        const select = event.target.closest('[data-select]');
        if (select) {
            const uid = Number(select.dataset.select);
            select.checked ? state.selected.add(uid) : state.selected.delete(uid);
            const row = select.closest('.wm-row');
            if (row) row.classList.toggle('is-selected', select.checked);
            renderBulk();
            return;
        }

        const move = event.target.closest('[data-action="move"]');
        if (move && move.value && state.message) { moveMessages([state.message.uid], move.value); move.value = ''; return; }

        if (event.target === el.composeAttach) { addFiles(el.composeAttach.files); el.composeAttach.value = ''; }
    });

    el.sideBackdrop.addEventListener('click', closeSide);
    el.composeBackdrop.addEventListener('click', () => el.compose.classList.add('is-min') || (el.composeBackdrop.hidden = true));

    el.filters.forEach((button) => button.addEventListener('click', () => {
        el.filters.forEach((item) => item.classList.toggle('is-active', item === button));
        state.filter = button.dataset.filter;
        state.page = 1;
        loadMessages();
    }));

    let searchTimer = null;
    el.search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.q = el.search.value.trim();
            state.page = 1;
            loadMessages();
        }, 420);
    });

    el.composeForm.addEventListener('submit', (event) => { event.preventDefault(); sendMessage(); });

    ['dragenter', 'dragover'].forEach((type) => el.compose.addEventListener(type, (event) => { event.preventDefault(); el.composeDrop.hidden = false; }));
    ['dragleave', 'drop'].forEach((type) => el.compose.addEventListener(type, (event) => {
        event.preventDefault();
        if (type === 'drop') addFiles(event.dataTransfer.files);
        if (type === 'drop' || !el.compose.contains(event.relatedTarget)) el.composeDrop.hidden = true;
    }));

    document.addEventListener('keydown', (event) => {
        const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName);
        if (event.key === 'Escape') {
            if (state.composeOpen && !el.compose.classList.contains('is-min')) { el.compose.classList.add('is-min'); el.composeBackdrop.hidden = true; }
            else if (typing) document.activeElement.blur();
            else if (state.openUid) closeReader();
            return;
        }
        if (typing) {
            if ((event.ctrlKey || event.metaKey) && event.key === 'Enter' && state.composeOpen) { event.preventDefault(); sendMessage(); }
            return;
        }
        switch (event.key) {
            case 'c': openCompose(); break;
            case 'r': if (state.message) openCompose('reply', state.message); break;
            case 'f': if (state.message) openCompose('forward', state.message); break;
            case '/': event.preventDefault(); el.search.focus(); break;
            case 'Delete': case 'Backspace': if (state.selected.size) deleteMessages(Array.from(state.selected)); else if (state.message) deleteMessages([state.message.uid]); break;
            case 'j': case 'k': {
                const index = state.messages.findIndex((item) => item.uid === state.openUid);
                const next = state.messages[index + (event.key === 'j' ? 1 : -1)];
                if (next) openMessage(next.uid);
                break;
            }
        }
    });

    // ── Boot ─────────────────────────────────────────────────────────────

    (async function boot() {
        await loadBootstrap();
        state.pollTimer = setInterval(() => {
            if (document.hidden || state.selected.size || state.page !== 1) return;
            if (!state.q && !state.filter) loadBootstrap(true, true); else loadFolders(true, true);
        }, 90000);
    })();
})();
