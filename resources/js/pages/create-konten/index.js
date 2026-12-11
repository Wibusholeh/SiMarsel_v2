import { showToast } from '../../components/toast';
import {
    createWorksheetContent,
    describeCreateKontenError,
    fetchEditorCandidates,
    fetchWorksheetContent,
    fetchWorksheetContents,
    fetchWorksheetFilterOptions,
    mapWorksheetContent,
    mapWorksheetFilterOptions,
    mergeWorkflowState,
    normalizeEditorAccount,
    updateContentProductionStatus,
    updateContentDeadline,
    updateContentEditor,
    updateContentResultLink,
    updateContentTalent,
    updateContentTalentStatus,
    updateWorksheetContent,
} from './api';
import { INITIAL_OPTIONS } from './fixtures';
import {
    POSTED_STATUS_ID,
    applyContentEdit,
    applyProductionStatus,
    applyTalentUpdate,
    buildContentPayload,
    buildCreatePayload,
    buildUpdatePayload,
    computeCompletion,
    contentToForm,
    createEmptyForm,
    defaultFilters,
    formatReadableDate,
    getTodayWibDate,
    hasActiveFilters,
    isInitialDeadlineEvent,
    resolvePeriod,
    validateContentForm,
    validateDeadlineChange,
    validateResultLink,
} from './state';

