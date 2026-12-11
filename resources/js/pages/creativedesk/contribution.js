// PIC Produksi contribution panel (SAV-30) and API integration (SAV-31).
// Rows, counts, totals and data limitations come from SAV-29
// (GET /api/creative-desk/dashboard/pic-contributions); the two metrics stay separate and are never
// summed, recalculated or redefined here. One row is one PIC (accounts.id) in one content division.
import { describeError, fetchDashboard } from './api';

export const FILTER_EVENT = 'creativedesk-filter-change';
export const OPTIONS_EVENT = 'creativedesk-filter-options';
export const FILTER_ERROR_EVENT = 'creativedesk-filter-error';
export const RETRY_EVENT = 'creativedesk-retry';
const PANEL_KEY = 'contribution';
const INVALID = 'Format data kontribusi PIC Produksi tidak sesuai.';

export const isEmpty = (data) => !data || data.is_empty === true || !data.items?.length;

export const formatCount = (value) => value.toLocaleString('id-ID');

// Bar width is visual only: proportional to the largest value of the same metric, never a new figure.
export function barWidth(value, max = 0) {
    if (max <= 0 || value <= 0) {
        return 0;
    }

    return Math.min((value / max) * 100, 100);
}

// Context a Worksheet drilldown needs (SAV-9). Links are not rendered yet: the Worksheet backend must
// apply pic_metric first (docs/creative-desk-worksheet-deeplink.md), so the row only exposes its ids.
export const contextOf = (row, metric) => ({ accountId: row.accountId, divisionId: row.division?.id ?? null, metric });

const isCount = (value) => typeof value === 'number' && Number.isFinite(value) && value >= 0;

// Map SAV-29 `data` keeping both metrics as separate properties.
export function mapContributions(data) {
    if (!data || typeof data !== 'object' || !Array.isArray(data.items)) {
        throw new TypeError(INVALID);
    }

    const rows = data.items.map((item) => {
        if (!item || typeof item !== 'object' || !Number.isInteger(item.account_id) || !isCount(item.assigned_count) || !isCount(item.completed_count)) {
            throw new TypeError(INVALID);
        }

        const division = item.division && Number.isInteger(item.division.id)
            ? { id: item.division.id, code: item.division.code_division ?? null, name: item.division.name ?? null }
            : null;

        return {
            key: `${item.account_id}:${division?.id ?? 'none'}`,
            accountId: item.account_id,
            fullname: item.fullname ?? `Akun #${item.account_id}`,
            isActive: item.is_active !== false,
            division,
            assigned: item.assigned_count,
            completed: item.completed_count,
        };
    });

    return {
        rows,
        assignedTotal: isCount(data.summary?.assigned_total) ? data.summary.assigned_total : null,
        completedTotal: isCount(data.summary?.completed_total) ? data.summary.completed_total : null,
        withoutHistory: data.data_limitations?.contents_without_assignment_history_count ?? 0,
        invalidEvents: data.data_limitations?.invalid_assignment_event_count ?? 0,
    };
}

export function createContributionPanel({
    fetchContributions = (filter) => fetchDashboard('pic-contributions', filter),
    target = typeof window !== 'undefined' ? window : null,
} = {}) {
    let requestId = 0;
    let onFilter = null;
    let onOptions = null;
    let onRetry = null;

    return {
        state: 'pending',
        rows: [],
        assignedTotal: null,
        completedTotal: null,
        withoutHistory: 0,
        invalidEvents: 0,
        divisions: [],
        pics: [],
        divisionId: '',
        picId: '',
        globalFilter: {},
        activeFilter: null,
        error: null,
        errorMessage: '',
        formatCount,
        contextOf,

        get maxAssigned() {
            return this.rows.reduce((max, row) => Math.max(max, row.assigned), 0);
        },

        get maxCompleted() {
            return this.rows.reduce((max, row) => Math.max(max, row.completed), 0);
        },

        barWidth,

        init() {
            if (!target) return;

            onFilter = (event) => {
                this.globalFilter = event.detail?.filter ?? {};
                this.load();
            };
            onOptions = (event) => {
                this.divisions = event.detail?.divisions ?? [];
                this.pics = event.detail?.pics ?? [];
            };
            onRetry = (event) => {
                if (event.detail?.panel === PANEL_KEY) {
                    this.retry();
                }
            };

            target.addEventListener(FILTER_EVENT, onFilter);
            target.addEventListener(OPTIONS_EVENT, onOptions);
            target.addEventListener(RETRY_EVENT, onRetry);
        },

        destroy() {
            if (!target) return;

            if (onFilter) target.removeEventListener(FILTER_EVENT, onFilter);
            if (onOptions) target.removeEventListener(OPTIONS_EVENT, onOptions);
            if (onRetry) target.removeEventListener(RETRY_EVENT, onRetry);
            onFilter = onOptions = onRetry = null;
        },

        // Divisi and PIC Produksi are panel-level controls on top of the global filter (SAV-30).
        filterBy(divisionId, picId) {
            this.divisionId = divisionId;
            this.picId = picId;

            return this.load();
        },

        // Apply SAV-29 `data`; an empty response (is_empty) differs from rows with zero counts.
        show(data) {
            this.error = null;
            this.errorMessage = '';

            if (isEmpty(data)) {
                this.rows = [];
                this.assignedTotal = this.completedTotal = null;
                this.withoutHistory = data?.data_limitations?.contents_without_assignment_history_count ?? 0;
                this.invalidEvents = data?.data_limitations?.invalid_assignment_event_count ?? 0;
                this.state = 'empty';

                return;
            }

            const mapped = mapContributions(data);
            this.rows = mapped.rows;
            this.assignedTotal = mapped.assignedTotal;
            this.completedTotal = mapped.completedTotal;
            this.withoutHistory = mapped.withoutHistory;
            this.invalidEvents = mapped.invalidEvents;
            this.state = 'ready';
        },

        // Fetch GET /api/creative-desk/dashboard/pic-contributions for global filter + panel controls; ignores stale replies.
        async load() {
            const id = ++requestId;
            const filter = { ...this.globalFilter };
            if (this.divisionId !== '') filter.divisionIds = [this.divisionId];
            if (this.picId !== '') filter.picIds = [this.picId];

            this.activeFilter = filter;
            this.state = 'loading';
            this.error = null;
            this.errorMessage = '';

            try {
                const data = await fetchContributions(filter);
                if (id !== requestId) return;

                if (!data || typeof data !== 'object' || !Array.isArray(data.items)) {
                    throw new TypeError(INVALID);
                }

                this.show(data);
            } catch (err) {
                if (id !== requestId) return;

                this.rows = [];
                this.assignedTotal = this.completedTotal = null;
                this.withoutHistory = this.invalidEvents = 0;
                this.error = err instanceof TypeError && err.message === INVALID
                    ? { kind: 'invalid', message: err.message, fields: {} }
                    : describeError(err);
                this.errorMessage = this.error.message;
                this.state = 'error';

                if (this.error.kind === 'validation' && typeof target?.dispatchEvent === 'function' && typeof CustomEvent === 'function') {
                    target.dispatchEvent(new CustomEvent(FILTER_ERROR_EVENT, { detail: this.error }));
                }
            }
        },

        retry() {
            return this.load();
        },
    };
}

export default () => createContributionPanel();
