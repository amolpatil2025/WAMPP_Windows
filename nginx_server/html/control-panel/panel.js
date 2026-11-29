'use strict';
if (window.lucide) lucide.createIcons();
const toast = document.getElementById('toast');
let toastTimer;
function notify(message) {
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 3500);
}
let favorites = [];
try {
    const saved = JSON.parse(localStorage.getItem('nginx-panel-favorites') || '[]');
    if (Array.isArray(saved)) favorites = saved.filter(domain => typeof domain === 'string');
} catch (_) {}
const search = document.getElementById('host-search');
const hostRows = document.getElementById('host-rows');
const rows = Array.from(hostRows.querySelectorAll('.host-row'));
let activeFilter = 'all';
function filterHosts() {
    const query = search.value.toLowerCase().trim();
    let visible = 0;
    rows.forEach(row => {
        const matchesFilter = activeFilter === 'all' ||
            (activeFilter === 'managed' && row.dataset.managed === '1') ||
            (activeFilter === 'attention' && row.dataset.attention === '1') ||
            (activeFilter === 'favorites' && favorites.includes(row.dataset.domain));
        row.hidden = !matchesFilter || !row.dataset.search.includes(query);
        if (!row.hidden) visible++;
    });
    document.getElementById('visible-count').textContent = `${visible} of ${rows.length} hosts`;
    document.getElementById('empty-state').hidden = visible > 0;
}
search.addEventListener('input', filterHosts);
document.querySelectorAll('[data-filter]').forEach(button => {
    button.addEventListener('click', () => {
        activeFilter = button.dataset.filter;
        document.querySelectorAll('[data-filter]').forEach(item => {
            item.classList.toggle('selected', item === button);
            item.setAttribute('aria-pressed', String(item === button));
        });
        filterHosts();
    });
});
document.getElementById('reset-filters').addEventListener('click', () => {
    search.value = '';
    document.querySelector('[data-filter="all"]').click();
});
document.querySelectorAll('[data-favorite]').forEach(button => {
    button.setAttribute('aria-pressed', String(favorites.includes(button.dataset.favorite)));
    button.addEventListener('click', () => {
        const domain = button.dataset.favorite;
        favorites = favorites.includes(domain) ? favorites.filter(item => item !== domain) : [...favorites, domain];
        button.setAttribute('aria-pressed', String(favorites.includes(domain)));
        try { localStorage.setItem('nginx-panel-favorites', JSON.stringify(favorites)); }
        catch (_) { notify('Favorites are available for this session only.'); }
        filterHosts();
    });
});
let descending = false;
document.getElementById('sort-hosts').addEventListener('click', event => {
    descending = !descending;
    [...rows].sort((first, second) => first.dataset.domain.localeCompare(second.dataset.domain) * (descending ? -1 : 1)).forEach(row => hostRows.append(row));
    event.currentTarget.title = descending ? 'Sort domains ascending' : 'Sort domains descending';
    event.currentTarget.setAttribute('aria-label', event.currentTarget.title);
});
const editor = document.getElementById('site-editor');
const siteForm = document.getElementById('site-form');
const domainInput = document.getElementById('domain');
const phpToggle = siteForm.querySelector('[name="uses_php"]');
function updatePhpControls() { document.getElementById('php-port-field').hidden = !phpToggle.checked; }
phpToggle.addEventListener('change', updatePhpControls);
updatePhpControls();
document.querySelectorAll('[data-open-editor]').forEach(button => button.addEventListener('click', () => {
    siteForm.querySelector('[name="original_domain"]').value = '';
    domainInput.value = '';
    document.getElementById('folder-search').value = '';
    rootSelect.replaceChildren(...rootOptions.map(item => new Option(item.label, item.value)));
    rootSelect.disabled = false;
    saveButton.disabled = false;
    document.getElementById('document_root').value = '';
    document.getElementById('php_port').value = '9123';
    phpToggle.checked = true;
    document.getElementById('mapping-preview').textContent = '127.0.0.1 myproject.local';
    document.getElementById('editor-title').textContent = 'Create a new site';
    siteForm.querySelector('[type="submit"]').innerHTML = '<i data-lucide="check" aria-hidden="true"></i> Create site';
    if (window.lucide) lucide.createIcons();
    updatePhpControls();
    editor.showModal();
    domainInput.focus();
}));
document.querySelectorAll('[data-close-editor]').forEach(button => button.addEventListener('click', () => editor.close()));
if (editor.dataset.open === 'true') editor.showModal();
domainInput.addEventListener('input', () => {
    document.getElementById('mapping-preview').textContent = `127.0.0.1 ${domainInput.value || 'myproject.local'}`;
});
const rootSelect = document.getElementById('document_root');
const saveButton = siteForm.querySelector('[type="submit"]');
const rootOptions = Array.from(rootSelect.options).map(option => ({value: option.value, label: option.textContent}));
document.getElementById('folder-search').addEventListener('input', event => {
    const query = event.target.value.toLowerCase().trim();
    const selected = rootSelect.value;
    const matches = rootOptions.filter(option => option.label.toLowerCase().includes(query));
    rootSelect.replaceChildren(...matches.map(item => new Option(item.label, item.value, false, item.value === selected)));
    rootSelect.disabled = matches.length === 0;
    saveButton.disabled = matches.length === 0;
    if (!matches.length) rootSelect.add(new Option('No matching folders', ''));
});
const deleteDialog = document.getElementById('delete-dialog');
let pendingDelete = null;
document.querySelectorAll('.delete-form').forEach(form => form.addEventListener('submit', event => {
    event.preventDefault();
    pendingDelete = form;
    document.getElementById('delete-domain').textContent = form.dataset.domain;
    deleteDialog.showModal();
}));
document.querySelectorAll('[data-close-delete]').forEach(button => button.addEventListener('click', () => deleteDialog.close()));
document.getElementById('confirm-delete').addEventListener('click', () => {
    if (pendingDelete) {
        document.getElementById('confirm-delete').disabled = true;
        pendingDelete.submit();
    }
});
document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(button.dataset.copy); notify('Hosts entry copied.'); }
    catch (_) { notify('Clipboard unavailable. Entry: ' + button.dataset.copy); }
}));
const refreshButton = document.getElementById('refresh-status');
async function refreshHealth(manual = false) {
    refreshButton.disabled = true;
    refreshButton.classList.add('spinning');
    try {
        const response = await fetch('/?health=1', {cache: 'no-store'});
        if (!response.ok) throw new Error('Status unavailable');
        const health = await response.json();
        document.querySelectorAll('[data-health]').forEach(element => {
            const listening = health[element.dataset.health] === true;
            element.textContent = listening ? 'Listening' : 'Unavailable';
            element.classList.toggle('offline-text', !listening);
        });
        document.querySelectorAll('[data-dot]').forEach(element => element.classList.toggle('offline', !health[element.dataset.dot]));
        document.querySelectorAll('[data-backend]').forEach(element => { element.textContent = health[element.dataset.backend] ? 'Listening' : 'Unavailable'; });
        document.getElementById('php-online').textContent = Number(health.php9123) + Number(health.php9124);
        document.getElementById('check-time').textContent = 'Checked ' + new Date().toLocaleTimeString();
        if (manual) notify('Service status refreshed.');
    } catch (_) { if (manual) notify('Service status unavailable. Try again shortly.'); }
    finally { refreshButton.disabled = false; refreshButton.classList.remove('spinning'); }
}
refreshButton.addEventListener('click', () => refreshHealth(true));
setInterval(() => { if (!document.hidden) refreshHealth(); }, 30000);
filterHosts();