import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import { getTodayWibDate } from '../../resources/js/pages/create-konten/state.js';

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
    fetchContentWorkflow,
    formatWibTimestamp,
    mapDeadlineHistoryItem,
    mergeWorkflowDeadlineState,
    updateContentDeadline,
} = await import('../../resources/js/pages/create-konten/api.js');

test('fetchContentWorkflow calls GET /api/creative-desk/contents/{id}/workflow with JSON and CSRF headers', async () => {
    calls.length = 0;
    nextReply = async () => ({
        ok: true,
        status: 200,
        json: async () => ({
            data: {
                id: 1,
                upload_date: '2026-12-15',
                archived: false,
                deadline_history: [
                    {
                        id: 10,
                        field: 'upload_date',
                        from_value: null,
                        to_value: '2026-12-15',
                        reason: null,
                        is_initial: true,
                        user_id: 2,
                        actor_fullname: 'Rina Coordinator',
                        at: '2026-12-03T09:20:00+07:00',
                    },
                ],
            },
        }),
    });

    const data = await fetchContentWorkflow(1);

    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/api/creative-desk/contents/1/workflow');
    assert.equal(calls[0].options.method, 'GET');
    assert.equal(calls[0].options.headers['X-CSRF-TOKEN'], 'csrf-test-token');
    assert.equal(calls[0].options.headers.Accept, 'application/json');
    assert.equal(data.upload_date, '2026-12-15');
    assert.equal(data.deadline_history.length, 1);
});

test('updateContentDeadline sends initial deadline without reason, changed deadline with trimmed reason, and skips unchanged date', async () => {
    calls.length = 0;
    nextReply = async () => ({
        ok: true,
        status: 200,
        json: async () => ({
            data: {
                id: 5,
                upload_date: '2026-12-10',
                deadline_history: [],
            },
        }),
    });

    // 1. Initial deadline assignment (no reason sent)
    const initialRes = await updateContentDeadline(5, {
        currentUploadDate: null,
        uploadDate: '2026-12-10',
        reason: '',
    });
    assert.equal(initialRes.skipped, false);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/api/creative-desk/contents/5/deadline');
    assert.equal(calls[0].options.method, 'PATCH');
    assert.deepEqual(JSON.parse(calls[0].options.body), { upload_date: '2026-12-10' });

    // 2. Same date -> no-op, zero HTTP requests
    const unchangedRes = await updateContentDeadline(5, {
        currentUploadDate: '2026-12-10',
        uploadDate: '2026-12-10',
        reason: 'Tidak dipakai',
    });
    assert.equal(unchangedRes.skipped, true);
    assert.equal(calls.length, 1);

    // 3. Existing deadline changed -> sends trimmed reason
    const changedRes = await updateContentDeadline(5, {
        currentUploadDate: '2026-12-10',
        uploadDate: '2026-12-15',
        reason: '  Menunggu revisi audio  ',
    });
    assert.equal(changedRes.skipped, false);
    assert.equal(calls.length, 2);
    assert.deepEqual(JSON.parse(calls[1].options.body), {
        upload_date: '2026-12-15',
        reason: 'Menunggu revisi audio',
    });
});

