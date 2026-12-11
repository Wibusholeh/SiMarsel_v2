import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

globalThis.document = {
    querySelector: (selector) => (selector === 'meta[name="csrf-token"]' ? { content: 'csrf-test-token' } : null),
};

const { buildWorksheetQuery, mapWorksheetContent, mapWorksheetFilterOptions, describeCreateKontenError } = await import(
    '../../resources/js/pages/create-konten/api.js'
);
const { buildCreatePayload, buildUpdatePayload, contentToForm, createEmptyForm, resolvePeriod, validateContentForm } = await import(
    '../../resources/js/pages/create-konten/state.js'
);

async function loadCreateKontenModule(fetchImpl) {
    const root = new URL('../../resources/js/pages/create-konten/', import.meta.url);
    const context = vm.createContext({
        URL,
        URLSearchParams,
        Intl,
        Date,
        structuredClone,
        setTimeout,
        clearTimeout,
        document: {
            querySelector: (selector) => (selector === 'meta[name="csrf-token"]' ? { content: 'csrf-test-token' } : null),
        },
        window: {
            localStorage: { getItem: () => null },
            addEventListener: () => {},
        },
        fetch: fetchImpl,
    });
    const cache = new Map();

    async function load(url) {
        if (cache.has(url.href)) return cache.get(url.href);
        const mod = new vm.SourceTextModule(await readFile(url, 'utf8'), { context, identifier: url.href });
        cache.set(url.href, mod);
        return mod;
    }

    async function loadToastStub() {
        const key = 'stub:toast';
        if (cache.has(key)) return cache.get(key);
        const mod = new vm.SourceTextModule('export function showToast() {}', { context, identifier: key });
        cache.set(key, mod);
        return mod;
    }

    const entry = await load(new URL('index.js', root));
    await entry.link((specifier, referencing) => {
        if (specifier.endsWith('/toast') || specifier.endsWith('/toast.js')) {
            return loadToastStub();
        }
        const resolved = specifier.endsWith('.js') ? specifier : `${specifier}.js`;
        return load(new URL(resolved, referencing.identifier));
    });
    await entry.evaluate();
    return entry.namespace;
}


const json = (status, body) => ({ ok: status < 400, status, json: async () => body });
const SARI = { id: 201, fullname: 'Sari Creative', username: 'sari', is_active: true, division_id: 1, division: { id: 1, name: 'Creative' } };

function apiItem(id, overrides = {}) {
    return {
        id, type: 'Video', type_no: id, app: 'app:1', title: `Konten ${id}`, priority: 'priority:2', created_date: '2026-12-01',
        upload_date: '2026-12-20', production_status: 'creative:2', talent_status: 'Menunggu', talent_name: null,
        pic_account_id: 201, pic_division_id: 1, link: null, link_at: null, notes: null, archived: false, sheet: { concept: 'x' },
        ...overrides,
    };
}

