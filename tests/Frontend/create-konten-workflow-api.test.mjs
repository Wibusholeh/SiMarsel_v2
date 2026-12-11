import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const calls = [];
let nextReply = async () => ({ ok: true, status: 200, json: async () => ({ data: {} }) });

globalThis.document = {
    querySelector: (selector) => (selector === 'meta[name="csrf-token"]' ? { content: 'csrf-test-token' } : null),
};
globalThis.fetch = async (url, options) => {
    calls.push({ url, options });
    return nextReply(url, options);
};

const {
    describeCreateKontenError,
    fetchEditorCandidates,
    mergeWorkflowState,
    updateContentProductionStatus,
    updateContentEditor,
    updateContentResultLink,
    updateContentTalent,
    updateContentTalentStatus,
} = await import('../../resources/js/pages/create-konten/api.js');
const { getTodayWibDate, validateContentForm, contentToForm, validatePublishedDate } = await import(
    '../../resources/js/pages/create-konten/state.js'
);

const { INITIAL_CONTENTS } = await import('../../resources/js/pages/create-konten/fixtures.js');
// createKonten() loads from the backend; these tests start from the fixture rows instead.
const seededContents = () => ({ contents: INITIAL_CONTENTS.map((item) => ({ ...structuredClone(item), is_fixture: true })) });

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

const SARI = { id: 201, fullname: 'Sari Creative', username: 'sari', is_active: true, division_id: 1, division: { id: 1, name: 'Creative' } };
const NADIA = { id: 15, fullname: 'Nadia Marketing', username: 'nadia.mkt', is_active: true, division_id: 2, division: { id: 2, name: 'Marketing' } };
const json = (status, body) => ({ ok: status < 400, status, json: async () => body });

// Fake backend: keeps one content record and answers like ContentWorkflowResource.
function createFakeBackend() {
    const state = {
        record: { id: 1, pic_account_id: null, pic_division_id: null, pic: null, talent_name: 'talentName:1', talent_status: 'talent:1', production_status: 'creative:4', published_date: null, published_by: null },
        candidateMode: 'success',
        failWith: null,
        reqs: [],
    };
    const fetchImpl = async (url, options = {}) => {
        const body = options.body ? JSON.parse(options.body) : null;
        state.reqs.push({ url, method: options.method ?? 'GET', body });
        if (url === '/api/creative-desk/pic-candidates') {
            if (state.candidateMode === 'error') return json(500, { message: 'Server error' });
            return json(200, { data: state.candidateMode === 'empty' ? [] : [SARI, NADIA] });
        }
        if (options.method === 'PATCH' && state.failWith) {
            return json(state.failWith.status, state.failWith.body);
        }
        const r = state.record;
        if (url.endsWith('/pic')) {
            r.pic_account_id = body.pic_account_id;
            r.pic_division_id = body.pic_division_id;
            r.pic = [SARI, NADIA].find((c) => c.id === body.pic_account_id) ?? null;
        } else if (url.endsWith('/talent')) {
            r.talent_name = body.talent_name;
        } else if (url.endsWith('/talent-status')) {
            r.talent_status = body.talent_status;
        } else if (url.endsWith('/result-link')) {
            r.link = body.link;
            r.link_at = '2026-12-08T09:00:00+07:00';
        } else if (url.endsWith('/production-status')) {
            r.production_status = body.production_status;
            if (body.published_date) {
                r.published_date = body.published_date;
                r.published_by = { id: 1, fullname: 'Rina Marketing' };
            }
        } else if (!url.endsWith('/workflow') && !/\/contents\/\d+$/.test(url)) {
            return json(200, { data: null });
        }
        return json(200, { data: { ...r, assignment_history: [], production_status_history: [] } });
    };
    return { state, fetchImpl };
}

test('fetchEditorCandidates reads /pic-candidates and keeps the backend list unfiltered', async () => {
    calls.length = 0;
    nextReply = async () => json(200, {
        data: [SARI, { id: 15, fullname: 'Nadia Marketing', username: 'nadia.mkt', is_active: true, division_id: 2, division: { id: 2, code_division: 'MKT', name: 'Marketing' } }],
    });

    const candidates = await fetchEditorCandidates();
    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/api/creative-desk/pic-candidates');
    assert.equal(candidates.length, 2);
    assert.deepEqual(candidates[0], {
        id: 201,
        fullname: 'Sari Creative',
        username: 'sari',
        active: true,
        division_id: 1,
        division_name: 'Creative',
    });

    nextReply = async () => json(200, { data: [] });
    assert.deepEqual(await fetchEditorCandidates(), []);
});