test('mergeWorkflowDeadlineState maps backend deadline_history, keeps non-deadline events, and handles empty or null reason', () => {
    const existing = {
        id: 1,
        upload_date: '2026-11-28',
        archived: false,
        events: [
            { id: 99, field: 'production_status', from_value: 'Editing', to_value: 'QC', reason: null, actor_name: 'Editor 01', actor_active: true, at: '2026-11-26 09:30 WIB' },
            { id: 1, field: 'upload_date', from_value: null, to_value: '2026-11-28', reason: null, actor_name: 'Lokal Lama', actor_active: true, at: 'lama' },
        ],
    };

    const merged = mergeWorkflowDeadlineState(
        existing,
        {
            upload_date: '2026-12-15',
            archived: false,
            deadline_history: [
                {
                    id: 30,
                    field: 'upload_date',
                    from_value: '2026-12-10',
                    to_value: '2026-12-15',
                    reason: 'Menunggu revisi audio',
                    is_initial: false,
                    user_id: 1,
                    actor_fullname: 'Rina Coordinator',
                    at: '2026-12-03T09:20:00+07:00',
                },
                {
                    id: 29,
                    field: 'upload_date',
                    from_value: null,
                    to_value: '2026-12-10',
                    reason: null,
                    is_initial: true,
                    user_id: 4,
                    actor_fullname: 'Budi Former',
                    actor_is_active: false,
                    at: '2026-12-01T08:00:00+07:00',
                },
            ],
        },
        '2026-12-03',
    );

    assert.equal(merged.upload_date, '2026-12-15');
    assert.equal(merged.deadline_state, 'upcoming');
    assert.equal(merged.events.length, 3);
    assert.equal(merged.events[0].actor_name, 'Rina Coordinator');
    assert.equal(merged.events[0].reason, 'Menunggu revisi audio');
    assert.equal(merged.events[0].at, '2026-12-03 09:20 WIB');
    assert.equal(merged.events[1].from_value, null);
    assert.equal(merged.events[1].reason, null);
    assert.equal(merged.events[1].is_initial, true);
    assert.equal(merged.events[1].actor_name, 'Budi Former');
    assert.equal(merged.events[1].actor_active, false);
    assert.equal(merged.events[2].field, 'production_status');

    // Empty deadline_history clears stale upload_date events while preserving non-deadline events
    const emptyMerged = mergeWorkflowDeadlineState(existing, { upload_date: null, deadline_history: [] });
    assert.equal(emptyMerged.upload_date, null);
    assert.equal(emptyMerged.deadline_state, 'none');
    assert.equal(emptyMerged.events.length, 1);
    assert.equal(emptyMerged.events[0].field, 'production_status');

    assert.equal(formatWibTimestamp('2026-12-03T02:20:00Z'), '2026-12-03 09:20 WIB');
    assert.equal(mapDeadlineHistoryItem({ id: 1, to_value: '2026-12-10', actor_fullname: null }).actor_name, 'Pengguna tidak diketahui');
});

test('describeCreateKontenError maps 422 validation/archived, 404, 401/419, and network failures', () => {
    const valErr = describeCreateKontenError({
        status: 422,
        data: {
            message: 'Validasi gagal.',
            errors: {
                upload_date: ['Format deadline harus YYYY-MM-DD.'],
                reason: ['Alasan perubahan deadline wajib diisi.'],
            },
        },
    });
    assert.equal(valErr.kind, 'validation');
    assert.equal(valErr.fields.upload_date, 'Format deadline harus YYYY-MM-DD.');
    assert.equal(valErr.fields.reason, 'Alasan perubahan deadline wajib diisi.');
    assert.equal(valErr.fields.deadline_reason, 'Alasan perubahan deadline wajib diisi.');

    const archivedErr = describeCreateKontenError({
        status: 422,
        data: {
            message: 'Konten sudah diarsipkan dan tidak dapat diubah.',
            errors: { content: ['Konten sudah diarsipkan dan tidak dapat diubah.'] },
        },
    });
    assert.equal(archivedErr.kind, 'validation');
    assert.equal(archivedErr.message, 'Konten sudah diarsipkan dan tidak dapat diubah.');

    assert.equal(describeCreateKontenError({ status: 404, data: {} }).kind, 'not-found');
    assert.equal(describeCreateKontenError({ status: 401, data: {} }).kind, 'session');
    assert.equal(describeCreateKontenError({ status: 419, data: {} }).kind, 'session');
    assert.equal(describeCreateKontenError(new TypeError('Failed to fetch')).kind, 'network');
});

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

function createDeferred() {
    let resolve;
    let reject;
    const promise = new Promise((res, rej) => {
        resolve = res;
        reject = rej;
    });
    return { promise, resolve, reject };
}