function createBackend({ total = 25 } = {}) {
    const state = { reqs: [], listFail: null, failCreate: null, failTalent: false, created: null };
    const fetchImpl = async (url, options = {}) => {
        const method = options.method ?? 'GET';
        const body = options.body ? JSON.parse(options.body) : null;
        state.reqs.push({ url, method, body });
        if (url === '/api/creative-desk/pic-candidates') return json(200, { data: [SARI] });
        if (url === '/api/creative-desk/dashboard/filters') {
            return json(200, { data: {
                apps: [{ id: 'app:1', label: 'Instagram', archived: false }, { id: 'app:9', label: 'Lama', archived: true }],
                statuses: [{ id: 'creative:1', label: 'Script', semantic: 'Script', sort: 1 }, { id: 'creative:5', label: 'Revisi', semantic: 'Revision', sort: 2 }],
                divisions: [{ id: 1, name: 'Creative' }], pics: [SARI],
            } });
        }
        if (url.startsWith('/api/creative-desk/contents?')) {
            if (state.listFail) return json(state.listFail, { message: 'Gagal' });
            const page = Number(new URL(url, 'http://x').searchParams.get('page'));
            const first = (page - 1) * 10 + 1;
            const count = Math.max(0, Math.min(10, total - first + 1));
            return json(200, { data: Array.from({ length: count }, (_, i) => apiItem(first + i)), meta: { current_page: page, per_page: 10, total, last_page: Math.max(1, Math.ceil(total / 10)) } });
        }
        if (url === '/api/creative-desk/contents' && method === 'POST') {
            if (state.failCreate) return json(422, state.failCreate);
            state.created = apiItem(99, { title: body.title, type: body.type, talent_status: body.type === 'Video' ? 'Menunggu' : null, production_status: 'creative:1' });
            return json(201, { data: { ...state.created, assignment_history: [], production_status_history: [] } });
        }
        if (/\/contents\/\d+\/talent(-status)?$/.test(url)) {
            if (state.failTalent) return json(422, { message: 'Talent ditolak', errors: { talent_name: ['Talent ditolak'] } });
            Object.assign(state.created, body.talent_name !== undefined ? { talent_name: body.talent_name } : { talent_status: body.talent_status });
            return json(200, { data: { ...state.created, assignment_history: [], production_status_history: [] } });
        }
        if (/\/contents\/\d+$/.test(url) && method === 'PATCH') {
            return json(200, { data: { ...apiItem(1), ...body, assignment_history: [], production_status_history: [] } });
        }
        if (/\/contents\/\d+$/.test(url)) {
            return json(200, { data: { ...apiItem(1), assignment_history: [], production_status_history: [] } });
        }
        return json(404, { message: 'not found' });
    };
    return { state, fetchImpl };
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 20));

test('the Deadline filter is sent as the backend deadline category, overdue only with the end of the period', () => {
    const base = { productionStatus: 'all', editorId: 'all', divisionId: 'all', app: 'all', type: 'all' };
    const period = { month: '2026-12', dateFrom: '2026-12-01', dateTo: '2026-12-31' };

    const overdue = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'overdue' }, period }));
    assert.equal(overdue.get('deadline'), 'overdue');
    assert.equal(overdue.get('date_to'), '2026-12-31');
    assert.equal(overdue.has('date_from'), false);
    assert.equal(overdue.has('month'), false);

    const today = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'today' }, period }));
    assert.equal(today.get('deadline'), 'due_today');
    assert.equal(today.get('month'), '2026-12');

    const upcoming = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'upcoming' }, period }));
    assert.equal(upcoming.get('deadline'), 'upcoming');

    // "Belum ditetapkan" is a backend category too; its period stays the normal one (created_date on the backend).
    const none = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'none' }, period }));
    assert.equal(none.get('deadline'), 'none');
    assert.equal(none.get('month'), '2026-12');

    const all = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, deadline: 'all' }, period }));
    assert.equal(all.has('deadline'), false);
    assert.equal(all.get('month'), '2026-12');
});

test('buildWorksheetQuery sends the trimmed title search and skips a blank one', () => {
    const base = { productionStatus: 'all', editorId: 'all', divisionId: 'all', app: 'all', type: 'all', deadline: 'all' };

    const searched = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, search: '  promo natal ' }, period: { month: '2026-12' } }));
    assert.equal(searched.get('search'), 'promo natal');

    for (const search of ['', '   ', undefined]) {
        const query = new URLSearchParams(buildWorksheetQuery({ filters: { ...base, search }, period: { month: '2026-12' } }));
        assert.equal(query.has('search'), false);
    }
});

