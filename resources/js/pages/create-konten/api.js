import { errorMessage, http, validationErrors } from '../../http.js';
import { POSTED_STATUS_ID, computeDeadlineMeta, getTodayWibDate, isContentPosted } from './state.js';

const TYPE_CODE_PREFIX = { Video: 'V', Carousel: 'C', Singlepost: 'S' };

// Worksheet Deadline filter id -> `deadline` query value of GET /contents (categories of the Dashboard Deadline panel;
// 'none' = Belum ditetapkan, contents without a deadline).
const DEADLINE_QUERY = { overdue: 'overdue', today: 'due_today', upcoming: 'upcoming', none: 'none' };

const BASE = '/api/creative-desk/contents';

export function formatWibTimestamp(isoString) {
    if (!isoString) {
        return '-';
    }
    const raw = String(isoString).trim();
    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }

    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(parsed);

    const byType = Object.fromEntries(parts.map((part) => [part.type, part.value]));
    return `${byType.year}-${byType.month}-${byType.day} ${byType.hour}:${byType.minute} WIB`;
}

export function mapDeadlineHistoryItem(event) {
    return {
        id: event.id,
        field: event.field ?? 'upload_date',
        from_value: event.from_value ?? null,
        to_value: event.to_value ?? null,
        reason: event.reason ?? null,
        is_initial: typeof event.is_initial === 'boolean' ? event.is_initial : !event.from_value,
        user_id: event.user_id ?? null,
        actor_name: event.actor_fullname || 'Pengguna tidak diketahui',
        actor_active: typeof event.actor_is_active === 'boolean' ? event.actor_is_active : true,
        at: formatWibTimestamp(event.at),
    };
}

export function mergeWorkflowDeadlineState(existingContent, workflowData, referenceDate = getTodayWibDate()) {
    if (!existingContent || !workflowData) {
        return existingContent;
    }

    const mappedDeadlineEvents = Array.isArray(workflowData.deadline_history)
        ? workflowData.deadline_history.map(mapDeadlineHistoryItem)
        : [];
    const nonDeadlineEvents = Array.isArray(existingContent.events)
        ? existingContent.events.filter((ev) => ev.field !== 'upload_date')
        : [];

    const nextUploadDate = workflowData.upload_date ?? null;
    const nextProductionStatus = workflowData.production_status ?? existingContent.production_status;
    const isPosted = isContentPosted({
        ...existingContent,
        production_status: nextProductionStatus,
    });
    const deadlineMeta = computeDeadlineMeta(nextUploadDate, referenceDate, { isPosted });

    return {
        ...existingContent,
        archived: typeof workflowData.archived === 'boolean' ? workflowData.archived : existingContent.archived,
        production_status: nextProductionStatus,
        upload_date: nextUploadDate,
        deadline_state: deadlineMeta.deadline_state,
        deadline_note: deadlineMeta.deadline_note,
        events: [...mappedDeadlineEvents, ...nonDeadlineEvents],
    };
}

export function normalizeEditorAccount(raw) {
    if (!raw || raw.id === null || raw.id === undefined) {
        return null;
    }
    return {
        id: Number(raw.id),
        fullname: raw.fullname || raw.username || 'Pengguna tidak diketahui',
        username: raw.username ?? null,
        active: typeof raw.is_active === 'boolean' ? raw.is_active : true,
        division_id: raw.division_id ?? raw.division?.id ?? null,
        division_name: raw.division?.name ?? null,
    };
}

function resolveEditorHistoryValue(value, editors = []) {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    const raw = String(value).trim();
    if (/^\d+$/.test(raw)) {
        const matched = editors.find((ed) => Number(ed.id) === Number(raw));
        if (matched?.fullname) {
            return matched.fullname;
        }
        return `#${raw}`;
    }
    return raw;
}

function mapWorkflowHistoryItem(event, prefix, resolveValue) {
    return {
        id: `${prefix}-${event.id}`,
        field: event.field,
        from_value: resolveValue(event.from_value),
        to_value: resolveValue(event.to_value),
        reason: null,
        is_initial: false,
        user_id: event.user_id ?? null,
        actor_name: event.actor_fullname || 'Pengguna tidak diketahui',
        actor_active: typeof event.actor_is_active === 'boolean' ? event.actor_is_active : true,
        at: formatWibTimestamp(event.at),
    };
}

export function mapAssignmentHistoryItem(event, editors = []) {
    return mapWorkflowHistoryItem(
        { ...event, field: 'pic_account_id' },
        'assign',
        (value) => resolveEditorHistoryValue(value, editors),
    );
}

function toNullableNumber(value) {
    return value === null || value === undefined ? null : Number(value);
}

