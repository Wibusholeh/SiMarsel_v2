import assert from 'node:assert/strict';
import { test } from 'node:test';
import { loadCreativeDeskModule, plain } from './support/creativedesk-module.mjs';

const calls = [];
let reply = async () => ({ ok: true, status: 200, json: async () => ({ data: response }) });

class FakeCustomEvent {
    constructor(type, init = {}) {
        this.type = type;
        this.detail = init.detail;
    }
}

const mod = await loadCreativeDeskModule('contribution.js', {
    CustomEvent: FakeCustomEvent,
    document: { querySelector: () => ({ content: 'test-token' }) },
    fetch: async (url, options) => {
        calls.push({ url, options });

        return reply();
    },
});

const contribution = mod.default;
const { FILTER_ERROR_EVENT, FILTER_EVENT, OPTIONS_EVENT, RETRY_EVENT, barWidth, contextOf, createContributionPanel, isEmpty, mapContributions } = mod;
const decode = (url) => decodeURIComponent(url);

const division = (id, code, name) => ({ id, code_division: code, name });
const response = {
    filter: { mode: 'month', month: '2026-12', apps: [], types: [], statuses: [], division_ids: [], pic_ids: [] },
    is_empty: false,
    summary: { assigned_total: 6, completed_total: 4 },
    items: [
        { account_id: 2, fullname: 'Ayu Creative', username: 'ayu.crt', is_active: true, division: division(1, 'CRT', 'Creative'), assigned_count: 3, completed_count: 2 },
        { account_id: 2, fullname: 'Ayu Creative', username: 'ayu.crt', is_active: true, division: division(2, 'MKT', 'Marketing'), assigned_count: 2, completed_count: 1 },
        { account_id: 3, fullname: 'Bima Creative', username: 'bima.crt', is_active: false, division: division(1, 'CRT', 'Creative'), assigned_count: 1, completed_count: 0 },
    ],
    data_limitations: { contents_without_assignment_history_count: 2, invalid_assignment_event_count: 1 },
};

function makeTarget() {
    const listeners = new Map();
    const dispatched = [];

    return {
        dispatched,
        addEventListener(name, fn) {
            listeners.set(name, [...(listeners.get(name) ?? []), fn]);
        },
        removeEventListener(name, fn) {
            listeners.set(name, (listeners.get(name) ?? []).filter((item) => item !== fn));
        },
        dispatch(name, detail) {
            for (const fn of listeners.get(name) ?? []) fn({ detail });
        },
        dispatchEvent(event) {
            dispatched.push({ type: event.type, detail: event.detail });
            return true;
        },
        count(name) {
            return (listeners.get(name) ?? []).length;
        },
    };
}

test('rows keep both SAV-29 metrics separate per PIC and division, and totals come from the backend', () => {
    const panel = contribution();

    panel.show(response);
    assert.equal(panel.state, 'ready');
    assert.deepEqual(
        plain(panel.rows).map((row) => [row.key, row.fullname, row.isActive, row.division?.name, row.assigned, row.completed]),
        [
            ['2:1', 'Ayu Creative', true, 'Creative', 3, 2],
            ['2:2', 'Ayu Creative', true, 'Marketing', 2, 1],
            ['3:1', 'Bima Creative', false, 'Creative', 1, 0],
        ],
    );
    assert.equal(panel.assignedTotal, 6);
    assert.equal(panel.completedTotal, 4);
    assert.equal(panel.withoutHistory, 2);
    assert.equal(panel.invalidEvents, 1);
    assert.equal(panel.maxAssigned, 3);
    assert.equal(panel.maxCompleted, 2);
    assert.equal(barWidth(2, 3).toFixed(1), '66.7');
    assert.equal(barWidth(0, 3), 0);
});

test('a missing division is tolerated and keeps a distinct row key', () => {
    const mapped = mapContributions({ ...response, items: [{ ...response.items[0], division: null }] });

    assert.equal(mapped.rows[0].division, null);
    assert.equal(mapped.rows[0].key, '2:none');
    assert.equal(contextOf(mapped.rows[0], 'assigned').divisionId, null);
});

test('the metric context of a row carries accounts.id, division.id and the metric, and no link is built', () => {
    const [row] = mapContributions(response).rows;

    assert.deepEqual(plain(contextOf(row, 'completed')), { accountId: 2, divisionId: 1, metric: 'completed' });
});

test('zero counts differ from an empty response', () => {
    const panel = contribution();

    panel.show({ ...response, summary: { assigned_total: 0, completed_total: 0 }, items: [{ ...response.items[0], assigned_count: 0, completed_count: 0 }] });
    assert.equal(panel.state, 'ready');
    assert.equal(panel.rows[0].assigned, 0);

    panel.show({ is_empty: true, items: [], data_limitations: { contents_without_assignment_history_count: 4, invalid_assignment_event_count: 0 } });
    assert.equal(panel.state, 'empty');
    assert.equal(panel.rows.length, 0);
    assert.equal(panel.withoutHistory, 4);
    assert.equal(isEmpty(null), true);
});

