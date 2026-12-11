// Worksheet Deep-Link Filter Contract (SAV-33 / parent SAV-9).
// Defines parameter names, valid values, source identifiers, and Dashboard-indicator-to-Worksheet
// parameter mapping. Pure contract module: no DOM, no URL reading, no routing (owned by SAV-32 & SAV-46).

export const WORKSHEET_PATH = '/creative-desk/create-konten';

export const CONTENT_TYPES = Object.freeze(['Video', 'Carousel', 'Singlepost']);
export const DEADLINE_CATEGORIES = Object.freeze(['upcoming', 'due_today', 'overdue']);
export const QUEUE_GROUPS = Object.freeze(['script', 'editing', 'qc', 'revision', 'upload']);
export const CONTRIBUTION_METRICS = Object.freeze(['assigned', 'completed']);
export const NON_DRILLDOWN_INDICATORS = Object.freeze(['calendar_target', 'individual_kpi']);

const APP_ID_PATTERN = /^app:\d+$/;
const STATUS_ID_PATTERN = /^creative:\d+$/;
const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;
const ISO_MONTH_PATTERN = /^\d{4}-(0[1-9]|1[0-2])$/;

const isPositiveInt = (value) => Number.isInteger(value) && value > 0;
const isAppId = (value) => typeof value === 'string' && APP_ID_PATTERN.test(value);
const isStatusId = (value) => typeof value === 'string' && STATUS_ID_PATTERN.test(value);
const isType = (value) => CONTENT_TYPES.includes(value);
const isDate = (value) => typeof value === 'string' && ISO_DATE_PATTERN.test(value);
const isMonth = (value) => typeof value === 'string' && ISO_MONTH_PATTERN.test(value);

function uniqueValid(values, predicate) {
    if (!Array.isArray(values)) return [];

    return [...new Set(values.filter(predicate))];
}

// Every active global dimension filter also shapes the Dashboard count (SAV-23 / SAV-26 apply them through
// contentsQuery), so all of them are forwarded; only empty ones are left out.
function dimensionParams(globalFilter = {}) {
    const params = {};
    const apps = uniqueValid(globalFilter.apps, isAppId);
    const types = uniqueValid(globalFilter.types, isType);
    const statuses = uniqueValid(globalFilter.statuses, isStatusId);
    const divisionIds = uniqueValid(globalFilter.divisionIds ?? globalFilter.division_ids, isPositiveInt);
    const picIds = uniqueValid(globalFilter.picIds ?? globalFilter.pic_ids, isPositiveInt);

    if (apps.length > 0) params.apps = apps;
    if (types.length > 0) params.types = types;
    if (statuses.length > 0) params.statuses = statuses;
    if (divisionIds.length > 0) params.division_ids = divisionIds;
    if (picIds.length > 0) params.pic_ids = picIds;

    return params;
}

// Active Dashboard period: either `month` or `date_from`/`date_to`, never both.
function periodParams(globalFilter = {}) {
    const month = globalFilter.month;
    const dateFrom = globalFilter.dateFrom ?? globalFilter.date_from;
    const dateTo = globalFilter.dateTo ?? globalFilter.date_to;

    if (isMonth(month) && !dateFrom && !dateTo) {
        return { month };
    }

    const params = {};
    if (isDate(dateFrom)) params.date_from = dateFrom;
    if (isDate(dateTo)) params.date_to = dateTo;

    return params;
}

// Serialize a deep-link parameter object into a query string.
// Empty/null/invalid fields are omitted; arrays are deduplicated.
export function toWorksheetQuery(params = {}) {
    const query = new URLSearchParams();

    if (DEADLINE_CATEGORIES.includes(params.deadline)) {
        query.set('deadline', params.deadline);
    }

    if (QUEUE_GROUPS.includes(params.queue_group)) {
        query.set('queue_group', params.queue_group);
    }

    for (const picId of uniqueValid(params.pic_ids, isPositiveInt)) {
        query.append('pic_ids[]', String(picId));
    }

    if (CONTRIBUTION_METRICS.includes(params.pic_metric)) {
        query.set('pic_metric', params.pic_metric);
    }

    if (isMonth(params.month) && !params.date_from && !params.date_to) {
        query.set('month', params.month);
    } else {
        if (isDate(params.date_from)) query.set('date_from', params.date_from);
        if (isDate(params.date_to)) query.set('date_to', params.date_to);
    }

    for (const app of uniqueValid(params.apps, isAppId)) {
        query.append('apps[]', app);
    }

    for (const type of uniqueValid(params.types, isType)) {
        query.append('types[]', type);
    }

    for (const status of uniqueValid(params.statuses, isStatusId)) {
        query.append('statuses[]', status);
    }

    for (const divisionId of uniqueValid(params.division_ids, isPositiveInt)) {
        query.append('division_ids[]', String(divisionId));
    }

    return query.toString();
}

