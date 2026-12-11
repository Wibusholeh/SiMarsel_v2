import { CONTENT_TYPES, INITIAL_OPTIONS } from './fixtures.js';

export function defaultFilters() {
    return {
        type: 'all',
        search: '',
        app: 'all',
        period: '2026-11',
        productionStatus: 'all',
        editorId: 'all',
        divisionId: 'all',
        deadline: 'all',
        includeArchived: true,
    };
}

export function createEmptyForm(type = 'Video') {
    const safeType = CONTENT_TYPES.includes(type) ? type : 'Video';

    return {
        id: null,
        code: null,
        mode: 'create',
        type: safeType,
        app: 'app:1',
        title: '',
        priority: 'priority:1',
        upload_date: '',
        original_upload_date: null,
        deadline_reason: '',
        editor_account_id: null,
        production_status: 'creative:1',
        original_production_status: null,
        published_date: '',
        original_published_date: '',
        link: '',
        notes: '',
        talent_name: safeType === 'Video' ? 'talentName:1' : null,
        talent_status: null,
        video: {
            concept: '',
            stages: [
                {
                    id: 'stage-1',
                    label: 'Hook',
                    script: '',
                    footage_mode: 'link',
                    footage_url: '',
                    footage_name: '',
                    footage_status: 'empty',
                    upload_progress: 0,
                    editing_note: '',
                },
                {
                    id: 'stage-2',
                    label: 'Tahapan 1',
                    script: '',
                    footage_mode: 'link',
                    footage_url: '',
                    footage_name: '',
                    footage_status: 'empty',
                    upload_progress: 0,
                    editing_note: '',
                },
                {
                    id: 'stage-3',
                    label: 'CTA',
                    script: '',
                    footage_mode: 'link',
                    footage_url: '',
                    footage_name: '',
                    footage_status: 'empty',
                    upload_progress: 0,
                    editing_note: '',
                },
            ],
            caption_tiktok: '',
            caption_instagram: '',
        },
        carousel: {
            theme: '',
            slides: [
                { id: 'slide-1', label: 'Slide Utama', text: '', visual_note: '' },
                { id: 'slide-2', label: 'Slide 2', text: '', visual_note: '' },
                { id: 'slide-3', label: 'CTA', text: '', visual_note: '' },
            ],
            caption_instagram: '',
        },
        singlepost: {
            reference: '',
            visual_hook: '',
            image_direction: '',
            body_cta: '',
            caption_instagram: '',
        },
    };
}

export function contentToForm(content) {
    const form = createEmptyForm(content.type);
    form.id = content.id;
    form.code = content.code;
    form.mode = 'edit';
    form.type = content.type;
    form.app = content.app;
    form.title = content.title;
    form.priority = content.priority;
    form.upload_date = content.upload_date ?? '';
    form.original_upload_date = content.upload_date ?? null;
    form.deadline_reason = '';
    form.editor_account_id = content.editor_account_id ?? null;
    form.production_status = content.production_status ?? 'creative:1';
    form.original_production_status = form.production_status;
    form.published_date = content.published_date ?? '';
    form.original_published_date = form.published_date;
    form.link = content.link ?? '';
    form.notes = content.notes ?? '';
    form.talent_status = content.talent_status ?? null;
    form.talent_name = content.talent_name ?? null;

    if (content.type === 'Video') {
        form.video = {
            concept: content.sheet?.concept ?? '',
            stages: (content.sheet?.stages ?? []).map((stage) => ({ ...stage })),
            caption_tiktok: content.sheet?.caption_tiktok ?? '',
            caption_instagram: content.sheet?.caption_instagram ?? '',
        };
    } else if (content.type === 'Carousel') {
        form.carousel = {
            theme: content.sheet?.theme ?? '',
            slides: (content.sheet?.slides ?? []).map((slide) => ({ ...slide })),
            caption_instagram: content.sheet?.caption_instagram ?? '',
        };
    } else {
        form.singlepost = {
            reference: content.sheet?.reference ?? '',
            visual_hook: content.sheet?.visual_hook ?? '',
            image_direction: content.sheet?.image_direction ?? '',
            body_cta: content.sheet?.body_cta ?? '',
            caption_instagram: content.sheet?.caption_instagram ?? '',
        };
    }

    return form;
}