test('load fetches GET /api/creative-desk/dashboard/pic-contributions with the global filter plus the panel Divisi and PIC controls', async () => {
    calls.length = 0;
    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: response }) });

    const panel = createContributionPanel();
    panel.globalFilter = { dateFrom: '2026-12-01', dateTo: '2026-12-31', apps: ['app:1'], types: ['Video'] };

    const pending = panel.load();
    assert.equal(panel.state, 'loading');
    await pending;
    assert.equal(decode(calls[0].url), '/api/creative-desk/dashboard/pic-contributions?date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&types[]=Video');
    assert.equal(panel.state, 'ready');

    await panel.filterBy(2, 7);
    assert.equal(decode(calls[1].url), '/api/creative-desk/dashboard/pic-contributions?date_from=2026-12-01&date_to=2026-12-31&apps[]=app:1&types[]=Video&division_ids[]=2&pic_ids[]=7');

    await panel.filterBy('', '');
    assert.equal(decode(calls[2].url).includes('division_ids'), false);
    assert.equal(decode(calls[2].url).includes('pic_ids'), false);
});

test('filter, options and retry events drive the panel, stale responses are ignored, and destroy detaches listeners', async () => {
    const target = makeTarget();
    const resolvers = [];
    const seen = [];
    const flush = () => new Promise((resolve) => setTimeout(resolve, 0));
    const panel = createContributionPanel({
        target,
        fetchContributions: (filter) => {
            seen.push(plain(filter));

            return new Promise((resolve, reject) => resolvers.push({ resolve, reject }));
        },
    });

    panel.init();
    assert.equal(target.count(FILTER_EVENT), 1);
    assert.equal(target.count(OPTIONS_EVENT), 1);
    assert.equal(target.count(RETRY_EVENT), 1);

    target.dispatch(OPTIONS_EVENT, { divisions: [{ value: 1, label: 'Creative' }], pics: [{ value: 2, label: 'Ayu Creative', isActive: true }] });
    assert.equal(panel.divisions.length, 1);
    assert.equal(panel.pics.length, 1);

    target.dispatch(FILTER_EVENT, { filter: { types: ['Video'] } });
    target.dispatch(FILTER_EVENT, { filter: { types: ['Carousel'] } });
    assert.deepEqual(seen, [{ types: ['Video'] }, { types: ['Carousel'] }]);

    resolvers[1].resolve({ ...response, items: [response.items[2]], summary: { assigned_total: 1, completed_total: 0 } });
    await flush();
    resolvers[0].resolve(response);
    await flush();
    assert.equal(panel.rows.length, 1);

    target.dispatch(RETRY_EVENT, { panel: 'queue' });
    assert.equal(seen.length, 2);
    target.dispatch(RETRY_EVENT, { panel: 'contribution' });
    assert.equal(seen.length, 3);
    assert.deepEqual(seen[2], { types: ['Carousel'] });

    panel.destroy();
    assert.equal(target.count(FILTER_EVENT), 0);
    assert.equal(target.count(OPTIONS_EVENT), 0);
    assert.equal(target.count(RETRY_EVENT), 0);
});

test('API errors and malformed payloads enter error state without stale rows, and 422 is forwarded to the global filter', async () => {
    const target = makeTarget();
    const panel = createContributionPanel({ target });
    panel.show(response);

    reply = async () => ({ ok: false, status: 422, json: async () => ({ message: 'Apps tidak ditemukan.', errors: { 'apps.0': ['Apps tidak ditemukan.'] } }) });
    await panel.load();
    assert.equal(panel.state, 'error');
    assert.equal(panel.rows.length, 0);
    assert.equal(panel.error.kind, 'validation');
    assert.equal(target.dispatched[0].type, FILTER_ERROR_EVENT);

    reply = async () => {
        throw new TypeError('Failed to fetch');
    };
    await panel.load();
    assert.equal(panel.error.kind, 'network');
    assert.equal(target.dispatched.length, 1);

    reply = async () => ({ ok: true, status: 200, json: async () => ({ data: { summary: {} } }) });
    await panel.load();
    assert.equal(panel.error.kind, 'invalid');
    assert.equal(panel.errorMessage, 'Format data kontribusi PIC Produksi tidak sesuai.');

    assert.throws(() => mapContributions({ items: [{ account_id: '2', assigned_count: 1, completed_count: 1 }] }), { name: 'TypeError' });
    assert.throws(() => mapContributions({ items: [{ account_id: 2, assigned_count: -1, completed_count: 1 }] }), { name: 'TypeError' });
});