test('PATCH helpers send the SAV-55 endpoints and payloads', async () => {
    calls.length = 0;
    nextReply = async () => json(200, { data: { id: 7 } });

    await updateContentEditor(7, { accountId: 12, divisionId: 2 });
    assert.equal(calls[0].url, '/api/creative-desk/contents/7/pic');
    assert.equal(calls[0].options.method, 'PATCH');
    assert.deepEqual(JSON.parse(calls[0].options.body), { pic_division_id: 2, pic_account_id: 12 });

    await updateContentEditor(7, { accountId: 13, divisionId: 1 });
    assert.equal(calls[1].options.body, '{"pic_division_id":1,"pic_account_id":13}');

    await updateContentTalent(7, 'talentName:2');
    assert.equal(calls[2].url, '/api/creative-desk/contents/7/talent');
    assert.deepEqual(JSON.parse(calls[2].options.body), { talent_name: 'talentName:2' });

    await updateContentResultLink(7, '  https://drive.google.com/file/d/ok/view  ');
    assert.equal(calls[3].url, '/api/creative-desk/contents/7/result-link');
    assert.deepEqual(JSON.parse(calls[3].options.body), { link: 'https://drive.google.com/file/d/ok/view' });

    await updateContentProductionStatus(7, { status: 'creative:3', publishedDate: '2026-12-01' });
    assert.equal(calls[4].url, '/api/creative-desk/contents/7/production-status');
    assert.deepEqual(JSON.parse(calls[4].options.body), { production_status: 'creative:3' }, 'non-Posted must not send published_date');

    await updateContentProductionStatus(7, { status: 'creative:7', publishedDate: '2026-12-01' });
    assert.deepEqual(JSON.parse(calls[5].options.body), { production_status: 'creative:7', published_date: '2026-12-01' });

    await updateContentTalentStatus(7, 'talent:2');
    assert.equal(calls[6].url, '/api/creative-desk/contents/7/talent-status');
    assert.deepEqual(JSON.parse(calls[6].options.body), { talent_status: 'talent:2' });

    await updateContentTalentStatus(7, '');
    assert.equal(calls[7].options.body, '{"talent_status":null}');
});

test('mergeWorkflowState maps pic, talent status, published info, and backend histories without touching deadline history', () => {
    const existing = {
        id: 7,
        editor_account_id: 101,
        talent_name: 'talentName:1',
        talent_status: 'talent:1',
        link: null,
        link_at: null,
        production_status: 'creative:1',
        upload_date: '2026-12-10',
        archived: false,
        events: [
            { id: 50, field: 'upload_date', from_value: null, to_value: '2026-12-10', reason: null, is_initial: true, actor_name: 'Admin', actor_active: true, at: '2026-12-01 09:00 WIB' },
        ],
    };

    const merged = mergeWorkflowState(
        existing,
        {
            pic_account_id: 99,
            pic_division_id: 1,
            pic: { id: 99, fullname: 'Budi Former', username: 'budi.old', is_active: false, division_id: 1, division: { id: 1, name: 'Creative' } },
            talent_name: 'talentName:2',
            talent_status: 'talent:3',
            link: 'https://drive.google.com/file/d/hasil/view',
            link_at: '2026-12-08T02:30:00Z',
            production_status: 'creative:7',
            published_date: '2026-12-07',
            published_by: { id: 3, fullname: 'Rina Marketing' },
            upload_date: '2026-12-10',
            assignment_history: [
                { id: 11, field: 'pic_account_id', from_value: '101', to_value: '99', user_id: 1, actor_fullname: 'Rina Coordinator', at: '2026-12-08T02:15:00Z' },
            ],
            production_status_history: [
                { id: 12, field: 'production_status', from_value: 'creative:4', to_value: 'creative:7', user_id: 3, actor_fullname: 'Rina Marketing', at: '2026-12-08T03:00:00Z' },
            ],
            published_date_history: [],
            deadline_history: [
                { id: 50, field: 'upload_date', from_value: null, to_value: '2026-12-10', reason: null, is_initial: true, user_id: 1, actor_fullname: 'Admin', at: '2026-12-01T02:00:00Z' },
            ],
        },
        {
            editors: [{ id: 101, fullname: 'Editor 01' }],
            productionStatuses: [{ id: 'creative:4', label: 'QC' }, { id: 'creative:7', label: 'Posted' }],
        },
        '2026-12-08',
    );

    assert.equal(merged.editor_account_id, 99);
    assert.equal(merged.pic_division_id, 1);
    assert.equal(merged.talent_name, 'talentName:2');
    assert.equal(merged.talent_status, 'talent:3');
    assert.equal(merged.link_at, '2026-12-08 09:30 WIB');
    assert.equal(merged.production_status, 'creative:7');
    assert.equal(merged.published_date, '2026-12-07');
    assert.equal(merged.published_by_name, 'Rina Marketing');
    assert.equal(merged.deadline_state, 'done');
    assert.deepEqual(merged.events.map((ev) => ev.field), ['upload_date', 'pic_account_id', 'production_status']);
    assert.equal(merged.events[1].from_value, 'Editor 01');
    assert.equal(merged.events[1].to_value, 'Budi Former');
    assert.equal(merged.events[2].from_value, 'QC');
    assert.equal(merged.events[2].to_value, 'Posted');
});