test('createKonten reloads from the backend for the Deadline filter and the title search and does not filter the page again', async () => {
    const { state, fetchImpl } = createBackend({ total: 25 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();

    state.reqs.length = 0;
    vm1.selectFilter('deadline', 'overdue');
    await flush();
    const call = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(decodeURIComponent(call.url), /deadline=overdue/);
    assert.equal(vm1.filteredContents.length, vm1.contents.length, 'the answer of the backend is not narrowed again');

    state.reqs.length = 0;
    vm1.selectFilter('deadline', 'none');
    await flush();
    const none = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(decodeURIComponent(none.url), /deadline=none/);
    assert.equal(vm1.filteredContents.length, vm1.contents.length);

    state.reqs.length = 0;
    vm1.filters.search = 'promo';
    vm1.searchContents();
    await flush();
    assert.equal(vm1.page, 1, 'a search goes back to page 1');
    const searched = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(decodeURIComponent(searched.url), /search=promo/);
    assert.equal(vm1.filteredContents.length, vm1.contents.length, 'the backend result is not narrowed again by the title');
});

test('buildWorksheetQuery follows the SAV-3 filter contract and skips "all"', () => {
    const query = new URLSearchParams(buildWorksheetQuery({
        filters: { app: 'app:1', type: 'Video', productionStatus: 'all', editorId: '201', divisionId: 'all' },
        period: { month: '2026-12' }, page: 2, perPage: 10,
    }));
    assert.equal(query.get('month'), '2026-12');
    assert.deepEqual(query.getAll('apps[]'), ['app:1']);
    assert.deepEqual(query.getAll('types[]'), ['Video']);
    assert.deepEqual(query.getAll('pic_ids[]'), ['201']);
    assert.equal(query.has('statuses[]'), false);
    assert.equal(query.has('division_ids[]'), false);
    assert.equal(query.get('page'), '2');
    assert.equal(query.get('per_page'), '10');

    const range = new URLSearchParams(buildWorksheetQuery({ period: { dateFrom: '2026-12-01', dateTo: '2026-12-07' } }));
    assert.equal(range.get('date_from'), '2026-12-01');
    assert.equal(range.get('date_to'), '2026-12-07');
    assert.equal(range.has('month'), false);
});

test('resolvePeriod builds month and range periods in WIB', () => {
    assert.deepEqual([resolvePeriod('this_month', '2026-12-10').month, resolvePeriod('this_month', '2026-12-10').dateTo], ['2026-12', '2026-12-31']);
    assert.equal(resolvePeriod('last_month', '2026-01-10').month, '2025-12');
    assert.equal(resolvePeriod('7d', '2026-12-10').dateFrom, '2026-12-04');
    const today = resolvePeriod('today', '2026-12-10');
    assert.equal(today.month, null);
    assert.equal(today.dateFrom, today.dateTo);
    const custom = resolvePeriod('custom', '2026-12-10', { dateFrom: '2026-11-03', dateTo: '2026-11-09' });
    assert.equal(custom.badge, '3-9 Nov 2026 WIB');
});

test('mapWorksheetContent maps the API item to the UI shape', () => {
    const item = mapWorksheetContent(apiItem(7, { type: 'Carousel', type_no: 7, link_at: '2026-12-08T09:00:00+07:00' }), '2026-12-10');
    assert.equal(item.code, '#C-007');
    assert.equal(item.editor_account_id, 201);
    assert.equal(item.pic_division_id, 1);
    assert.equal(item.is_fixture, false);
    assert.equal(item.deadline_state, 'upcoming');
    assert.equal(mapWorksheetContent(apiItem(8, { pic_account_id: null, upload_date: null }), '2026-12-10').editor_account_id, null);
});

test('mapWorksheetFilterOptions keeps active options and remembers archived labels', () => {
    const mapped = mapWorksheetFilterOptions({
        apps: [{ id: 'app:1', label: 'Instagram', archived: false }, { id: 'app:9', label: 'Lama', archived: true }],
        statuses: [{ id: 'creative:5', label: 'Revisi', semantic: 'Revision', sort: 2 }, { id: 'creative:1', label: 'Script', semantic: 'Script', sort: 1 }],
        divisions: [{ id: 1, name: 'Creative' }], pics: [SARI],
    });
    assert.deepEqual(mapped.apps, [{ id: 'app:1', label: 'Instagram' }]);
    assert.deepEqual(mapped.productionStatuses.map((st) => [st.id, st.semantic]), [['creative:1', 'neutral'], ['creative:5', 'danger']]);
    assert.equal(mapped.labels.apps['app:9'], 'Lama');
    assert.equal(mapped.editors[0].id, 201);
});

test('createKonten loads the list from the backend with pagination and the default month', async () => {
    const { state, fetchImpl } = createBackend({ total: 25 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    assert.equal(vm1.uiState, 'loading');
    await vm1.loadContents();
    assert.equal(vm1.uiState, 'success');
    assert.equal(vm1.contents.length, 10);
    assert.equal(vm1.summary.total, 25);
    assert.equal(vm1.totalPages, 3);
    assert.equal(vm1.contents[0].is_fixture, false);
    const listCall = state.reqs.find((r) => r.url.startsWith('/api/creative-desk/contents?'));
    assert.match(listCall.url, /month=\d{4}-\d{2}/);

    vm1.goToPage(3);
    await flush();
    assert.equal(vm1.page, 3);
    assert.equal(vm1.contents.length, 5);

    state.reqs.length = 0;
    vm1.selectFilter('app', 'app:1');
    await flush();
    assert.equal(vm1.page, 1, 'a filter change goes back to page 1');
    assert.match(decodeURIComponent(state.reqs[0].url), /apps\[\]=app:1/);
    assert.match(state.reqs[0].url, /page=1/);
});

test('createKonten list: empty, error with retry, and stale answers are ignored', async () => {
    const { state, fetchImpl } = createBackend({ total: 0 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    assert.equal(vm1.uiState, 'success');
    assert.equal(vm1.contents.length, 0);
    assert.equal(vm1.worksheetFiltered, false);

    state.listFail = 500;
    await vm1.loadContents();
    assert.equal(vm1.uiState, 'error');
    assert.ok(vm1.listError.length > 0);
    state.listFail = null;
    vm1.retryLoad();
    await flush();
    assert.equal(vm1.uiState, 'success');

    // A slow older response must not overwrite the newer one.
    let release;
    const slow = new Promise((resolve) => { release = resolve; });
    const { createKonten: make } = await loadCreateKontenModule(async (url, options) => {
        if (url.includes('app')) return json(200, { data: [apiItem(1)], meta: { current_page: 1, per_page: 10, total: 1, last_page: 1 } });
        await slow;
        return json(200, { data: [apiItem(2)], meta: { current_page: 1, per_page: 10, total: 1, last_page: 1 } });
    });
    const vm2 = make();
    const first = vm2.loadContents();
    vm2.filters.app = 'app:1';
    const second = vm2.loadContents();
    await second;
    release();
    await first;
    assert.equal(vm2.contents[0].id, 1);
});

test('buildCreatePayload and validation: PIC required, no dedicated-endpoint fields', () => {
    const form = createEmptyForm('Video');
    form.app = 'app:1';
    form.title = '  Judul  ';
    assert.ok(validateContentForm(form).editor_account_id);
    form.editor_account_id = 201;
    const payload = buildCreatePayload(form, 1);
    assert.equal(payload.title, 'Judul');
    assert.equal(payload.pic_account_id, 201);
    assert.equal(payload.pic_division_id, 1);
    for (const key of ['talent_name', 'talent_status', 'link', 'production_status', 'upload_date']) {
        assert.equal(key in payload, false, `${key} must not be sent to POST /contents`);
    }
    assert.deepEqual(Object.keys(payload.sheet).sort(), ['caption_instagram', 'caption_tiktok', 'concept', 'stages']);
    form.upload_date = '2026-12-20';
    assert.equal(buildCreatePayload(form, 1).upload_date, '2026-12-20');
});

test('buildUpdatePayload sends only changed Worksheet fields, or nothing', () => {
    const content = mapWorksheetContent(apiItem(1, { sheet: { concept: 'x', stages: [], caption_tiktok: '', caption_instagram: '' } }), '2026-12-10');
    const form = contentToForm(content);
    assert.equal(buildUpdatePayload(form, content), null);
    form.title = 'Judul baru';
    assert.deepEqual(buildUpdatePayload(form, content), { title: 'Judul baru' });
    form.video.concept = 'konsep baru';
    assert.deepEqual(Object.keys(buildUpdatePayload(form, content)).sort(), ['sheet', 'title']);
});

test('createKonten create flow: POST, then Talent through dedicated endpoints, then Detail', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    vm1.options.editors = [{ id: 201, fullname: 'Sari', active: true, division_id: 1, division_name: 'Creative' }];

    vm1.openCreate('Video');
    vm1.form.title = 'Konten Baru';
    vm1.form.editor_account_id = 201;
    vm1.form.talent_name = 'talentName:2';
    vm1.form.talent_status = 'talent:3';
    state.reqs.length = 0;
    await vm1.submitForm();

    assert.deepEqual(state.reqs.map((r) => [r.method, r.url.replace(/\d+/g, 'N')]), [
        ['POST', '/api/creative-desk/contents'],
        ['PATCH', '/api/creative-desk/contents/N/talent'],
        ['PATCH', '/api/creative-desk/contents/N/talent-status'],
    ]);
    assert.equal(vm1.view, 'detail');
    assert.equal(vm1.selectedContent.talent_name, 'talentName:2');
    assert.equal(vm1.selectedContent.talent_status, 'talent:3');
    assert.equal(vm1.selectedContent.is_fixture, false);
    assert.equal(vm1.summary.total, 4);
});

test('createKonten create flow: validation errors from the backend stay on the form, Talent failure keeps the content', async () => {
    const { state, fetchImpl } = createBackend({ total: 3 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    vm1.options.editors = [{ id: 201, fullname: 'Sari', active: true, division_id: 1, division_name: 'Creative' }];

    vm1.openCreate('Video');
    vm1.form.title = 'Judul';
    vm1.form.editor_account_id = 201;
    state.failCreate = { message: 'Invalid', errors: { title: ['Judul sudah dipakai.'], pic_account_id: ['PIC tidak valid.'] } };
    await vm1.submitForm();
    assert.equal(vm1.view, 'form');
    assert.equal(vm1.saving, false);
    assert.equal(vm1.formErrors.title, 'Judul sudah dipakai.');

    state.failCreate = null;
    state.failTalent = true;
    vm1.form.talent_name = 'talentName:2';
    await vm1.submitForm();
    assert.equal(vm1.view, 'detail', 'the content exists even though Talent failed');
    assert.equal(vm1.selectedContent.talent_name ?? null, null);
});

test('createKonten edit flow: PATCH sends only changed fields and the response replaces local values', async () => {
    const { state, fetchImpl } = createBackend({ total: 2 });
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vm1 = createKonten();
    await vm1.loadContents();
    vm1.options.editors = [{ id: 201, fullname: 'Sari', active: true, division_id: 1, division_name: 'Creative' }];
    vm1.openEdit(vm1.contents[0]);
    await flush();
    vm1.form.title = 'Judul diubah';
    state.reqs.length = 0;
    await vm1.submitForm();
    const patches = state.reqs.filter((r) => r.method === 'PATCH');
    assert.equal(patches.length, 1);
    assert.deepEqual(patches[0].body, { title: 'Judul diubah' });
    assert.equal(vm1.contents.find((c) => c.id === 1).title, 'Judul diubah');
});

test('describeCreateKontenError maps Worksheet field errors', () => {
    const info = describeCreateKontenError({ status: 422, data: { message: 'x', errors: { title: ['Judul wajib.'], 'sheet.stages.0.script': ['Terlalu panjang.'] } } }, 'fallback');
    assert.equal(info.fields.title, 'Judul wajib.');
    assert.equal(info.fields.sheet, 'Terlalu panjang.');
});