export function toWorksheetUrl(params = {}) {
    const query = toWorksheetQuery(params);

    return `${WORKSHEET_PATH}${query ? `?${query}` : ''}`;
}

function finalize(params) {
    const query = toWorksheetQuery(params);

    return {
        path: WORKSHEET_PATH,
        params,
        query,
        url: `${WORKSHEET_PATH}${query ? `?${query}` : ''}`,
    };
}

// SAV-6 (SAV-23 / SAV-56): Deadline Monitoring category -> Worksheet deep-link.
// The category range replaces the active period; open-ended overdue sends only date_to.
// Returns null when category is invalid or both deadline bounds are null (no overlap with active period).
export function buildDeadlineDeepLink(category, globalFilter = {}) {
    if (!category || !DEADLINE_CATEGORIES.includes(category.key)) {
        return null;
    }

    const dateFrom = isDate(category.deadline_from) ? category.deadline_from : null;
    const dateTo = isDate(category.deadline_to) ? category.deadline_to : null;

    if (!dateFrom && !dateTo) {
        return null;
    }

    const params = { deadline: category.key };

    if (dateFrom) params.date_from = dateFrom;
    if (dateTo) params.date_to = dateTo;

    return finalize({ ...params, ...dimensionParams(globalFilter) });
}

// SAV-7 (SAV-26): Production Queue group -> Worksheet deep-link.
// Uses backend group.key as-is without inventing status mappings in the frontend.
export function buildQueueDeepLink(group, globalFilter = {}) {
    const key = typeof group === 'string' ? group : group?.key;
    if (!QUEUE_GROUPS.includes(key)) {
        return null;
    }

    return finalize({ queue_group: key, ...periodParams(globalFilter), ...dimensionParams(globalFilter) });
}

// SAV-8 (SAV-29): one PIC Produksi contribution row -> Worksheet deep-link. A row is one PIC (accounts.id) in
// one content division (contents.pic_division_id), so both ids replace the global PIC/division filters and
// the Worksheet shows that row's contents, not every content of the PIC. pic_metric ('assigned' | 'completed')
// selects the metric; the Worksheet backend applies its rule. statuses[] is not forwarded: the contribution
// endpoint ignores it, so sending it would make the Worksheet count differ from the row.
export function buildPicContributionDeepLink(contribution, globalFilter = {}) {
    if (
        !contribution
        || !CONTRIBUTION_METRICS.includes(contribution.metric)
        || !isPositiveInt(contribution.accountId)
        || !isPositiveInt(contribution.divisionId)
    ) {
        return null;
    }

    const dimensions = dimensionParams(globalFilter);
    delete dimensions.statuses;
    delete dimensions.pic_ids;
    delete dimensions.division_ids;

    return finalize({
        ...dimensions,
        pic_ids: [contribution.accountId],
        division_ids: [contribution.divisionId],
        pic_metric: contribution.metric,
        ...periodParams(globalFilter),
    });
}

// Unified indicator dispatcher. Target indicators from SAV-5 (calendar_target, individual_kpi)
// have no direct content-record drilldown and explicitly return null.
export function buildWorksheetDeepLink(indicator, payload, globalFilter = {}) {
    switch (indicator) {
        case 'deadline':
            return buildDeadlineDeepLink(payload, globalFilter);
        case 'production_queue':
            return buildQueueDeepLink(payload, globalFilter);
        case 'pic_contribution':
            return buildPicContributionDeepLink(payload, globalFilter);
        default:
            return null;
    }
}