test('describeCreateKontenError maps 403 and SAV-55 validation fields', () => {
    const forbidden = describeCreateKontenError({ status: 403, data: { message: 'Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing.' } });
    assert.equal(forbidden.kind, 'forbidden');

    const invalid = describeCreateKontenError({
        status: 422,
        data: { message: 'x', errors: { pic_account_id: ['PIC Produksi harus berasal dari divisi yang dipilih.'], published_date: ['Tanggal tayang wajib.'] } },
    });
    assert.equal(invalid.kind, 'validation');
    assert.equal(invalid.message, 'PIC Produksi harus berasal dari divisi yang dipilih.');
    assert.ok(invalid.fields.editor_account_id);
    assert.ok(invalid.fields.published_date);
});

test('validatePublishedDate and edit-form validation require a past-or-today date when entering Posted or changing a stored one', () => {
    const today = getTodayWibDate();
    assert.match(validatePublishedDate(''), /wajib/);
    assert.match(validatePublishedDate('2026-02-30'), /Format/);
    assert.match(validatePublishedDate('2999-01-01', today), /melebihi/);
    assert.equal(validatePublishedDate(today, today), null);

    const form = contentToForm({ id: 1, type: 'Singlepost', app: 'app:1', title: 'Judul', priority: 'priority:1', production_status: 'creative:4', sheet: {} });
    form.production_status = 'creative:7';
    form.published_date = '';
    assert.ok(validateContentForm(form).published_date);

    const posted = contentToForm({ id: 2, type: 'Singlepost', app: 'app:1', title: 'Judul', priority: 'priority:1', production_status: 'creative:7', published_date: '2026-12-01', sheet: {} });
    assert.equal(validateContentForm(posted).published_date, undefined, 'untouched stored date is not re-validated');

    posted.published_date = '2999-01-01';
    assert.match(validateContentForm(posted).published_date, /melebihi/, 'changing a stored date is validated');
    posted.published_date = '';
    assert.ok(validateContentForm(posted).published_date, 'a stored date cannot be cleared');
});

test('createKonten: fixture guards, candidate states, and backend PIC/talent/link updates', async () => {
    const { state, fetchImpl } = createFakeBackend();
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vmState = createKonten(seededContents());

    // Fixture content never reaches the backend for PIC/Talent/Link.
    vmState.openDetail(1);
    await vmState.assignEditor(201);
    assert.match(vmState.workflowError, /Data contoh/);
    await vmState.updateTalent('talentName:2', 'talent:4');
    assert.match(vmState.workflowError, /Data contoh/);
    vmState.linkDraft = 'https://drive.google.com/file/d/test/view';
    await vmState.saveResultLink();
    assert.match(vmState.linkError, /Data contoh/);
    assert.equal(state.reqs.length, 0);

    await vmState.loadEditorCandidates();
    assert.equal(vmState.editorCandidates.length, 2);
    state.candidateMode = 'empty';
    await vmState.loadEditorCandidates();
    assert.equal(vmState.editorCandidates.length, 0);
    state.candidateMode = 'error';
    await vmState.loadEditorCandidates();
    assert.ok(vmState.editorCandidatesError.length > 0);
    state.candidateMode = 'success';
    await vmState.loadEditorCandidates();

    vmState.contents[0].is_fixture = false;
    vmState.workflowState = 'idle';
    vmState.openDetail(1);
    state.reqs.length = 0;

    await vmState.assignEditor(201);
    assert.deepEqual(state.reqs.at(-1).body, { pic_division_id: 1, pic_account_id: 201 });
    assert.equal(vmState.selectedContent.editor_account_id, 201);
    assert.equal(vmState.editorObj(201).division_name, 'Creative');

    // PIC Produksi is mandatory: clearing is rejected in the FE and sends no request.
    const reqCount = state.reqs.length;
    await vmState.assignEditor(null);
    assert.equal(state.reqs.length, reqCount);
    assert.equal(vmState.workflowError, 'PIC Produksi wajib dipilih.');
    assert.equal(vmState.selectedContent.editor_account_id, 201);
    vmState.workflowState = 'idle';
    vmState.workflowError = '';

    await vmState.updateTalent('talentName:2', vmState.selectedContent.talent_status);
    assert.equal(vmState.selectedContent.talent_name, 'talentName:2');

    await vmState.updateTalent('talentName:2', 'talent:3');
    assert.ok(state.reqs.at(-1).url.endsWith('/talent-status'));
    assert.equal(vmState.selectedContent.talent_status, 'talent:3');

    vmState.linkDraft = 'https://drive.google.com/file/d/final/view';
    await vmState.saveResultLink();
    assert.equal(vmState.selectedContent.link, 'https://drive.google.com/file/d/final/view');

    state.failWith = { status: 422, body: { message: 'Konten sudah diarsipkan dan tidak dapat diubah.', errors: { content: ['Konten sudah diarsipkan dan tidak dapat diubah.'] } } };
    await vmState.assignEditor(201);
    assert.equal(vmState.workflowState, 'error');
    assert.match(vmState.workflowError, /diarsipkan/);
});