export function validateContentForm(form) {
    const errors = {};

    if (!form.app) {
        errors.app = 'Apps wajib dipilih.';
    }

    if (!String(form.title ?? '').trim()) {
        errors.title = 'Judul konten wajib diisi.';
    }

    if (!CONTENT_TYPES.includes(form.type)) {
        errors.type = 'Tipe konten tidak valid.';
    }

    if (form.upload_date && !isValidIsoDate(form.upload_date)) {
        errors.upload_date = 'Format tanggal deadline harus YYYY-MM-DD.';
    }

    if (form.mode === 'create' && (form.editor_account_id === null || form.editor_account_id === undefined)) {
        errors.editor_account_id = 'PIC Produksi wajib dipilih.';
    }

    if (form.mode === 'edit') {
        const linkError = validateResultLink(form.link);
        if (linkError) {
            errors.link = linkError;
        }
        // Validate on entering Posted, or when the date of an already-Posted content was changed.
        const publishedDateChanged = (form.published_date || '') !== (form.original_published_date || '');
        if (
            form.production_status === POSTED_STATUS_ID
            && (form.original_production_status !== POSTED_STATUS_ID || publishedDateChanged)
        ) {
            const publishedError = validatePublishedDate(form.published_date);
            if (publishedError) {
                errors.published_date = publishedError;
            }
        }
        if (form.original_upload_date && form.upload_date !== form.original_upload_date) {
            const deadlineCheck = validateDeadlineChange(
                form.original_upload_date,
                form.upload_date,
                form.deadline_reason,
            );
            if (deadlineCheck.status === 'invalid') {
                if (deadlineCheck.errors.date) {
                    errors.upload_date = deadlineCheck.errors.date;
                }
                if (deadlineCheck.errors.reason) {
                    errors.deadline_reason = deadlineCheck.errors.reason;
                }
            }
        }
    }

    return errors;
}

export function buildSheet(form) {
    if (form.type === 'Video') {
        return {
            concept: form.video.concept,
            stages: form.video.stages.map((stage) => ({ ...stage })),
            caption_tiktok: form.video.caption_tiktok,
            caption_instagram: form.video.caption_instagram,
        };
    }

    if (form.type === 'Carousel') {
        return {
            theme: form.carousel.theme,
            slides: form.carousel.slides.map((slide) => ({ ...slide })),
            caption_instagram: form.carousel.caption_instagram,
        };
    }

    return {
        reference: form.singlepost.reference,
        visual_hook: form.singlepost.visual_hook,
        image_direction: form.singlepost.image_direction,
        body_cta: form.singlepost.body_cta,
        caption_instagram: form.singlepost.caption_instagram,
    };
}

export function buildContentPayload(form) {
    return {
        app: form.app,
        type: form.type,
        title: String(form.title ?? '').trim(),
        priority: form.priority,
        upload_date: form.upload_date ? form.upload_date : null,
        notes: String(form.notes ?? '').trim() || null,
        talent_status: form.talent_status || null,
        talent_name: form.talent_name || null,
        sheet: buildSheet(form),
    };
}

/**
 * Body of POST /contents. Talent, Link Hasil and Status are not sent: they have dedicated endpoints (SAV-41),
 * and the Status Produksi / Status Talent start values are set by the backend.
 */
export function buildCreatePayload(form, picDivisionId) {
    const payload = {
        app: form.app,
        type: form.type,
        title: String(form.title ?? '').trim(),
        priority: form.priority,
        notes: String(form.notes ?? '').trim() || null,
        pic_division_id: picDivisionId,
        pic_account_id: form.editor_account_id,
        sheet: buildSheet(form),
    };
    if (form.upload_date) {
        payload.upload_date = form.upload_date;
    }
    return payload;
}

function stableStringify(value) {
    return JSON.stringify(value, (key, nested) => (
        nested && typeof nested === 'object' && !Array.isArray(nested)
            ? Object.fromEntries(Object.entries(nested).sort(([a], [b]) => a.localeCompare(b)))
            : nested
    ));
}

/**
 * Body of PATCH /contents/{id}: only the Worksheet fields the user changed (title, app, priority, notes, sheet).
 * Returns null when nothing changed so no request is sent.
 */