export function mergeWorkflowState(
    existingContent,
    workflowData,
    { editors = [], productionStatuses = [] } = {},
    referenceDate = getTodayWibDate(),
) {
    const mergedDeadline = mergeWorkflowDeadlineState(existingContent, workflowData, referenceDate);
    if (!mergedDeadline || !workflowData) {
        return mergedDeadline;
    }

    const normalizedPic = normalizeEditorAccount(workflowData.pic);
    const editorLookup = [...editors];
    if (normalizedPic && !editorLookup.some((ed) => Number(ed.id) === normalizedPic.id)) {
        editorLookup.push(normalizedPic);
    }
    const statusLabel = (value) => {
        if (value === null || value === undefined || value === '') {
            return null;
        }
        return productionStatuses.find((st) => st.id === value)?.label ?? String(value);
    };

    // Each backend history array replaces the local events of its field; fields it omits keep their local events.
    const historySources = [
        ['assignment_history', 'pic_account_id', 'assign', (v) => resolveEditorHistoryValue(v, editorLookup)],
        ['production_status_history', 'production_status', 'status', statusLabel],
        ['published_date_history', 'published_date', 'published', (v) => v ?? null],
    ];
    const baseEvents = Array.isArray(mergedDeadline.events) ? mergedDeadline.events : [];
    const deadlineEvents = baseEvents.filter((ev) => ev.field === 'upload_date');
    const historyEvents = [];
    const replacedFields = new Set(['upload_date']);
    for (const [key, field, prefix, resolveValue] of historySources) {
        if (Array.isArray(workflowData[key])) {
            replacedFields.add(field);
            historyEvents.push(
                ...workflowData[key].map((ev) => mapWorkflowHistoryItem({ ...ev, field }, prefix, resolveValue)),
            );
        }
    }
    const otherEvents = baseEvents.filter((ev) => !replacedFields.has(ev.field));

    const nextLink = 'link' in workflowData ? (workflowData.link ?? null) : mergedDeadline.link;
    const nextLinkAt = 'link_at' in workflowData
        ? (workflowData.link_at ? formatWibTimestamp(workflowData.link_at) : null)
        : mergedDeadline.link_at;

    return {
        ...mergedDeadline,
        editor_account_id: 'pic_account_id' in workflowData
            ? toNullableNumber(workflowData.pic_account_id)
            : mergedDeadline.editor_account_id,
        pic_division_id: 'pic_division_id' in workflowData
            ? toNullableNumber(workflowData.pic_division_id)
            : (mergedDeadline.pic_division_id ?? null),
        talent_name: 'talent_name' in workflowData ? (workflowData.talent_name ?? null) : mergedDeadline.talent_name,
        talent_status: 'talent_status' in workflowData ? (workflowData.talent_status ?? null) : mergedDeadline.talent_status,
        link: nextLink,
        link_at: nextLinkAt,
        published_date: 'published_date' in workflowData ? (workflowData.published_date ?? null) : mergedDeadline.published_date,
        published_by_name: 'published_by' in workflowData
            ? (workflowData.published_by?.fullname ?? null)
            : mergedDeadline.published_by_name,
        events: [...deadlineEvents, ...historyEvents, ...otherEvents],
    };
}

export async function fetchEditorCandidates() {
    const response = await http('/api/creative-desk/pic-candidates');
    const items = Array.isArray(response?.data) ? response.data : [];
    return items.map(normalizeEditorAccount).filter(Boolean);
}

export async function fetchContentWorkflow(contentId) {
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/workflow`);
    return response?.data ?? null;
}

export async function updateContentEditor(contentId, { accountId, divisionId }) {
    // PIC Produksi is mandatory: both ids are always sent and null is never a valid value (backend returns 422).
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/pic`, {
        method: 'PATCH',
        body: {
            pic_division_id: Number(divisionId),
            pic_account_id: Number(accountId),
        },
    });
    return response?.data ?? null;
}

export async function updateContentProductionStatus(contentId, { status, publishedDate = null }) {
    // published_date is only allowed (and then required) when the target is Posted.
    const body = status === POSTED_STATUS_ID
        ? { production_status: status, published_date: publishedDate }
        : { production_status: status };
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/production-status`, {
        method: 'PATCH',
        body,
    });
    return response?.data ?? null;
}

export async function updateContentTalentStatus(contentId, talentStatus) {
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/talent-status`, {
        method: 'PATCH',
        body: { talent_status: talentStatus || null },
    });
    return response?.data ?? null;
}