test('stale GET /workflow from openDetail is ignored after PATCH /deadline succeeds', async () => {
    const staleGet = createDeferred();
    let getCount = 0;

    const { createKonten } = await loadCreateKontenModule(async (url, options = {}) => {
        if (options.method === 'PATCH' && url.endsWith('/deadline')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    data: {
                        id: 1,
                        upload_date: '2026-12-12',
                        archived: false,
                        deadline_history: [
                            {
                                id: 501,
                                field: 'upload_date',
                                from_value: '2026-12-10',
                                to_value: '2026-12-12',
                                reason: 'Revisi jadwal',
                                is_initial: false,
                                user_id: 1,
                                actor_fullname: 'Admin',
                                at: '2026-12-07T10:00:00+07:00',
                            },
                        ],
                    },
                }),
            };
        }
        if (url.endsWith('/workflow')) {
            getCount += 1;
            if (getCount === 1) {
                return staleGet.promise;
            }
        }
        return { ok: true, status: 200, json: async () => ({ data: null }) };
    });

    const vmState = createKonten(seededContents());
    vmState.contents[0].is_fixture = false;
    vmState.contents[0].upload_date = '2026-12-10';

    // Start Detail load (GET #1 is held)
    vmState.openDetail(1);
    assert.equal(vmState.historyState, 'loading');

    // User opens modal & saves new deadline 2026-12-12 before stale GET #1 finishes
    vmState.openDeadlineModal();
    vmState.deadlineDraftDate = '2026-12-12';
    vmState.deadlineDraftReason = 'Revisi jadwal';
    await vmState.saveDeadlineChange();

    assert.equal(vmState.selectedContent.upload_date, '2026-12-12');
    assert.equal(vmState.selectedContent.events[0].to_value, '2026-12-12');
    assert.equal(vmState.selectedContent.events[0].reason, 'Revisi jadwal');

    // Release stale GET #1 carrying old 2026-12-10 & old history
    staleGet.resolve({
        ok: true,
        status: 200,
        json: async () => ({
            data: {
                id: 1,
                upload_date: '2026-12-10',
                archived: false,
                deadline_history: [
                    {
                        id: 100,
                        field: 'upload_date',
                        from_value: null,
                        to_value: '2026-12-10',
                        reason: null,
                        is_initial: true,
                        user_id: 1,
                        actor_fullname: 'Admin',
                        at: '2026-12-01T09:00:00+07:00',
                    },
                ],
            },
        }),
    });
    await new Promise((r) => setTimeout(r, 20));

    // Must still keep 2026-12-12 and latest history!
    assert.equal(vmState.selectedContent.upload_date, '2026-12-12');
    assert.equal(vmState.selectedContent.events[0].to_value, '2026-12-12');
    assert.equal(vmState.selectedContent.events[0].reason, 'Revisi jadwal');
    assert.equal(vmState.historyState, 'success');
});

test('stale GET /workflow from syncEditDeadlineFromBackend is ignored after submitForm PATCH /deadline succeeds', async () => {
    const staleEditGet = createDeferred();

    const { createKonten } = await loadCreateKontenModule(async (url, options = {}) => {
        if (options.method === 'PATCH' && url.endsWith('/deadline')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    data: {
                        id: 1,
                        upload_date: '2026-12-12',
                        archived: false,
                        deadline_history: [
                            {
                                id: 601,
                                field: 'upload_date',
                                from_value: '2026-12-10',
                                to_value: '2026-12-12',
                                reason: 'Jadwal studio mundur',
                                is_initial: false,
                                user_id: 1,
                                actor_fullname: 'Admin',
                                at: '2026-12-07T11:00:00+07:00',
                            },
                        ],
                    },
                }),
            };
        }
        if (url.endsWith('/workflow')) {
            return staleEditGet.promise;
        }
        return { ok: true, status: 200, json: async () => ({ data: null }) };
    });

    const vmState = createKonten(seededContents());
    vmState.contents[0].is_fixture = false;
    vmState.contents[0].upload_date = '2026-12-10';

    // Open Edit -> triggers syncEditDeadlineFromBackend (GET held)
    vmState.openEdit(vmState.contents[0]);
    vmState.pickFormDeadline('2026-12-12');
    vmState.form.deadline_reason = 'Jadwal studio mundur';
    await vmState.submitForm();

    assert.equal(vmState.formSubmitError, '');
    assert.equal(Object.keys(vmState.formErrors).length, 0);
    assert.equal(vmState.selectedContent.upload_date, '2026-12-12');
    assert.equal(vmState.selectedContent.events[0].to_value, '2026-12-12');

    // Release stale GET from openEdit carrying old 2026-12-10
    staleEditGet.resolve({
        ok: true,
        status: 200,
        json: async () => ({
            data: {
                id: 1,
                upload_date: '2026-12-10',
                archived: false,
                deadline_history: [
                    {
                        id: 100,
                        field: 'upload_date',
                        from_value: null,
                        to_value: '2026-12-10',
                        reason: null,
                        is_initial: true,
                        user_id: 1,
                        actor_fullname: 'Admin',
                        at: '2026-12-01T09:00:00+07:00',
                    },
                ],
            },
        }),
    });
    await new Promise((r) => setTimeout(r, 20));

    assert.equal(vmState.selectedContent.upload_date, '2026-12-12');
    assert.equal(vmState.selectedContent.events[0].to_value, '2026-12-12');
    assert.equal(vmState.selectedContent.events[0].reason, 'Jadwal studio mundur');
});