export function buildUpdatePayload(form, previous) {
    const baseline = contentToForm(previous);
    const payload = {};
    const next = {
        title: String(form.title ?? '').trim(),
        app: form.app,
        priority: form.priority,
        notes: String(form.notes ?? '').trim() || null,
        sheet: buildSheet(form),
    };
    const before = {
        title: String(baseline.title ?? '').trim(),
        app: baseline.app,
        priority: baseline.priority,
        notes: String(baseline.notes ?? '').trim() || null,
        sheet: buildSheet(baseline),
    };
    for (const key of Object.keys(next)) {
        if (stableStringify(next[key]) !== stableStringify(before[key])) {
            payload[key] = next[key];
        }
    }
    return Object.keys(payload).length > 0 ? payload : null;
}

export function computeCompletion(form) {
    const basicOk = Boolean(form.app && String(form.title ?? '').trim());

    if (form.type === 'Video') {
        const stages = form.video.stages ?? [];
        const filledStages = stages.filter((stage) => String(stage.script ?? '').trim().length > 0).length;
        const captionsOk = Boolean(
            String(form.video.caption_tiktok ?? '').trim() && String(form.video.caption_instagram ?? '').trim(),
        );
        const failedFootage = stages.filter((stage) => stage.footage_status === 'error').length;

        const items = [
            { label: 'Info dasar lengkap', status: basicOk ? 'ok' : 'pending' },
            {
                label: `Naskah, ${filledStages} dari ${stages.length} tahapan`,
                status: stages.length > 0 && filledStages === stages.length ? 'ok' : 'pending',
            },
            { label: 'Caption TikTok dan Instagram', status: captionsOk ? 'ok' : 'pending' },
            {
                label: failedFootage > 0 ? `Footage: ${failedFootage} file gagal diunggah` : 'Lampiran footage siap',
                status: failedFootage > 0 ? 'error' : 'ok',
            },
        ];

        const completed = items.filter((item) => item.status === 'ok').length;
        return { completed, total: items.length, percent: Math.round((completed / items.length) * 100), items };
    }

    if (form.type === 'Carousel') {
        const slides = form.carousel.slides ?? [];
        const filledSlides = slides.filter((slide) => String(slide.text ?? '').trim().length > 0).length;
        const visualOk = slides.some((slide) => String(slide.visual_note ?? '').trim().length > 0);
        const captionLen = String(form.carousel.caption_instagram ?? '').trim().length;

        const items = [
            { label: 'Info dasar & Tema lengkap', status: basicOk && String(form.carousel.theme ?? '').trim() ? 'ok' : 'pending' },
            {
                label: `Daftar slide, ${filledSlides} dari ${slides.length} slide`,
                status: slides.length > 0 && filledSlides === slides.length ? 'ok' : 'pending',
            },
            { label: 'Arahan visual terisi', status: visualOk ? 'ok' : 'pending' },
            {
                label: captionLen > 0 ? `Caption Instagram (${captionLen} kar)` : 'Caption Instagram belum diisi',
                status: captionLen > 0 ? 'ok' : 'pending',
            },
        ];

        const completed = items.filter((item) => item.status === 'ok').length;
        return { completed, total: items.length, percent: Math.round((completed / items.length) * 100), items };
    }

    const refHookOk = Boolean(
        String(form.singlepost.reference ?? '').trim() && String(form.singlepost.visual_hook ?? '').trim(),
    );
    const bodyOk = Boolean(
        String(form.singlepost.image_direction ?? '').trim() && String(form.singlepost.body_cta ?? '').trim(),
    );
    const captionLen = String(form.singlepost.caption_instagram ?? '').trim().length;

    const items = [
        { label: 'Info dasar lengkap', status: basicOk ? 'ok' : 'pending' },
        { label: 'Sumber & Hook visual terisi', status: refHookOk ? 'ok' : 'pending' },
        { label: 'Arahan Image & Isi CTA siap', status: bodyOk ? 'ok' : 'pending' },
        {
            label: captionLen > 0 ? `Caption Instagram (${captionLen} kar)` : 'Caption Instagram belum diisi',
            status: captionLen > 0 ? 'ok' : 'pending',
        },
    ];

    const completed = items.filter((item) => item.status === 'ok').length;
    return { completed, total: items.length, percent: Math.round((completed / items.length) * 100), items };
}