export async function updateContentTalent(contentId, talentName) {
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/talent`, {
        method: 'PATCH',
        body: {
            talent_name: talentName ? String(talentName).trim() : null,
        },
    });
    return response?.data ?? null;
}

export async function updateContentResultLink(contentId, link) {
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/result-link`, {
        method: 'PATCH',
        body: {
            link: String(link ?? '').trim(),
        },
    });
    return response?.data ?? null;
}

export async function updateContentDeadline(contentId, { currentUploadDate = null, uploadDate, reason = '' }) {
    const trimmedDate = String(uploadDate ?? '').trim();
    const normalizedCurrent = currentUploadDate ? String(currentUploadDate).trim() : null;

    if (normalizedCurrent && trimmedDate === normalizedCurrent) {
        return { skipped: true, data: null };
    }

    const body = normalizedCurrent
        ? { upload_date: trimmedDate, reason: String(reason ?? '').trim() }
        : { upload_date: trimmedDate };

    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/deadline`, {
        method: 'PATCH',
        body,
    });

    return { skipped: false, data: response?.data ?? null };
}

export function describeCreateKontenError(error, fallback = 'Terjadi kesalahan saat memproses permintaan.') {
    if (!('status' in Object(error))) {
        return {
            kind: 'network',
            message: 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
            fields: {},
        };
    }

    if (error.status === 422) {
        const rawFields = validationErrors(error);
        const fields = {};
        if (rawFields.upload_date) {
            fields.upload_date = rawFields.upload_date;
        }
        if (rawFields.reason) {
            fields.reason = rawFields.reason;
            fields.deadline_reason = rawFields.reason;
        }
        if (rawFields.content) {
            fields.content = rawFields.content;
        }
        const picError = rawFields.pic_account_id || rawFields.pic_division_id;
        if (picError) {
            fields.editor_account_id = picError;
        }
        for (const key of ['talent_name', 'talent_status', 'link', 'production_status', 'published_date', 'title', 'app', 'priority', 'notes', 'type', 'type_no']) {
            if (rawFields[key]) {
                fields[key] = rawFields[key];
            }
        }
        // sheet.stages.0.script and similar nested keys are reported on the sheet as a whole.
        const sheetError = rawFields.sheet || Object.entries(rawFields).find(([key]) => key.startsWith('sheet.'))?.[1];
        if (sheetError) {
            fields.sheet = sheetError;
        }
        const message =
            rawFields.content ||
            fields.title ||
            fields.app ||
            fields.type ||
            fields.type_no ||
            fields.priority ||
            fields.notes ||
            fields.sheet ||
            picError ||
            rawFields.talent_name ||
            rawFields.talent_status ||
            rawFields.link ||
            rawFields.production_status ||
            rawFields.published_date ||
            errorMessage(error, 'Data yang dikirim tidak valid.');
        return { kind: 'validation', message, fields };
    }

    if (error.status === 403) {
        // ContentPolicy returns Indonesian, rule-specific 403 messages (e.g. Creative vs Marketing); show them as-is.
        return { kind: 'forbidden', message: error?.data?.message || errorMessage(error), fields: {} };
    }

    if (error.status === 404) {
        return { kind: 'not-found', message: 'Data konten tidak ditemukan di server.', fields: {} };
    }

    if (error.status === 401 || error.status === 419) {
        return {
            kind: 'session',
            message: error.status === 401 ? 'Sesi berakhir. Silakan login kembali.' : errorMessage(error),
            fields: {},
        };
    }

    return { kind: 'server', message: errorMessage(error, fallback), fields: {} };
}

/**
 * Map a Worksheet API item (WorksheetContentResource / WorksheetContentDetailResource) to the content shape the UI uses.
 * Histories (events) come from the detail response through mergeWorkflowState.
 */
export function mapWorksheetContent(item, referenceDate = getTodayWibDate()) {
    const deadlineMeta = computeDeadlineMeta(item.upload_date ?? null, referenceDate, {
        isPosted: isContentPosted({ production_status: item.production_status }),
    });
    const prefix = TYPE_CODE_PREFIX[item.type] ?? 'V';

    return {
        id: item.id,
        code: `#${prefix}-${String(item.type_no ?? item.id).padStart(3, '0')}`,
        type: item.type,
        type_no: item.type_no ?? null,
        app: item.app,
        title: item.title,
        priority: item.priority,
        created_date: item.created_date ?? null,
        upload_date: item.upload_date ?? null,
        deadline_state: deadlineMeta.deadline_state,
        deadline_note: deadlineMeta.deadline_note,
        production_status: item.production_status,
        talent_status: item.talent_status ?? null,
        talent_name: item.talent_name ?? null,
        editor_account_id: toNullableNumber(item.pic_account_id),
        pic_division_id: toNullableNumber(item.pic_division_id),
        link: item.link ?? null,
        link_at: item.link_at ? formatWibTimestamp(item.link_at) : null,
        notes: item.notes ?? null,
        published_url: item.published_url ?? null,
        published_date: item.published_date ?? null,
        published_by_name: null,
        archived: Boolean(item.archived),
        sheet: item.sheet ?? {},
        events: [],
        is_fixture: false,
    };
}