test('mergeWorkflowDeadlineState classifies past, today, upcoming, none, Ready, Posted, and month/year boundaries using WIB reference date', () => {
    const baseUnpublished = { id: 1, production_status: 'creative:4', published_date: null, published_url: null, events: [] };

    // 1. Past deadline (Dec 1 opened on Dec 7 -> Overdue, not Upcoming)
    const past = mergeWorkflowDeadlineState(baseUnpublished, { upload_date: '2026-12-01', deadline_history: [] }, '2026-12-07');
    assert.equal(past.deadline_state, 'overdue');
    assert.equal(past.deadline_note, 'Lewat 6 hari');

    // 2. Ready / Upload (creative:6, unpublished) past deadline stays Overdue (#198)
    const readyPast = mergeWorkflowDeadlineState(
        { ...baseUnpublished, production_status: 'creative:6' },
        { upload_date: '2026-12-01', production_status: 'creative:6', deadline_history: [] },
        '2026-12-07',
    );
    assert.equal(readyPast.deadline_state, 'overdue');
    assert.equal(readyPast.deadline_note, 'Lewat 6 hari');

    // 3. Posted -> Revision (creative:5) with published_date/url still stored returns to Overdue (#198)
    const revertedToRevision = mergeWorkflowDeadlineState(
        { ...baseUnpublished, production_status: 'creative:5', published_date: '2026-12-02', published_url: 'https://example.com/post' },
        { upload_date: '2026-12-01', production_status: 'creative:5', deadline_history: [] },
        '2026-12-08',
    );
    assert.equal(revertedToRevision.production_status, 'creative:5');
    assert.equal(revertedToRevision.deadline_state, 'overdue');
    assert.equal(revertedToRevision.deadline_note, 'Lewat 7 hari');

    // 4. Ready (creative:6, unpublished) past deadline stays Overdue (#198)
    const readyPastDec8 = mergeWorkflowDeadlineState(
        { ...baseUnpublished, production_status: 'creative:6' },
        { upload_date: '2026-12-01', production_status: 'creative:6', deadline_history: [] },
        '2026-12-08',
    );
    assert.equal(readyPastDec8.deadline_state, 'overdue');
    assert.equal(readyPastDec8.deadline_note, 'Lewat 7 hari');

    // 5. Posted again (creative:7) exits deadline monitoring even if upload_date is in the past (#198)
    const postedByStatus = mergeWorkflowDeadlineState(
        { ...baseUnpublished, production_status: 'creative:7', published_date: '2026-12-02' },
        { upload_date: '2026-12-01', production_status: 'creative:7', deadline_history: [] },
        '2026-12-08',
    );
    assert.equal(postedByStatus.deadline_state, 'done');
    assert.equal(postedByStatus.deadline_note, 'Selesai tayang');

    // 4. Today deadline
    const today = mergeWorkflowDeadlineState(baseUnpublished, { upload_date: '2026-12-07', deadline_history: [] }, '2026-12-07');
    assert.equal(today.deadline_state, 'today');
    assert.equal(today.deadline_note, 'Hari ini');

    // 5. Upcoming deadline
    const upcoming = mergeWorkflowDeadlineState(baseUnpublished, { upload_date: '2026-12-10', deadline_history: [] }, '2026-12-07');
    assert.equal(upcoming.deadline_state, 'upcoming');
    assert.equal(upcoming.deadline_note, '3 hari lagi');

    // 6. No deadline is never Overdue
    const noDeadline = mergeWorkflowDeadlineState(baseUnpublished, { upload_date: null, deadline_history: [] }, '2026-12-07');
    assert.equal(noDeadline.deadline_state, 'none');
    assert.equal(noDeadline.deadline_note, 'Belum ditetapkan');

    // 7. Month boundary (Nov 30 -> Dec 1 = +1 day) & Year boundary (Dec 31 -> Jan 1 = +1 day, and reverse = -1 day)
    const crossMonth = mergeWorkflowDeadlineState(baseUnpublished, { upload_date: '2026-12-01', deadline_history: [] }, '2026-11-30');
    assert.equal(crossMonth.deadline_state, 'upcoming');
    assert.equal(crossMonth.deadline_note, '1 hari lagi');

    const crossYearUpcoming = mergeWorkflowDeadlineState(baseUnpublished, { upload_date: '2027-01-01', deadline_history: [] }, '2026-12-31');
    assert.equal(crossYearUpcoming.deadline_state, 'upcoming');
    assert.equal(crossYearUpcoming.deadline_note, '1 hari lagi');

    const crossYearOverdue = mergeWorkflowDeadlineState(baseUnpublished, { upload_date: '2026-12-31', deadline_history: [] }, '2027-01-01');
    assert.equal(crossYearOverdue.deadline_state, 'overdue');
    assert.equal(crossYearOverdue.deadline_note, 'Lewat 1 hari');

    // 8. UTC Dec 31 18:00Z is already 2027-01-01 01:00 in Asia/Jakarta (WIB)
    assert.equal(getTodayWibDate(new Date('2026-12-31T18:00:00Z')), '2027-01-01');
});