export function hasActiveFilters(filters) {
    const defaults = defaultFilters();
    return (
        filters.type !== defaults.type ||
        String(filters.search ?? '').trim() !== '' ||
        filters.app !== defaults.app ||
        filters.productionStatus !== defaults.productionStatus ||
        filters.editorId !== defaults.editorId ||
        filters.divisionId !== defaults.divisionId ||
        filters.deadline !== defaults.deadline
    );
}

export function formatReadableDate(isoDate) {
    if (!isoDate) {
        return 'Belum ditetapkan';
    }
    const parts = String(isoDate).split('-').map(Number);
    if (parts.length !== 3 || parts.some(Number.isNaN)) {
        return isoDate;
    }
    const [year, month, day] = parts;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const date = new Date(Date.UTC(year, month - 1, day));
    return `${days[date.getUTCDay()]}, ${day} ${months[month - 1]} ${year}`;
}

export function validateResultLink(url) {
    const trimmed = String(url ?? '').trim();
    if (!trimmed) {
        return null;
    }
    if (!/^https?:\/\//i.test(trimmed)) {
        return 'Link Hasil harus diawali http:// atau https://.';
    }
    try {
        const parsed = new URL(trimmed);
        if ((parsed.protocol !== 'http:' && parsed.protocol !== 'https:') || !parsed.hostname) {
            return 'Link Hasil harus diawali http:// atau https://.';
        }
        return null;
    } catch {
        return 'Format URL Link Hasil tidak valid.';
    }
}

export function applyEditorAssignment(content, editorAccountId, candidates = []) {
    if (!content) {
        return content;
    }
    if (editorAccountId === null || editorAccountId === '') {
        return { ...content, editor_account_id: null };
    }
    const numericId = Number(editorAccountId);
    const exists = candidates.some((candidate) => candidate.id === numericId);
    if (!exists) {
        return content;
    }
    return { ...content, editor_account_id: numericId };
}

export function applyResultLink(content, link, timestamp = null) {
    if (!content) {
        return content;
    }
    const trimmed = String(link ?? '').trim();
    return {
        ...content,
        link: trimmed || null,
        link_at: trimmed ? (timestamp ?? 'Baru saja') : null,
    };
}

export function applyProductionStatus(content, statusId, statuses = []) {
    if (!content) {
        return content;
    }
    const valid = statuses.some((status) => status.id === statusId);
    if (!valid) {
        return content;
    }
    return { ...content, production_status: statusId };
}

export function applyTalentUpdate(content, talentName, talentStatus) {
    if (!content) {
        return content;
    }
    return {
        ...content,
        talent_name: talentName || null,
        talent_status: talentStatus || null,
    };
}

export function isValidIsoDate(value) {
    const trimmed = String(value ?? '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(trimmed)) {
        return false;
    }
    const [year, month, day] = trimmed.split('-').map(Number);
    const parsed = new Date(Date.UTC(year, month - 1, day));
    return (
        parsed.getUTCFullYear() === year &&
        parsed.getUTCMonth() === month - 1 &&
        parsed.getUTCDate() === day
    );
}

export function getTodayWibDate(now = new Date()) {
    const parsed = now instanceof Date ? now : new Date(now);
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(parsed);

    const byType = Object.fromEntries(parts.map((part) => [part.type, part.value]));
    return `${byType.year}-${byType.month}-${byType.day}`;
}

// semantic only drives the colors, so the Posted id is looked up by its label instead of being hardcoded.
export const POSTED_STATUS_ID = INITIAL_OPTIONS.productionStatuses.find((st) => st.label === 'Posted')?.id;

export function isContentPosted(content) {
    if (!content) {
        return false;
    }
    return content.production_status === POSTED_STATUS_ID;
}

export function validatePublishedDate(value, today = getTodayWibDate()) {
    const trimmed = String(value ?? '').trim();
    if (!trimmed) {
        return 'Tanggal tayang wajib diisi saat status Posted.';
    }
    if (!isValidIsoDate(trimmed)) {
        return 'Format tanggal tayang harus YYYY-MM-DD yang valid.';
    }
    if (trimmed > today) {
        return 'Tanggal tayang tidak boleh melebihi hari ini (WIB).';
    }
    return null;
}