test('createKonten: Status Produksi uses the API, stamps today on Posted from Worksheet, and surfaces 403', async () => {
    const { state, fetchImpl } = createFakeBackend();
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vmState = createKonten(seededContents());
    vmState.contents[0].is_fixture = false;
    const today = getTodayWibDate();

    await vmState.updateContentProductionStatus(1, 'creative:3');
    assert.deepEqual(state.reqs.at(-1).body, { production_status: 'creative:3' });
    assert.equal(vmState.contents[0].production_status, 'creative:3');
    assert.equal(vmState.postedInfo.open, false);

    // Posted from Worksheet needs no date input: today (WIB) is sent and an info popup opens.
    await vmState.updateContentProductionStatus(1, 'creative:7');
    assert.deepEqual(state.reqs.at(-1).body, { production_status: 'creative:7', published_date: today });
    assert.equal(vmState.contents[0].production_status, 'creative:7');
    assert.equal(vmState.contents[0].published_date, today);
    assert.equal(vmState.postedInfo.open, true);
    assert.equal(vmState.postedInfo.date, today);

    // The popup offers a shortcut to the edit form of that content.
    vmState.editPostedDate();
    assert.equal(vmState.postedInfo.open, false);
    assert.equal(vmState.view, 'form');
    assert.equal(vmState.form.id, 1);
    assert.equal(vmState.form.published_date, today);

    // Selecting the current status again sends nothing and shows no popup.
    const before = state.reqs.length;
    await vmState.updateContentProductionStatus(1, 'creative:7');
    assert.equal(state.reqs.length, before);
    assert.equal(vmState.postedInfo.open, false);

    state.failWith = { status: 403, body: { message: 'Konten berstatus Ready atau Posted hanya dapat diubah oleh Marketing.' } };
    await vmState.updateContentProductionStatus(1, 'creative:3');
    assert.equal(vmState.workflowState, 'error');
    assert.match(vmState.workflowError, /hanya dapat diubah oleh Marketing/);
    assert.equal(vmState.contents[0].production_status, 'creative:7', 'rejected change leaves state as server had it');
});

test('createKonten edit form: leaving Posted is saved before the PIC change; entering Posted after it', async () => {
    const { state, fetchImpl } = createFakeBackend();
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vmState = createKonten(seededContents());
    await vmState.loadEditorCandidates();
    vmState.contents[0].is_fixture = false;
    const order = () => state.reqs.filter((r) => r.method === 'PATCH').map((r) => r.url.split('/').pop());

    // Posted -> Revision with a new PIC.
    vmState.contents[0].production_status = 'creative:7';
    state.record.production_status = 'creative:7';
    vmState.openEdit(vmState.contents[0]);
    vmState.selectFormField('production_status', 'creative:5');
    vmState.selectFormField('editor_account_id', 201);
    state.reqs.length = 0;
    await vmState.submitForm();
    assert.equal(vmState.formSubmitError, '');
    assert.deepEqual(order(), ['production-status', 'pic']);

    // Revision -> Posted with a PIC change: PIC first, then Posted with its date.
    vmState.openEdit(vmState.contents[0]);
    vmState.selectFormField('editor_account_id', 15);
    vmState.selectFormField('production_status', 'creative:7');
    assert.equal(vmState.formNeedsPublishedDate, true);
    vmState.openPublishedDatePicker();
    assert.equal(vmState.openMenu, 'form-published-date');
    vmState.pickPublishedDate('2999-01-01');
    assert.equal(vmState.form.published_date, getTodayWibDate(), 'future date from the calendar is ignored');
    vmState.pickPublishedDate('2026-12-02');
    assert.equal(vmState.openMenu, null);
    assert.equal(vmState.form.published_date, '2026-12-02');
    state.reqs.length = 0;
    await vmState.submitForm();
    assert.equal(vmState.formSubmitError, '');
    assert.deepEqual(order(), ['pic', 'production-status']);
    assert.equal(state.reqs.at(-1).body.published_date, '2026-12-02');
    assert.equal(vmState.contents[0].production_status, 'creative:7');
});