/**
 * Query string for GET /contents following the shared SAV-3 / SAV-16 filter contract.
 * `period` is { month } or { dateFrom, dateTo }; filter values of 'all' are not sent.
 */
export function buildWorksheetQuery({ filters = {}, period = {}, page = 1, perPage = 10 } = {}) {
    const params = new URLSearchParams();
    const deadline = DEADLINE_QUERY[filters.deadline];
    if (deadline) {
        params.set('deadline', deadline);
    }
    if (deadline === 'overdue' && period.dateTo) {
        // Overdue is open-ended backwards like the Dashboard panel: only the end of the period is sent.
        params.set('date_to', period.dateTo);
    } else if (period.month) {
        params.set('month', period.month);
    } else if (period.dateFrom && period.dateTo) {
        params.set('date_from', period.dateFrom);
        params.set('date_to', period.dateTo);
    }
    const append = (key, value) => {
        if (value !== undefined && value !== null && value !== '' && value !== 'all') {
            params.append(`${key}[]`, String(value));
        }
    };
    append('apps', filters.app);
    append('types', filters.type);
    append('statuses', filters.productionStatus);
    append('pic_ids', filters.editorId);
    append('division_ids', filters.divisionId);
    const search = String(filters.search ?? '').trim();
    if (search !== '') {
        params.set('search', search);
    }
    params.set('page', String(page));
    params.set('per_page', String(perPage));
    return params.toString();
}

export async function fetchWorksheetContents(query = {}) {
    const response = await http(`${BASE}?${buildWorksheetQuery(query)}`);
    const meta = response?.meta ?? {};
    const perPage = Number(meta.per_page) || query.perPage || 10;
    const total = Number(meta.total) || 0;
    return {
        items: (Array.isArray(response?.data) ? response.data : []).map((item) => mapWorksheetContent(item)),
        meta: {
            page: Number(meta.current_page) || 1,
            perPage,
            total,
            lastPage: Number(meta.last_page) || Math.max(1, Math.ceil(total / perPage)),
        },
    };
}

export async function fetchWorksheetContent(contentId) {
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}`);
    return response?.data ?? null;
}

export async function createWorksheetContent(payload) {
    const response = await http(BASE, { method: 'POST', body: payload });
    return response?.data ?? null;
}

export async function updateWorksheetContent(contentId, payload) {
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}`, { method: 'PATCH', body: payload });
    return response?.data ?? null;
}

/** Master options for the Worksheet filters (Apps, Status Produksi, Divisi, PIC) from the shared Dashboard filter endpoint. */
export async function fetchWorksheetFilterOptions() {
    const response = await http('/api/creative-desk/dashboard/filters');
    return response?.data ?? response ?? {};
}

// Presentation only: the badge color of a Status Produksi follows its backend semantic (the status values themselves are not remapped).
function statusUiSemantic(semantic, index) {
    if (semantic === 'Revision') {
        return 'danger';
    }
    if (semantic === 'Posted') {
        return 'success';
    }
    return index === 0 ? 'neutral' : 'info';
}

/** Turn the /dashboard/filters response into the option lists the Worksheet uses. Archived options only keep their label. */
export function mapWorksheetFilterOptions(data = {}) {
    const apps = Array.isArray(data.apps) ? data.apps : [];
    const statuses = (Array.isArray(data.statuses) ? data.statuses : []).slice().sort((a, b) => (a.sort ?? 0) - (b.sort ?? 0));
    const labelsOf = (list) => Object.fromEntries(list.map((item) => [item.id, item.label]));
    const activeStatuses = statuses.filter((st) => !st.archived);

    return {
        apps: apps.filter((app) => !app.archived).map(({ id, label }) => ({ id, label })),
        productionStatuses: activeStatuses.map((st, index) => ({
            id: st.id,
            label: st.label,
            stage: index + 1,
            semantic: statusUiSemantic(st.semantic, index),
        })),
        divisions: (Array.isArray(data.divisions) ? data.divisions : []).map(({ id, name }) => ({ id, name })),
        editors: (Array.isArray(data.pics) ? data.pics : []).map(normalizeEditorAccount).filter(Boolean),
        labels: { apps: labelsOf(apps), productionStatuses: labelsOf(statuses) },
    };
}