export function computeDeadlineMeta(isoDate, referenceDate = getTodayWibDate(), options = {}) {
    if (options?.isPosted) {
        return { deadline_state: 'done', deadline_note: 'Selesai tayang' };
    }
    if (!isoDate || !isValidIsoDate(isoDate)) {
        return { deadline_state: 'none', deadline_note: 'Belum ditetapkan' };
    }
    const refDate = referenceDate && isValidIsoDate(referenceDate) ? referenceDate : getTodayWibDate();
    const [y, m, d] = isoDate.split('-').map(Number);
    const [ry, rm, rd] = refDate.split('-').map(Number);
    const targetMs = Date.UTC(y, m - 1, d);
    const refMs = Date.UTC(ry, rm - 1, rd);
    const diffDays = Math.round((targetMs - refMs) / 86400000);

    if (diffDays < 0) {
        return { deadline_state: 'overdue', deadline_note: `Lewat ${Math.abs(diffDays)} hari` };
    }
    if (diffDays === 0) {
        return { deadline_state: 'today', deadline_note: 'Hari ini' };
    }
    return { deadline_state: 'upcoming', deadline_note: `${diffDays} hari lagi` };
}

export function validateDeadlineChange(currentDate, nextDate, reason = '') {
    const trimmedDate = String(nextDate ?? '').trim();
    const errors = {};

    if (!trimmedDate) {
        errors.date = 'Tanggal deadline wajib diisi.';
        return { status: 'invalid', errors };
    }
    if (!isValidIsoDate(trimmedDate)) {
        errors.date = 'Format tanggal deadline harus YYYY-MM-DD yang valid.';
        return { status: 'invalid', errors };
    }

    const normalizedCurrent = currentDate ? String(currentDate).trim() : null;
    if (normalizedCurrent && trimmedDate === normalizedCurrent) {
        return { status: 'unchanged', errors: {} };
    }

    const requiresReason = Boolean(normalizedCurrent);
    const trimmedReason = String(reason ?? '').trim();
    if (requiresReason && !trimmedReason) {
        errors.reason = 'Alasan perubahan deadline wajib diisi.';
        return { status: 'invalid', errors };
    }

    return {
        status: 'valid',
        mode: requiresReason ? 'change' : 'initial',
        nextDate: trimmedDate,
        reason: requiresReason ? trimmedReason : null,
        errors: {},
    };
}

export function applyDeadlineUpdate(
    content,
    nextDate,
    reason = '',
    actor = { name: 'Pengguna Contoh', active: true },
    timestamp = 'Baru saja',
    referenceDate = getTodayWibDate(),
) {
    if (!content || content.archived) {
        return { changed: false, status: 'blocked', errors: {}, content, event: null };
    }

    const validation = validateDeadlineChange(content.upload_date, nextDate, reason);
    if (validation.status !== 'valid') {
        return {
            changed: false,
            status: validation.status,
            errors: validation.errors,
            content,
            event: null,
        };
    }

    const meta = computeDeadlineMeta(validation.nextDate, referenceDate, { isPosted: isContentPosted(content) });
    const existingEvents = Array.isArray(content.events) ? content.events : [];
    const nextEventId = existingEvents.reduce((max, ev) => Math.max(max, Number(ev.id) || 0), 0) + 1;
    const event = {
        id: nextEventId,
        field: 'upload_date',
        from_value: content.upload_date ?? null,
        to_value: validation.nextDate,
        reason: validation.reason,
        actor_name: actor?.name || 'Pengguna Contoh',
        actor_active: actor?.active !== false,
        at: timestamp,
    };

    return {
        changed: true,
        status: 'valid',
        mode: validation.mode,
        errors: {},
        event,
        content: {
            ...content,
            upload_date: validation.nextDate,
            deadline_state: meta.deadline_state,
            deadline_note: meta.deadline_note,
            events: [event, ...existingEvents],
        },
    };
}

export function isInitialDeadlineEvent(ev) {
    return Boolean(ev && ev.field === 'upload_date' && !ev.from_value);
}