test('fixture contents from INITIAL_CONTENTS cannot mutate backend deadline via saveDeadlineChange or submitForm', async () => {
    const fetchCalls = [];
    const { createKonten } = await loadCreateKontenModule(async (url, options = {}) => {
        fetchCalls.push({ url, options });
        return { ok: true, status: 200, json: async () => ({ data: null }) };
    });

    const vmState = createKonten(seededContents());
    assert.equal(vmState.contents[0].id, 1);
    assert.equal(vmState.contents[0].is_fixture, true);

    // 1. openDetail & saveDeadlineChange on fixture ID=1 must not send GET/PATCH to server
    vmState.openDetail(1);
    assert.equal(vmState.historyState, 'success');
    vmState.openDeadlineModal();
    vmState.deadlineDraftDate = '2026-12-15';
    vmState.deadlineDraftReason = 'Tes ubah fixture';
    await vmState.saveDeadlineChange();

    assert.equal(fetchCalls.length, 0);
    assert.match(vmState.deadlineSubmitError, /Data contoh tidak dapat mengubah deadline di server/);

    // 2. openEdit & submitForm with deadline change on fixture ID=1 must not send GET/PATCH to server
    vmState.openEdit(vmState.contents[0]);
    vmState.pickFormDeadline('2026-12-16');
    vmState.form.deadline_reason = 'Tes edit fixture';
    await vmState.submitForm();

    assert.equal(fetchCalls.length, 0);
    assert.match(vmState.formSubmitError, /Data contoh tidak dapat mengubah deadline di server/);
});

test('create flow resets prior History error and invalidates pending History request from previous content', async () => {
    const pendingHistoryGet = createDeferred();

    const { createKonten } = await loadCreateKontenModule(async (url) => {
        if (url === '/api/creative-desk/contents/1') {
            return pendingHistoryGet.promise;
        }
        if (url === '/api/creative-desk/contents') {
            return { ok: true, status: 201, json: async () => ({ data: { id: 90, type: 'Video', type_no: 1, app: 'app:1', title: 'Baru', priority: 'priority:1', production_status: 'creative:1', pic_account_id: 7, pic_division_id: 1, sheet: {}, assignment_history: [], production_status_history: [] } }) };
        }
        return { ok: true, status: 200, json: async () => ({ data: null }) };
    });

    const vmState = createKonten(seededContents());
    vmState.contents[0].is_fixture = false;
    vmState.options.editors = [{ id: 7, fullname: 'Sari', active: true, division_id: 1, division_name: 'Creative' }];

    // Case A: Prior content had an error in History, then user creates a new content
    vmState.selectedId = 1;
    vmState.historyState = 'error';
    vmState.historyError = 'Gagal memuat riwayat dari konten sebelumnya.';

    vmState.openCreate();
    vmState.form.app = 'app:1';
    vmState.form.title = 'Konten Baru Setelah Error';
    vmState.form.editor_account_id = 7;
    await vmState.submitForm();
    await new Promise((r) => setTimeout(r, 250));

    assert.equal(vmState.view, 'detail');
    assert.equal(vmState.historyState, 'success');
    assert.equal(vmState.historyError, '');

    // Case B: Prior content has a pending GET /workflow that rejects after Create opens Detail
    vmState.openDetail(1);
    assert.equal(vmState.historyState, 'loading');

    vmState.openCreate();
    vmState.form.app = 'app:1';
    vmState.form.title = 'Konten Baru Saat Request Lama Tertunda';
    vmState.form.editor_account_id = 7;
    await vmState.submitForm();
    await new Promise((r) => setTimeout(r, 250));

    assert.equal(vmState.view, 'detail');
    assert.equal(vmState.historyState, 'success');
    assert.equal(vmState.historyError, '');

    pendingHistoryGet.reject(new Error('Network error dari konten lama'));
    await new Promise((r) => setTimeout(r, 30));

    assert.equal(vmState.historyState, 'success');
    assert.equal(vmState.historyError, '');
});