// `initial.contents` seeds the list without calling the API (used by tests); the page itself loads from the backend.
export function createKonten(initial = {}) {
    const seeded = Array.isArray(initial.contents);
    const periodNow = resolvePeriod('this_month');

    return {
        options: structuredClone(INITIAL_OPTIONS),
        archivedLabels: { apps: {}, productionStatuses: {} },
        contents: seeded ? initial.contents : [],
        filters: defaultFilters(),
        view: 'worksheet',
        uiState: seeded ? 'success' : 'loading',
        listError: '',
        contentsRequestToken: 0,
        totalContents: seeded ? initial.contents.length : 0,
        lastPage: 1,
        darkMode: false,
        page: 1,
        perPage: 10,
        selectedId: null,
        form: createEmptyForm('Video'),
        formErrors: {},
        formSubmitError: '',
        formDirty: false,
        saving: false,
        confirmLeaveOpen: false,
        pendingRowDelete: null,
        openMenu: null,
        detailEditable: false,
        tableStatusMenu: { open: false, contentId: null, top: 0, left: 0, placeAbove: false },
        workflowState: 'idle',
        workflowError: '',
        editorCandidatesLoading: false,
        editorCandidatesError: '',
        postedInfo: { open: false, contentId: null, date: '' },
        linkEditorOpen: false,
        linkDraft: '',
        linkError: '',
        deadlineModalOpen: false,
        deadlineDraftDate: '',
        deadlineDraftReason: '',
        deadlineErrors: {},
        deadlineSubmitError: '',
        deadlineSaving: false,
        historyState: 'success',
        historyError: '',
        historyRequestToken: 0,
        workflowVersions: {},
        recentRowId: null,
        removingRowId: null,
        calendarYear: Number(periodNow.dateFrom.slice(0, 4)),
        calendarMonth: Number(periodNow.dateFrom.slice(5, 7)) - 1,
        periodPreset: 'this_month',
        periodCustom: null,
        periodPick: null,
        periodCalendar: { year: Number(periodNow.dateFrom.slice(0, 4)), month: Number(periodNow.dateFrom.slice(5, 7)) - 1 },
        periodPresets: [
            { id: 'today', label: 'Hari ini' },
            { id: '7d', label: '7 hari terakhir' },
            { id: 'this_month', label: 'Bulan ini' },
            { id: 'last_month', label: 'Bulan lalu' },
            { id: 'custom', label: 'Pilih tanggal' },
        ],
        deadlineOptions: [
            { id: 'all', label: 'Semua' },
            { id: 'overdue', label: 'Terlambat' },
            { id: 'today', label: 'Hari ini' },
            { id: 'upcoming', label: 'Mendekat (3 hari)' },
            { id: 'none', label: 'Belum ditetapkan' },
        ],

        init() {
            const savedTheme = window.localStorage?.getItem('simarsel.createKonten.theme');
            this.darkMode = savedTheme === 'dark';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', this.darkMode ? 'dark' : 'light');
            window.addEventListener('creative-desk:theme-changed', (event) => {
                this.darkMode = Boolean(event?.detail?.darkMode);
            });
            window.addEventListener('resize', () => this.closeTableStatusMenu());
            window.addEventListener(
                'scroll',
                (event) => {
                    if (this.tableStatusMenu.open && !event.target?.closest?.('[data-table-status-popover]')) {
                        this.closeTableStatusMenu();
                    }
                },
                true,
            );
            this.loadEditorCandidates();
            if (!seeded) {
                this.loadFilterOptions();
                this.loadContents();
            }
        },

        get activeTableStatusContent() {
            if (this.tableStatusMenu.contentId === null) {
                return null;
            }
            return this.contents.find((item) => item.id === this.tableStatusMenu.contentId) ?? null;
        },

        toggleMenu(name) {
            this.closeTableStatusMenu();
            this.openMenu = this.openMenu === name ? null : name;
        },

        toggleTableStatusMenu(contentId, triggerEl) {
            if (this.tableStatusMenu.open && this.tableStatusMenu.contentId === contentId) {
                this.closeTableStatusMenu();
                return;
            }
            this.openMenu = null;
            const rect = triggerEl.getBoundingClientRect();
            const menuWidth = 224;
            const estimatedHeight = 276;
            const viewportHeight = window.innerHeight || 800;
            const viewportWidth = window.innerWidth || 1280;
            const spaceBelow = viewportHeight - rect.bottom - 12;
            const placeAbove = spaceBelow < estimatedHeight && rect.top > spaceBelow;
            const top = placeAbove
                ? Math.max(8, rect.top - estimatedHeight - 6)
                : Math.min(viewportHeight - estimatedHeight - 8, rect.bottom + 6);
            const left = Math.max(8, Math.min(rect.left, viewportWidth - menuWidth - 8));

            this.tableStatusMenu = {
                open: true,
                contentId,
                top,
                left,
                placeAbove,
            };
        },

        closeTableStatusMenu() {
            if (this.tableStatusMenu.open) {
                this.tableStatusMenu.open = false;
            }
        },

        closeMenus() {
            this.openMenu = null;
            this.closeTableStatusMenu();
        },

        // Searching reloads the first page from the backend; the input waits for the user to stop typing.
        searchContents() {
            this.page = 1;
            this.loadContents();
        },

        selectFilter(key, value) {
            this.filters[key] = value;
            this.page = 1;
            this.openMenu = null;
            this.loadContents();
        },

        selectPeriodPreset(id) {
            if (id === 'custom' && !this.periodCustom) {
                const current = this.activePeriod;
                this.periodCustom = { dateFrom: current.dateFrom, dateTo: current.dateTo };
            }
            this.periodPreset = id;
            this.periodPick = null;
            this.syncPeriodCalendar();
            this.page = 1;
            if (id !== 'custom') {
                this.openMenu = null;
            }
            this.loadContents();
        },

        get activePeriod() {
            return resolvePeriod(this.periodPreset, getTodayWibDate(), this.periodCustom);
        },

        syncPeriodCalendar() {
            const { dateFrom } = this.activePeriod;
            this.periodCalendar = { year: Number(dateFrom.slice(0, 4)), month: Number(dateFrom.slice(5, 7)) - 1 };
        },

        shiftPeriodCalendar(delta) {
            const date = new Date(Date.UTC(this.periodCalendar.year, this.periodCalendar.month + delta, 1));
            this.periodCalendar = { year: date.getUTCFullYear(), month: date.getUTCMonth() };
        },

        get periodCalendarLabel() {
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            return `${months[this.periodCalendar.month]} ${this.periodCalendar.year}`;
        },

        get periodCalendarBlanks() {
            const firstDay = new Date(Date.UTC(this.periodCalendar.year, this.periodCalendar.month, 1)).getUTCDay();
            return (firstDay + 6) % 7;
        },

        // Days of the calendar month with their position in the active range (or the pending first click of a custom range).
        get periodCalendarDays() {
            const { year, month } = this.periodCalendar;
            const total = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
            const from = this.periodPick ?? this.activePeriod.dateFrom;
            const to = this.periodPick ?? this.activePeriod.dateTo;
            return Array.from({ length: total }, (_, index) => {
                const day = index + 1;
                const iso = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                const edge = iso === from || iso === to;
                return { day, iso, edge, inRange: !edge && iso > from && iso < to };
            });
        },

        // First click starts a custom range, the second one ends it (earlier dates swap) and reloads the list.
        pickPeriodDay(iso) {
            if (!this.periodPick) {
                this.periodPick = iso;
                return;
            }
            const [dateFrom, dateTo] = [this.periodPick, iso].sort();
            this.periodCustom = { dateFrom, dateTo };
            this.periodPreset = 'custom';
            this.periodPick = null;
            this.page = 1;
            this.openMenu = null;
            this.loadContents();
        },

        get activeFilterCount() {
            let count = 0;
            if (this.filters.type !== 'all') count += 1;
            if (String(this.filters.search ?? '').trim() !== '') count += 1;
            if (this.filters.app !== 'all') count += 1;
            if (this.periodPreset !== 'this_month') count += 1;
            if (this.filters.productionStatus !== 'all') count += 1;
            if (this.filters.editorId !== 'all') count += 1;
            if (this.filters.divisionId !== 'all') count += 1;
            if (this.filters.deadline !== 'all') count += 1;
            return count;
        },

        get appFilterLabel() {
            return this.filters.app === 'all' ? 'Semua' : this.optionLabel('apps', this.filters.app);
        },

        get statusFilterLabel() {
            return this.filters.productionStatus === 'all' ? 'Semua' : this.productionStatusObj(this.filters.productionStatus).label;
        },

        get editorFilterLabel() {
            if (this.filters.editorId === 'all') return 'Semua';
            const ed = this.editorObj(Number(this.filters.editorId));
            return ed ? (ed.fullname ?? ed.name) : 'Semua';
        },

        get divisionFilterLabel() {
            if (this.filters.divisionId === 'all') return 'Semua';
            if (this.filters.divisionId === 'none') return 'Tanpa Divisi';
            return this.options.divisions.find((d) => String(d.id) === String(this.filters.divisionId))?.name ?? 'Semua';
        },

        get deadlineFilterLabel() {
            return this.deadlineOptions.find((d) => d.id === this.filters.deadline)?.label ?? 'Semua';
        },

        toggleTheme() {
            this.darkMode = !this.darkMode;
            const theme = this.darkMode ? 'dark' : 'light';
            window.localStorage?.setItem('simarsel.createKonten.theme', theme);
            document.documentElement.setAttribute('data-ck-theme', theme);
            window.dispatchEvent(new CustomEvent('creative-desk:theme-changed', { detail: { darkMode: this.darkMode } }));
        },

        // Type, Apps, Status, PIC, Divisi, the period, the Deadline filter and the title search are applied by the backend.
        get filteredContents() {
            // Every filter, including the title search and the Deadline filter, is applied by the backend.
            return this.contents;
        },

        get totalPages() {
            return this.lastPage;
        },

        get paginatedContents() {
            return this.filteredContents;
        },

        // A period other than the default month is also a filter for the empty state.
        get worksheetFiltered() {
            return this.filtersActive || this.periodPreset !== 'this_month';
        },

        goToPage(next) {
            const target = Math.min(Math.max(1, next), this.lastPage);
            if (target === this.page) {
                return;
            }
            this.page = target;
            this.loadContents();
        },

        get summary() {
            // Total comes from the backend; the breakdown counts the contents of the loaded page (no aggregate endpoint).
            const list = this.contents;
            const byType = { Video: 0, Carousel: 0, Singlepost: 0 };
            let inProgress = 0;
            let revision = 0;
            let published = 0;
            let overdue = 0;
            let noDeadline = 0;

            for (const item of list) {
                if (byType[item.type] !== undefined) {
                    byType[item.type] += 1;
                }
                if (item.production_status === POSTED_STATUS_ID) {
                    published += 1;
                } else if (this.productionStatusObj(item.production_status).semantic === 'danger') {
                    revision += 1;
                } else {
                    inProgress += 1;
                }
                if (item.deadline_state === 'overdue') {
                    overdue += 1;
                }
                if (!item.upload_date) {
                    noDeadline += 1;
                }
            }

            return { total: this.totalContents, partial: this.totalContents > list.length, byType, inProgress, revision, published, overdue, noDeadline };
        },

        get filtersActive() {
            return hasActiveFilters(this.filters);
        },

        get selectedContent() {
            return this.contents.find((item) => item.id === this.selectedId) ?? null;
        },

        get formCompletion() {
            return computeCompletion(this.form);
        },

        resetFilters() {
            this.filters = defaultFilters();
            this.periodPreset = 'this_month';
            this.periodPick = null;
            this.syncPeriodCalendar();
            this.openMenu = null;
            this.page = 1;
            this.loadContents();
        },

        setTypeFilter(type) {
            this.filters.type = type;
            this.page = 1;
            this.loadContents();
        },

        setUiState(nextState) {
            this.uiState = nextState;
            if (nextState === 'not-found') {
                this.selectedId = null;
            }
        },

        retryLoad() {
            this.loadContents();
        },

        get worksheetQuery() {
            const { month, dateFrom, dateTo } = this.activePeriod;
            return {
                filters: this.filters,
                period: month ? { month, dateTo } : { dateFrom, dateTo },
                page: this.page,
                perPage: this.perPage,
            };
        },

        // Reads one page of the list with the active filters. A newer request makes an older answer irrelevant.
        async loadContents({ silent = false } = {}) {
            const token = ++this.contentsRequestToken;
            if (!silent) {
                this.uiState = 'loading';
            }
            try {
                const result = await fetchWorksheetContents(this.worksheetQuery);
                if (token !== this.contentsRequestToken) {
                    return;
                }
                if (this.page > result.meta.lastPage && result.meta.total > 0) {
                    this.page = result.meta.lastPage;
                    await this.loadContents({ silent });
                    return;
                }
                this.contents = result.items;
                this.totalContents = result.meta.total;
                this.lastPage = result.meta.lastPage;
                this.listError = '';
                this.uiState = 'success';
            } catch (error) {
                if (token !== this.contentsRequestToken) {
                    return;
                }
                this.listError = describeCreateKontenError(error, 'Daftar konten gagal dimuat.').message;
                if (!silent) {
                    this.uiState = 'error';
                }
            }
        },

        async loadFilterOptions() {
            try {
                const mapped = mapWorksheetFilterOptions(await fetchWorksheetFilterOptions());
                if (mapped.apps.length > 0) {
                    this.options.apps = mapped.apps;
                }
                if (mapped.productionStatuses.length > 0) {
                    this.options.productionStatuses = mapped.productionStatuses;
                }
                this.options.divisions = mapped.divisions;
                this.upsertEditorOptions(mapped.editors);
                this.archivedLabels = mapped.labels;
            } catch {
                // The fixture options keep the filters usable; the list request reports its own failure.
            }
        },

        openWorksheet(force = false) {
            if (!force && this.view === 'form' && this.formDirty) {
                this.confirmLeaveOpen = true;
                return;
            }
            this.confirmLeaveOpen = false;
            this.formDirty = false;
            this.view = 'worksheet';
            if (this.uiState === 'not-found') {
                this.uiState = 'success';
            }
            // Show what the backend holds now (a content may have been created or changed meanwhile).
            this.loadContents({ silent: true });
        },

        openCreate(type = 'Video') {
            this.form = createEmptyForm(type);
            this.form.app = this.options.apps[0]?.id ?? this.form.app;
            this.formErrors = {};
            this.formSubmitError = '';
            this.formDirty = false;
            this.view = 'form';
        },

        openEdit(content) {
            if (!content || content.archived) {
                return;
            }
            this.form = contentToForm(content);
            this.formErrors = {};
            this.formSubmitError = '';
            this.formDirty = false;
            this.view = 'form';
            this.syncEditDeadlineFromBackend(content.id);
        },

        bumpWorkflowVersion(contentId) {
            const next = (this.workflowVersions[contentId] ?? 0) + 1;
            this.workflowVersions[contentId] = next;
            return next;
        },

        isLatestWorkflowVersion(contentId, version) {
            return (this.workflowVersions[contentId] ?? 0) === version;
        },

        upsertEditorOptions(accounts = []) {
            const list = Array.isArray(this.options.editors) ? [...this.options.editors] : [];
            for (const account of accounts) {
                if (!account || account.id === null || account.id === undefined) {
                    continue;
                }
                const idx = list.findIndex((item) => Number(item.id) === Number(account.id));
                if (idx !== -1) {
                    list[idx] = { ...list[idx], ...account };
                } else {
                    list.push(account);
                }
            }
            this.options.editors = list;
        },

        async loadEditorCandidates() {
            this.editorCandidatesLoading = true;
            this.editorCandidatesError = '';
            try {
                const candidates = await fetchEditorCandidates();
                this.options.editorCandidates = candidates;
                this.upsertEditorOptions(candidates);
            } catch (error) {
                const info = describeCreateKontenError(error, 'Gagal memuat daftar kandidat Editor.');
                this.editorCandidatesError = info.message;
            } finally {
                this.editorCandidatesLoading = false;
            }
        },

        applyWorkflowResponse(contentId, workflowData) {
            if (!workflowData) {
                return null;
            }
            const idx = this.contents.findIndex((item) => item.id === contentId);
            if (idx === -1) {
                return null;
            }
            const merged = this.mergeWorkflowInto(this.contents[idx], workflowData);
            this.contents[idx] = merged;
            return merged;
        },

        // Detail responses (GET/PATCH /contents/{id}) carry the Worksheet fields and the histories; workflow responses only the latter.
        applyDetailResponse(contentId, detail) {
            const idx = this.contents.findIndex((item) => item.id === contentId);
            if (idx === -1 || !detail) {
                return null;
            }
            const current = this.contents[idx];
            // Workflow-only payloads (no Worksheet fields) just refresh histories and workflow state.
            const base = detail.title === undefined
                ? current
                : { ...current, ...mapWorksheetContent(detail), id: current.id, events: current.events ?? [] };
            const merged = this.mergeWorkflowInto(base, detail);
            this.contents[idx] = merged;
            return merged;
        },

        mergeWorkflowInto(content, workflowData) {
            if (workflowData.pic) {
                this.upsertEditorOptions([normalizeEditorAccount(workflowData.pic)]);
            }
            return mergeWorkflowState(content, workflowData, {
                editors: this.options.editors,
                productionStatuses: this.options.productionStatuses,
            });
        },

        // Shared PATCH flow for Detail/Worksheet controls: saving state, merge response, toast, or show the server error.
        async runWorkflowMutation(contentId, request, { title, text, fallback }) {
            this.workflowState = 'saving';
            this.workflowError = '';
            this.openMenu = null;
            try {
                const workflowData = await request();
                this.bumpWorkflowVersion(contentId);
                this.historyRequestToken += 1;
                if (workflowData) {
                    this.applyWorkflowResponse(contentId, workflowData);
                }
                this.workflowState = 'idle';
                if (title) {
                    showToast({ title, text: typeof text === 'function' ? text(workflowData) : text });
                }
                return { ok: true, data: workflowData };
            } catch (error) {
                const info = describeCreateKontenError(error, fallback);
                this.workflowState = 'error';
                this.workflowError = info.message;
                // The error banner lives in Detail; Worksheet changes need a visible notice too.
                if (this.view !== 'detail') {
                    showToast({ type: 'info', title: 'Perubahan gagal disimpan', text: info.message });
                }
                return { ok: false, info };
            }
        },

        isBackendContent(content) {
            return Boolean(content && content.id !== null && content.id !== undefined && !content.is_fixture);
        },

        async syncEditDeadlineFromBackend(contentId) {
            const target = this.contents.find((item) => item.id === contentId);
            if (!this.isBackendContent(target)) {
                return;
            }
            const version = this.bumpWorkflowVersion(contentId);
            try {
                const workflowData = await fetchWorksheetContent(contentId);
                if (!workflowData || !this.isLatestWorkflowVersion(contentId, version)) {
                    return;
                }
                this.applyDetailResponse(contentId, workflowData);
                if (this.view === 'form' && this.form.mode === 'edit' && this.form.id === contentId && !this.formDirty) {
                    this.form.upload_date = workflowData.upload_date ?? '';
                    this.form.original_upload_date = workflowData.upload_date ?? null;
                }
            } catch {
                // Keep existing form state if backend record is unavailable; save will surface server error.
            }
        },

        openDetail(id) {
            const exists = this.contents.some((item) => item.id === id);
            if (!exists) {
                this.selectedId = null;
                this.uiState = 'not-found';
                this.view = 'worksheet';
                return;
            }
            this.selectedId = id;
            this.uiState = 'success';
            this.workflowState = 'idle';
            this.workflowError = '';
            this.linkEditorOpen = false;
            this.linkDraft = '';
            this.linkError = '';
            this.openMenu = null;
            this.view = 'detail';
            this.loadDeadlineHistory(id);
        },

        async loadDeadlineHistory(contentId) {
            if (!contentId) {
                return;
            }
            const requestToken = ++this.historyRequestToken;
            const version = this.bumpWorkflowVersion(contentId);
            const target = this.contents.find((item) => item.id === contentId);
            if (!this.isBackendContent(target)) {
                this.historyState = 'success';
                this.historyError = '';
                return;
            }
            this.historyState = 'loading';
            this.historyError = '';

            try {
                const workflowData = await fetchWorksheetContent(contentId);
                if (requestToken !== this.historyRequestToken || !this.isLatestWorkflowVersion(contentId, version)) {
                    return;
                }
                if (workflowData) {
                    this.applyDetailResponse(contentId, workflowData);
                }
                this.historyState = 'success';
            } catch (error) {
                if (requestToken !== this.historyRequestToken || !this.isLatestWorkflowVersion(contentId, version)) {
                    return;
                }
                if (error?.status === 404) {
                    // The content no longer exists: show the not-found state instead of stale data.
                    this.selectedId = null;
                    this.uiState = 'not-found';
                    this.view = 'worksheet';
                    return;
                }
                const info = describeCreateKontenError(error, 'Gagal memuat riwayat deadline dari server.');
                this.historyState = 'error';
                this.historyError = info.message;
            }
        },

        get editorCandidates() {
            return this.options.editorCandidates ?? [];
        },

        updateSelectedContent(updater, successTitle, successText) {
            if (!this.selectedContent || this.selectedContent.archived) {
                return;
            }
            const idx = this.contents.findIndex((item) => item.id === this.selectedContent.id);
            if (idx === -1) {
                return;
            }
            this.workflowState = 'saving';
            this.workflowError = '';
            this.openMenu = null;

            setTimeout(() => {
                this.contents[idx] = updater(this.contents[idx]);
                this.workflowState = 'idle';
                showToast({ title: successTitle, text: successText });
            }, 120);
        },

        async assignEditor(editorId) {
            if (!this.selectedContent || this.selectedContent.archived || this.workflowState === 'saving') {
                return;
            }
            if (!this.isBackendContent(this.selectedContent)) {
                this.workflowState = 'error';
                this.workflowError = 'Data contoh tidak dapat mengubah PIC Produksi di server. Gunakan konten dari backend.';
                this.openMenu = null;
                return;
            }
            // PIC Produksi is mandatory: it can only be replaced by another PIC, never cleared.
            if (editorId === null || editorId === undefined || editorId === '') {
                this.workflowState = 'error';
                this.workflowError = 'PIC Produksi wajib dipilih.';
                this.openMenu = null;
                return;
            }
            const targetId = this.selectedId;
            const accountId = Number(editorId);
            const candidate = this.editorCandidates.find((ed) => ed.id === accountId);
            await this.runWorkflowMutation(
                targetId,
                () => updateContentEditor(targetId, { accountId, divisionId: candidate?.division_id ?? null }),
                {
                    title: 'PIC Produksi diperbarui',
                    text: (data) => `Konten ditugaskan ke ${data?.pic?.fullname ?? candidate?.fullname ?? 'PIC terpilih'}.`,
                    fallback: 'Gagal memperbarui penugasan PIC Produksi.',
                },
            );
        },

        async updateContentProductionStatus(contentId, statusId) {
            const content = this.contents.find((item) => item.id === contentId);
            this.closeMenus();
            if (!content || content.archived || this.workflowState === 'saving') {
                return;
            }
            const statusObj = this.options.productionStatuses.find((st) => st.id === statusId);
            if (!statusObj) {
                this.workflowState = 'error';
                this.workflowError = 'Nilai Status Produksi tidak valid.';
                return;
            }
            if (statusId === content.production_status) {
                return;
            }
            // Worksheet/Detail have no date picker: entering Posted stamps today's WIB date, editable later in Edit Konten.
            const isPosted = statusId === POSTED_STATUS_ID;
            const today = getTodayWibDate();
            if (!this.isBackendContent(content)) {
                const idx = this.contents.indexOf(content);
                const updated = applyProductionStatus(content, statusId, this.options.productionStatuses);
                this.contents[idx] = isPosted ? { ...updated, published_date: today } : updated;
                if (isPosted) {
                    this.openPostedInfo(contentId, today);
                } else {
                    showToast({ title: 'Status Produksi diperbarui', text: `Status diubah ke ${statusObj.label}.` });
                }
                return;
            }
            const result = await this.runWorkflowMutation(
                contentId,
                () => updateContentProductionStatus(contentId, { status: statusId, publishedDate: today }),
                {
                    // The Posted notice dialog replaces the toast.
                    title: isPosted ? null : 'Status Produksi diperbarui',
                    text: `Status diubah ke ${statusObj.label}.`,
                    fallback: 'Gagal memperbarui Status Produksi.',
                },
            );
            if (result.ok && isPosted) {
                this.openPostedInfo(contentId, result.data?.published_date ?? today);
            }
        },

        updateProductionStatus(statusId) {
            if (this.selectedId !== null) {
                return this.updateContentProductionStatus(this.selectedId, statusId);
            }
        },

        openPostedInfo(contentId, date) {
            this.postedInfo = { open: true, contentId, date };
        },

        closePostedInfo() {
            this.postedInfo = { open: false, contentId: null, date: '' };
        },

        editPostedDate() {
            const content = this.contents.find((item) => item.id === this.postedInfo.contentId);
            this.closePostedInfo();
            this.openEdit(content);
        },

        get publishedDateMax() {
            return getTodayWibDate();
        },

        async updateTalent(talentName, talentStatus) {
            if (!this.selectedContent || this.selectedContent.archived || this.workflowState === 'saving') {
                return;
            }
            const normalizedTalent = talentName ? String(talentName).trim() : null;
            const currentTalent = this.selectedContent.talent_name ? String(this.selectedContent.talent_name).trim() : null;
            const normalizedStatus = talentStatus || null;
            const talentChanged = normalizedTalent !== currentTalent;
            const statusChanged = normalizedStatus !== (this.selectedContent.talent_status || null);

            if (!this.isBackendContent(this.selectedContent)) {
                if (talentChanged) {
                    this.workflowState = 'error';
                    this.workflowError = 'Data contoh tidak dapat mengubah Talent di server. Gunakan konten dari backend.';
                    this.openMenu = null;
                    return;
                }
                this.updateSelectedContent(
                    (item) => applyTalentUpdate(item, normalizedTalent, normalizedStatus),
                    'Info Talent diperbarui',
                    'Informasi Talent dan Status Talent disimpan.',
                );
                return;
            }

            const targetId = this.selectedId;
            if (talentChanged) {
                await this.runWorkflowMutation(targetId, () => updateContentTalent(targetId, normalizedTalent), {
                    title: 'Info Talent diperbarui',
                    text: normalizedTalent ? 'Informasi Talent berhasil diperbarui.' : 'Informasi Talent dikosongkan.',
                    fallback: 'Gagal memperbarui informasi Talent.',
                });
            } else if (statusChanged) {
                await this.runWorkflowMutation(targetId, () => updateContentTalentStatus(targetId, normalizedStatus), {
                    title: 'Status Talent diperbarui',
                    text: normalizedStatus
                        ? `Status Talent diubah ke ${this.optionLabel('talentStatuses', normalizedStatus)}.`
                        : 'Status Talent dikosongkan.',
                    fallback: 'Gagal memperbarui Status Talent.',
                });
            }
        },

        openLinkEditor() {
            if (!this.selectedContent || this.selectedContent.archived) {
                return;
            }
            this.linkDraft = this.selectedContent.link ?? '';
            this.linkError = '';
            this.linkEditorOpen = true;
            this.openMenu = null;
        },

        cancelLinkEditor() {
            this.linkEditorOpen = false;
            this.linkError = '';
            this.linkDraft = '';
        },

        async saveResultLink() {
            if (!this.selectedContent || this.selectedContent.archived || this.workflowState === 'saving') {
                return;
            }
            const nextLink = String(this.linkDraft ?? '').trim();
            if (!nextLink) {
                this.linkError = 'Link Hasil wajib diisi dengan URL http:// atau https://.';
                return;
            }
            const error = validateResultLink(nextLink);
            if (error) {
                this.linkError = error;
                return;
            }
            if (!this.isBackendContent(this.selectedContent)) {
                this.linkError = 'Data contoh tidak dapat mengubah Link Hasil di server. Gunakan konten dari backend.';
                return;
            }
            const targetId = this.selectedId;
            this.linkError = '';
            this.workflowState = 'saving';
            this.workflowError = '';

            try {
                const workflowData = await updateContentResultLink(targetId, nextLink);
                this.bumpWorkflowVersion(targetId);
                this.historyRequestToken += 1;
                if (workflowData) {
                    this.applyWorkflowResponse(targetId, workflowData);
                }
                this.linkEditorOpen = false;
                this.workflowState = 'idle';
                showToast({
                    title: 'Link Hasil disimpan',
                    text: 'Tautan hasil produksi berhasil diperbarui.',
                });
            } catch (err) {
                const info = describeCreateKontenError(err, 'Gagal menyimpan Link Hasil.');
                this.workflowState = 'error';
                this.workflowError = info.message;
                this.linkError = info.fields.link || info.message;
            }
        },

        retryWorkflow() {
            this.workflowState = 'idle';
            this.workflowError = '';
            if (this.editorCandidatesError) {
                this.loadEditorCandidates();
            }
        },

        get deadlineRequiresReason() {
            return Boolean(
                this.selectedContent?.upload_date &&
                this.deadlineDraftDate &&
                this.deadlineDraftDate !== this.selectedContent.upload_date,
            );
        },

        get isDeadlineUnchanged() {
            return Boolean(
                this.selectedContent?.upload_date &&
                this.deadlineDraftDate === this.selectedContent.upload_date,
            );
        },

        get formDeadlineRequiresReason() {
            return Boolean(
                this.form.mode === 'edit' &&
                this.form.original_upload_date &&
                this.form.upload_date &&
                this.form.upload_date !== this.form.original_upload_date,
            );
        },

        get formDeadlineUnchanged() {
            return Boolean(
                this.form.mode === 'edit' &&
                this.form.original_upload_date &&
                this.form.upload_date === this.form.original_upload_date,
            );
        },

        openDeadlineModal() {
            if (!this.selectedContent || this.selectedContent.archived) {
                return;
            }
            this.closeMenus();
            this.deadlineDraftDate = this.selectedContent.upload_date ?? '';
            this.deadlineDraftReason = '';
            this.deadlineErrors = {};
            this.deadlineSubmitError = '';
            this.deadlineSaving = false;
            this.deadlineModalOpen = true;
        },

        closeDeadlineModal() {
            if (this.deadlineSaving) {
                return;
            }
            this.deadlineModalOpen = false;
            this.deadlineDraftDate = '';
            this.deadlineDraftReason = '';
            this.deadlineErrors = {};
            this.deadlineSubmitError = '';
        },

        async saveDeadlineChange() {
            if (!this.selectedContent || this.selectedContent.archived || this.deadlineSaving) {
                return;
            }
            if (!this.isBackendContent(this.selectedContent)) {
                this.deadlineErrors = {};
                this.deadlineSubmitError = 'Data contoh tidak dapat mengubah deadline di server. Gunakan konten dari backend.';
                return;
            }
            const validation = validateDeadlineChange(
                this.selectedContent.upload_date,
                this.deadlineDraftDate,
                this.deadlineDraftReason,
            );
            if (validation.status === 'unchanged') {
                this.closeDeadlineModal();
                return;
            }
            if (validation.status === 'invalid') {
                this.deadlineErrors = validation.errors;
                this.deadlineSubmitError = '';
                return;
            }

            const targetId = this.selectedId;
            const currentUploadDate = this.selectedContent.upload_date;

            this.deadlineErrors = {};
            this.deadlineSubmitError = '';
            this.deadlineSaving = true;

            try {
                const response = await updateContentDeadline(targetId, {
                    currentUploadDate,
                    uploadDate: validation.nextDate,
                    reason: validation.reason ?? '',
                });
                const idx = this.contents.findIndex((item) => item.id === targetId);
                if (!response.skipped && idx !== -1 && response.data) {
                    this.bumpWorkflowVersion(targetId);
                    this.historyRequestToken += 1;
                    this.applyWorkflowResponse(targetId, response.data);
                }
                this.deadlineSaving = false;
                this.historyState = 'success';
                this.historyError = '';
                this.closeDeadlineModal();

                showToast({
                    title: validation.mode === 'initial' ? 'Deadline ditetapkan' : 'Deadline diperbarui',
                    text:
                        validation.mode === 'initial'
                            ? `Deadline ditetapkan ke ${formatReadableDate(validation.nextDate)}.`
                            : `Deadline diubah menjadi ${formatReadableDate(validation.nextDate)} dan dicatat di Riwayat Konten.`,
                });
            } catch (error) {
                const info = describeCreateKontenError(error, 'Gagal menyimpan perubahan deadline. Silakan coba lagi.');
                this.deadlineSaving = false;
                this.deadlineErrors = {
                    ...(info.fields.upload_date ? { date: info.fields.upload_date } : {}),
                    ...(info.fields.reason ? { reason: info.fields.reason } : {}),
                };
                this.deadlineSubmitError = info.message;
            }
        },

        retryHistoryLoad() {
            if (this.selectedId !== null) {
                this.loadDeadlineHistory(this.selectedId);
            }
        },

        isInitialDeadlineEvent(ev) {
            return isInitialDeadlineEvent(ev);
        },

        historyEventLabel(ev) {
            if (isInitialDeadlineEvent(ev)) {
                return 'Penetapan Deadline';
            }
            const labels = {
                upload_date: 'Perubahan Deadline',
                pic_account_id: 'Penugasan PIC Produksi',
                link: 'Link Hasil',
                production_status: 'Status Produksi',
                published_date: 'Tanggal Tayang',
            };
            return labels[ev.field] ?? ev.field;
        },

        divisionBadgeClass(divisionName) {
            if (divisionName === 'Creative') {
                return this.darkMode
                    ? 'bg-[#17293D] text-[#93C5FD] border-[#26415E]'
                    : 'bg-[#EFF6FF] text-[#1D4ED8] border-[#BFDBFE]';
            }
            if (divisionName === 'Marketing') {
                return this.darkMode
                    ? 'bg-[#122D2B] text-[#6EE7B7] border-[#1F4A46]'
                    : 'bg-[#ECFDF5] text-[#047857] border-[#A7F3D0]';
            }
            return this.darkMode
                ? 'bg-[#1E293B] text-[#94A3B8] border-[#334155]'
                : 'bg-[#F1F5F9] text-[#475569] border-[#CBD5E1]';
        },

        switchFormType(type) {
            if (this.form.mode === 'edit') {
                return;
            }
            this.form.type = type;
            this.formDirty = true;
        },

        selectFormField(field, value) {
            const previousValue = this.form[field];
            this.form[field] = value;
            this.markDirty();
            delete this.formErrors[field];
            if (field === 'production_status' && value === POSTED_STATUS_ID && previousValue !== POSTED_STATUS_ID) {
                // Entering Posted stamps today (WIB); going back to a stored Posted restores its saved date.
                this.form.published_date = this.form.original_production_status === POSTED_STATUS_ID
                    ? (this.form.original_published_date || getTodayWibDate())
                    : getTodayWibDate();
                delete this.formErrors.published_date;
            }
            this.openMenu = null;
        },

        // The date stays editable for as long as the content is Posted, not only when it first becomes Posted.
        get formNeedsPublishedDate() {
            return this.form.mode === 'edit' && this.form.production_status === POSTED_STATUS_ID;
        },

        openDeadlinePicker(menuName = 'form-deadline') {
            if (this.openMenu === menuName) {
                this.openMenu = null;
                return;
            }
            if (this.form.upload_date && /^\d{4}-\d{2}-\d{2}$/.test(this.form.upload_date)) {
                const [y, m] = this.form.upload_date.split('-').map(Number);
                this.calendarYear = y;
                this.calendarMonth = m - 1;
            } else {
                const now = new Date();
                this.calendarYear = now.getFullYear();
                this.calendarMonth = now.getMonth();
            }
            this.openMenu = menuName;
        },

        openPublishedDatePicker() {
            if (this.openMenu === 'form-published-date') {
                this.openMenu = null;
                return;
            }
            const [y, m] = (this.form.published_date || getTodayWibDate()).split('-').map(Number);
            this.calendarYear = y;
            this.calendarMonth = m - 1;
            this.openMenu = 'form-published-date';
        },

        pickPublishedDate(iso) {
            // Backend rejects future dates (WIB); the calendar disables them, this guards keyboard/stale clicks.
            if (!iso || iso > getTodayWibDate()) {
                return;
            }
            this.form.published_date = iso;
            this.markDirty();
            delete this.formErrors.published_date;
            this.openMenu = null;
        },

        shiftCalendarMonth(delta) {
            const d = new Date(Date.UTC(this.calendarYear, this.calendarMonth + delta, 1));
            this.calendarYear = d.getUTCFullYear();
            this.calendarMonth = d.getUTCMonth();
        },

        get calendarMonthLabel() {
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            return `${months[this.calendarMonth]} ${this.calendarYear}`;
        },

        get calendarLeadingBlanks() {
            const firstDay = new Date(Date.UTC(this.calendarYear, this.calendarMonth, 1)).getUTCDay();
            return firstDay === 0 ? 6 : firstDay - 1;
        },

        get calendarDays() {
            const total = new Date(Date.UTC(this.calendarYear, this.calendarMonth + 1, 0)).getUTCDate();
            const ym = `${this.calendarYear}-${String(this.calendarMonth + 1).padStart(2, '0')}`;
            return Array.from({ length: total }, (_, idx) => {
                const day = idx + 1;
                return { day, iso: `${ym}-${String(day).padStart(2, '0')}` };
            });
        },

        pickFormDeadline(iso) {
            this.form.upload_date = iso;
            this.markDirty();
            delete this.formErrors.upload_date;
            delete this.formErrors.deadline_reason;
            this.openMenu = null;
        },

        markDirty() {
            this.formDirty = true;
        },

        highlightNewRow(id) {
            this.recentRowId = id;
            setTimeout(() => {
                if (this.recentRowId === id) {
                    this.recentRowId = null;
                }
            }, 900);
        },

        removeRowWithAnimation(kind, rowId) {
            if (!rowId) {
                return;
            }
            this.removingRowId = rowId;
            setTimeout(() => {
                const list = kind === 'stage' ? this.form.video.stages : this.form.carousel.slides;
                const idx = list.findIndex((item) => item.id === rowId);
                if (idx !== -1) {
                    list.splice(idx, 1);
                    this.formDirty = true;
                }
                if (this.removingRowId === rowId) {
                    this.removingRowId = null;
                }
            }, 180);
        },

        addVideoStage() {
            const count = this.form.video.stages.length;
            const id = `stage-${Date.now()}`;
            this.form.video.stages.push({
                id,
                label: `Tahapan ${count}`,
                script: '',
                footage_mode: 'link',
                footage_url: '',
                footage_name: '',
                footage_status: 'empty',
                upload_progress: 0,
                editing_note: '',
            });
            this.formDirty = true;
            this.highlightNewRow(id);
        },

        addCarouselSlide() {
            const count = this.form.carousel.slides.length;
            const id = `slide-${Date.now()}`;
            this.form.carousel.slides.push({
                id,
                label: `Slide ${count}`,
                text: '',
                visual_note: '',
            });
            this.formDirty = true;
            this.highlightNewRow(id);
        },

        requestDeleteRow(kind, index) {
            const list = kind === 'stage' ? this.form.video.stages : this.form.carousel.slides;
            const row = list[index];
            if (!row || this.removingRowId === row.id) {
                return;
            }
            const hasContent = kind === 'stage'
                ? Boolean(String(row.script ?? '').trim() || String(row.footage_url ?? '').trim() || String(row.editing_note ?? '').trim())
                : Boolean(String(row.text ?? '').trim() || String(row.visual_note ?? '').trim());

            if (hasContent) {
                this.pendingRowDelete = { kind, index, id: row.id, label: row.label };
                return;
            }
            this.removeRowWithAnimation(kind, row.id);
        },

        confirmDeleteRow() {
            if (!this.pendingRowDelete) {
                return;
            }
            const { kind, id, index } = this.pendingRowDelete;
            this.pendingRowDelete = null;
            const list = kind === 'stage' ? this.form.video.stages : this.form.carousel.slides;
            const rowId = id ?? list[index]?.id;
            this.removeRowWithAnimation(kind, rowId);
        },

        async submitForm() {
            if (this.form.mode === 'edit' && this.form.id !== null) {
                const target = this.contents.find((item) => item.id === this.form.id);
                if (!target || target.archived) {
                    this.formErrors = {};
                    this.formSubmitError = 'Konten sudah diarsipkan dan tidak dapat diubah.';
                    this.saving = false;
                    return;
                }
            }

            this.formErrors = validateContentForm(this.form);
            if (Object.keys(this.formErrors).length > 0) {
                this.formSubmitError = 'Konten gagal disimpan. Lengkapi kolom wajib di bawah lalu coba simpan lagi.';
                return;
            }

            this.formSubmitError = '';
            this.saving = true;
            const payload = buildContentPayload(this.form);

            if (this.form.mode === 'edit' && this.form.id !== null) {
                const idx = this.contents.findIndex((item) => item.id === this.form.id);
                const previous = idx !== -1 ? this.contents[idx] : null;
                if (!previous || previous.archived) {
                    this.saving = false;
                    this.formSubmitError = 'Konten sudah diarsipkan dan tidak dapat diubah.';
                    return;
                }

                const nextUploadDate = String(this.form.upload_date ?? '').trim();
                const currentUploadDate = previous.upload_date ?? '';
                const deadlineChanged = Boolean(nextUploadDate && nextUploadDate !== currentUploadDate);
                let workflowData = null;
                let contentUpdate = null;

                if (this.isBackendContent(previous)) {
                    const nextPicId = this.form.editor_account_id ?? null;
                    const picChanged = nextPicId !== null && nextPicId !== (previous.editor_account_id ?? null);
                    const nextTalent = this.form.talent_name || null;
                    const talentChanged = nextTalent !== (previous.talent_name || null);
                    const nextTalentStatus = this.form.talent_status || null;
                    const talentStatusChanged = nextTalentStatus !== (previous.talent_status || null);
                    const nextLink = String(this.form.link ?? '').trim();
                    const linkChanged = Boolean(nextLink && nextLink !== String(previous.link ?? '').trim());
                    const nextStatus = this.form.production_status;
                    const statusChanged = nextStatus !== previous.production_status;
                    // Already Posted: a corrected date is sent as Posted again (backend logs only the published_date event).
                    const publishedDateChanged = nextStatus === POSTED_STATUS_ID
                        && !statusChanged
                        && (this.form.published_date || '') !== (previous.published_date || '');
                    const statusRequest = () => updateContentProductionStatus(previous.id, {
                        status: nextStatus,
                        publishedDate: this.form.published_date,
                    });
                    // PIC is locked while Posted: leave Posted before changing PIC, and enter Posted only after it.
                    const leavesPosted = statusChanged && previous.production_status === POSTED_STATUS_ID;

                    // Each request runs only if the previous one succeeded; a failure stops before later writes.
                    try {
                        const contentPayload = buildUpdatePayload(this.form, previous);
                        if (contentPayload) {
                            contentUpdate = await updateWorksheetContent(previous.id, contentPayload);
                            workflowData = contentUpdate;
                        }
                        if (leavesPosted) {
                            workflowData = await statusRequest();
                        }
                        if (picChanged) {
                            const divisionId = this.editorObj(nextPicId)?.division_id ?? null;
                            workflowData = await updateContentEditor(previous.id, { accountId: nextPicId, divisionId });
                        }
                        if (talentChanged) {
                            workflowData = await updateContentTalent(previous.id, nextTalent);
                        }
                        if (talentStatusChanged) {
                            workflowData = await updateContentTalentStatus(previous.id, nextTalentStatus);
                        }
                        if (linkChanged) {
                            workflowData = await updateContentResultLink(previous.id, nextLink);
                        }
                        if ((statusChanged && !leavesPosted) || publishedDateChanged) {
                            workflowData = await statusRequest();
                        }
                    } catch (error) {
                        const info = describeCreateKontenError(error, 'Gagal menyimpan perubahan kontrol produksi. Silakan coba lagi.');
                        this.saving = false;
                        const fieldKeys = ['editor_account_id', 'talent_name', 'talent_status', 'link', 'production_status', 'published_date', 'title', 'app', 'priority', 'notes', 'sheet'];
                        this.formErrors = {
                            ...this.formErrors,
                            ...Object.fromEntries(fieldKeys.filter((key) => info.fields[key]).map((key) => [key, info.fields[key]])),
                        };
                        this.formSubmitError = info.message;
                        // Earlier requests may have succeeded; keep the content in sync with what the server saved.
                        if (contentUpdate) {
                            this.applyDetailResponse(previous.id, contentUpdate);
                        }
                        if (workflowData && workflowData !== contentUpdate) {
                            this.applyWorkflowResponse(previous.id, workflowData);
                        }
                        return;
                    }
                }

                if (deadlineChanged) {
                    if (!this.isBackendContent(previous)) {
                        this.saving = false;
                        this.formSubmitError = 'Data contoh tidak dapat mengubah deadline di server. Gunakan konten dari backend.';
                        return;
                    }
                    try {
                        const response = await updateContentDeadline(previous.id, {
                            currentUploadDate: previous.upload_date,
                            uploadDate: nextUploadDate,
                            reason: this.form.deadline_reason,
                        });
                        workflowData = response.data ?? workflowData;
                    } catch (error) {
                        const info = describeCreateKontenError(error, 'Gagal menyimpan perubahan deadline. Silakan coba lagi.');
                        this.saving = false;
                        this.formErrors = {
                            ...this.formErrors,
                            ...(info.fields.upload_date ? { upload_date: info.fields.upload_date } : {}),
                            ...(info.fields.deadline_reason ? { deadline_reason: info.fields.deadline_reason } : {}),
                        };
                        this.formSubmitError = info.message;
                        return;
                    }
                }

                let nextContent;
                if (this.isBackendContent(previous)) {
                    // The saved values come from the server response, never from the form.
                    nextContent = contentUpdate
                        ? { ...previous, ...mapWorksheetContent(contentUpdate), events: previous.events }
                        : previous;
                } else {
                    const editResult = applyContentEdit(
                        previous,
                        { ...this.form, upload_date: previous.upload_date ?? '', deadline_reason: '' },
                        this.options,
                        this.editorCandidates,
                        { name: 'Pengguna Contoh', active: true },
                        'Baru saja',
                    );
                    if (!editResult.saved) {
                        this.saving = false;
                        this.formErrors = editResult.errors ?? {};
                        this.formSubmitError = editResult.error || 'Konten sudah diarsipkan dan tidak dapat diubah.';
                        return;
                    }
                    nextContent = editResult.content;
                    if (nextContent.production_status === POSTED_STATUS_ID) {
                        nextContent = { ...nextContent, published_date: this.form.published_date };
                    }
                }
                if (workflowData) {
                    this.bumpWorkflowVersion(nextContent.id);
                    this.historyRequestToken += 1;
                    nextContent = this.mergeWorkflowInto(nextContent, workflowData);
                }

                this.contents[idx] = nextContent;
                this.selectedId = nextContent.id;
                this.saving = false;
                this.formDirty = false;
                this.historyState = 'success';
                this.historyError = '';
                this.view = 'detail';
                if (!workflowData) {
                    this.loadDeadlineHistory(nextContent.id);
                }
                showToast({ title: 'Perubahan tersimpan', text: 'Detail konten dan kontrol produksi diperbarui.' });
                return;
            }

            await this.submitCreate();
        },

        // Create goes through POST /contents; Talent has its own endpoints and is sent afterwards, only when chosen.
        async submitCreate() {
            const picId = this.form.editor_account_id;
            const divisionId = this.editorObj(picId)?.division_id ?? null;
            if (divisionId === null) {
                this.saving = false;
                this.formErrors = { ...this.formErrors, editor_account_id: 'PIC yang dipilih belum punya divisi. Pilih PIC lain.' };
                this.formSubmitError = this.formErrors.editor_account_id;
                return;
            }
            let created;
            try {
                created = await createWorksheetContent(buildCreatePayload(this.form, divisionId));
            } catch (error) {
                const info = describeCreateKontenError(error, 'Konten gagal disimpan. Silakan coba lagi.');
                this.saving = false;
                this.formErrors = { ...this.formErrors, ...info.fields };
                this.formSubmitError = info.message;
                return;
            }

            let latest = created;
            let talentError = '';
            const talentSteps = [];
            if (this.form.talent_name) {
                talentSteps.push(() => updateContentTalent(created.id, this.form.talent_name));
            }
            if (this.form.talent_status && this.form.talent_status !== created.talent_status) {
                talentSteps.push(() => updateContentTalentStatus(created.id, this.form.talent_status));
            }
            for (const step of talentSteps) {
                try {
                    latest = await step();
                } catch (error) {
                    talentError = describeCreateKontenError(error, 'Talent belum tersimpan.').message;
                    break;
                }
            }

            const mapped = mapWorksheetContent(created);
            let content = this.mergeWorkflowInto(mapped, created);
            if (latest !== created && latest) {
                content = this.mergeWorkflowInto(content, latest);
            }
            this.contents.unshift(content);
            this.totalContents += 1;
            this.selectedId = content.id;
            this.historyRequestToken += 1;
            this.bumpWorkflowVersion(content.id);
            this.historyState = 'success';
            this.historyError = '';
            this.saving = false;
            this.formDirty = false;
            this.view = 'detail';
            if (talentError) {
                showToast({ type: 'info', title: 'Konten tersimpan, Talent belum', text: talentError });
            } else {
                showToast({ title: 'Konten tersimpan', text: 'Konten baru ditambahkan ke daftar Worksheet.' });
            }
        },

        optionLabel(group, id, fallback = '-') {
            if (!id) {
                return fallback;
            }
            return this.options[group]?.find((opt) => opt.id === id)?.label ?? this.archivedLabels[group]?.[id] ?? fallback;
        },

        productionStatusObj(id) {
            return this.options.productionStatuses.find((opt) => opt.id === id)
                ?? { label: this.archivedLabels.productionStatuses[id] ?? '-', stage: 1, semantic: 'neutral' };
        },

        editorObj(id) {
            return this.options.editors.find((ed) => ed.id === id) ?? null;
        },

        readableDate(iso) {
            return formatReadableDate(iso);
        },
    };
}

if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('createKonten', createKonten);
    });
}

export default createKonten;