export function applyContentEdit(
    existing,
    form,
    options = { productionStatuses: [] },
    editorCandidates = [],
    actor = { name: 'Pengguna Contoh', active: true },
    timestamp = 'Baru saja',
    referenceDate = getTodayWibDate(),
) {
    if (!existing || existing.archived) {
        return {
            saved: false,
            blocked: true,
            error: 'Konten sudah diarsipkan dan tidak dapat diubah.',
            errors: {},
            content: existing,
        };
    }

    const errors = validateContentForm(form);
    if (Object.keys(errors).length > 0) {
        return {
            saved: false,
            blocked: false,
            error: 'Konten gagal disimpan. Lengkapi kolom wajib di bawah lalu coba simpan lagi.',
            errors,
            content: existing,
        };
    }

    const payload = buildContentPayload(form);
    let updated = {
        ...existing,
        ...payload,
        upload_date: existing.upload_date,
        deadline_state: existing.deadline_state,
        deadline_note: existing.deadline_note,
    };

    if (form.editor_account_id !== existing.editor_account_id) {
        updated = applyEditorAssignment(updated, form.editor_account_id, editorCandidates);
    }
    updated = applyProductionStatus(updated, form.production_status, options.productionStatuses ?? []);
    updated = applyTalentUpdate(updated, form.talent_name, form.talent_status);

    const nextLink = String(form.link ?? '').trim();
    if (nextLink !== (existing.link ?? '')) {
        updated = applyResultLink(updated, nextLink, timestamp);
    }

    if (form.upload_date && form.upload_date !== (existing.upload_date ?? '')) {
        const dlResult = applyDeadlineUpdate(
            updated,
            form.upload_date,
            form.deadline_reason,
            actor,
            timestamp,
            referenceDate,
        );
        if (dlResult.changed) {
            updated = dlResult.content;
        }
    }

    return {
        saved: true,
        blocked: false,
        error: null,
        errors: {},
        content: updated,
    };
}

const MONTH_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

function parseIso(iso) {
    const [year, month, day] = String(iso).split('-').map(Number);
    return new Date(Date.UTC(year, month - 1, day));
}

function toIso(date) {
    return date.toISOString().slice(0, 10);
}

export function addDaysIso(iso, days) {
    const date = parseIso(iso);
    date.setUTCDate(date.getUTCDate() + days);
    return toIso(date);
}

function monthRange(year, monthIndex) {
    return {
        dateFrom: toIso(new Date(Date.UTC(year, monthIndex, 1))),
        dateTo: toIso(new Date(Date.UTC(year, monthIndex + 1, 0))),
    };
}

export function formatPeriodBadge(dateFrom, dateTo) {
    const from = parseIso(dateFrom);
    const to = parseIso(dateTo);
    const label = (date) => `${date.getUTCDate()} ${MONTH_SHORT[date.getUTCMonth()]} ${date.getUTCFullYear()}`;
    if (dateFrom === dateTo) {
        return `${label(from)} WIB`;
    }
    if (from.getUTCMonth() === to.getUTCMonth() && from.getUTCFullYear() === to.getUTCFullYear()) {
        return `${from.getUTCDate()}-${label(to)} WIB`;
    }
    return `${label(from)} - ${label(to)} WIB`;
}

/**
 * Period of a Worksheet filter preset, relative to today (WIB). Month presets send `month`, the others a date range.
 * `custom` uses the range the user picked on the calendar.
 */
export function resolvePeriod(presetId, today = getTodayWibDate(), custom = null) {
    const [year, month] = today.split('-').map(Number);
    let range;
    let monthParam = null;
    let label;
    if (presetId === 'today') {
        label = 'Hari ini';
        range = { dateFrom: today, dateTo: today };
    } else if (presetId === '7d') {
        label = '7 hari terakhir';
        range = { dateFrom: addDaysIso(today, -6), dateTo: today };
    } else if (presetId === 'last_month') {
        label = 'Bulan lalu';
        range = monthRange(year, month - 2);
        monthParam = range.dateFrom.slice(0, 7);
    } else if (presetId === 'custom' && custom?.dateFrom && custom?.dateTo) {
        label = 'Pilih tanggal';
        range = { dateFrom: custom.dateFrom, dateTo: custom.dateTo };
    } else {
        label = 'Bulan ini';
        range = monthRange(year, month - 1);
        monthParam = range.dateFrom.slice(0, 7);
    }
    return {
        id: presetId,
        label,
        ...range,
        month: monthParam,
        badge: formatPeriodBadge(range.dateFrom, range.dateTo),
        range: `${range.dateFrom} s/d ${range.dateTo}`,
    };
}