test('createKonten edit form: an already Posted content keeps an editable tanggal tayang', async () => {
    const { state, fetchImpl } = createFakeBackend();
    const { createKonten } = await loadCreateKontenModule(fetchImpl);
    const vmState = createKonten(seededContents());
    vmState.contents[0].is_fixture = false;
    vmState.contents[0].production_status = 'creative:7';
    vmState.contents[0].published_date = '2026-12-01';
    state.record.production_status = 'creative:7';
    state.record.published_date = '2026-12-01';

    vmState.openEdit(vmState.contents[0]);
    assert.equal(vmState.formNeedsPublishedDate, true, 'date picker stays visible while Posted');
    assert.equal(vmState.form.published_date, '2026-12-01');

    // Saving without touching the date sends no status request.
    state.reqs.length = 0;
    await vmState.submitForm();
    assert.equal(state.reqs.filter((r) => r.method === 'PATCH').length, 0);

    // Correcting the date re-sends Posted with the new date only.
    vmState.openEdit(vmState.contents[0]);
    vmState.pickPublishedDate('2026-12-05');
    state.reqs.length = 0;
    await vmState.submitForm();
    const patches = state.reqs.filter((r) => r.method === 'PATCH');
    assert.equal(patches.length, 1);
    assert.ok(patches[0].url.endsWith('/production-status'));
    assert.deepEqual(patches[0].body, { production_status: 'creative:7', published_date: '2026-12-05' });
    assert.equal(vmState.contents[0].published_date, '2026-12-05');

    // Leaving Posted and coming back restores the stored date instead of overwriting it with today.
    vmState.openEdit(vmState.contents[0]);
    vmState.selectFormField('production_status', 'creative:5');
    vmState.selectFormField('production_status', 'creative:7');
    assert.equal(vmState.form.published_date, '2026-12-05');

    // Fixture content: Worksheet change to Posted stamps today locally and still shows the popup.
    const fixture = createKonten(seededContents());
    await fixture.updateContentProductionStatus(5, 'creative:7');
    assert.equal(fixture.contents.find((c) => c.id === 5).published_date, getTodayWibDate());
    assert.equal(fixture.postedInfo.open, true);
});

for (const type of ['Carousel', 'Singlepost']) {
    test(`createKonten edit form: ${type} saves and clears Talent and Status Talent through the API`, async () => {
        const { state, fetchImpl } = createFakeBackend();
        const { createKonten } = await loadCreateKontenModule(fetchImpl);
        const vmState = createKonten(seededContents());
        const content = vmState.contents.find((item) => item.type === type);
        content.is_fixture = false;
        content.talent_name = null;
        content.talent_status = null;
        state.record.talent_name = null;
        state.record.talent_status = null;
        const patches = () => state.reqs.filter((r) => r.method === 'PATCH');

        vmState.openEdit(content);
        vmState.selectFormField('talent_name', 'talentName:2');
        vmState.selectFormField('talent_status', 'talent:3');
        state.reqs.length = 0;
        await vmState.submitForm();
        assert.equal(vmState.formSubmitError, '');
        assert.deepEqual(patches().map((r) => [r.url.split('/').pop(), r.body]), [
            ['talent', { talent_name: 'talentName:2' }],
            ['talent-status', { talent_status: 'talent:3' }],
        ]);

        vmState.openEdit(vmState.contents.find((item) => item.id === content.id));
        vmState.selectFormField('talent_name', null);
        vmState.selectFormField('talent_status', null);
        state.reqs.length = 0;
        await vmState.submitForm();
        assert.equal(vmState.formSubmitError, '');
        assert.deepEqual(patches().map((r) => [r.url.split('/').pop(), r.body]), [
            ['talent', { talent_name: null }],
            ['talent-status', { talent_status: null }],
        ]);
    });
}
