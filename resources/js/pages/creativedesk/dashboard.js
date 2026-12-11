import Alpine from 'alpinejs';
import { describeError, fetchFilterOptions } from './api';
import {
    ALL,
    activeCount,
    defaultState,
    extractValidationErrors,
    fromUrlQuery,
    presetOf,
    toContractFilter,
    toUrlQuery,
} from './filter-state';
import { PRESETS, calendarDays, formatRange, monthLabel, pickDate, presetRange, shiftMonth } from './period';
import creativeDeskContribution from './contribution';
import creativeDeskDeadline from './deadline';
import creativeDeskQueue from './queue';
import creativeDeskTarget from './target';

// Values match the SAV-16 contract so they go to the URL and API unchanged.
export const CONTENT_TYPES = [
    { value: ALL, label: 'Semua' },
    { value: 'Video', label: 'Video' },
    { value: 'Carousel', label: 'Carousel' },
    { value: 'Singlepost', label: 'Singlepost' },
];

// Event every panel integration listens to; detail = { filter (contract filter), query }.
export const FILTER_EVENT = 'creativedesk-filter-change';
// Master options for panel-level controls (Divisi, PIC Produksi); detail = mapped /filters options.
export const OPTIONS_EVENT = 'creativedesk-filter-options';
// Dispatched by panels when a Dashboard API returns 422; detail = raw 422 error or describeError() output.
export const FILTER_ERROR_EVENT = 'creativedesk-filter-error';

const MONTH_PREFIX = /^\d{4}-(0[1-9]|1[0-2])/;
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

const safeMonth = (value, fallback) => (
    typeof value === 'string' && MONTH_PREFIX.test(value) ? value.slice(0, 7) : fallback.slice(0, 7)
);

// Dashboard shell (SAV-18) with global filter wiring (SAV-19): options from /filters, URL state,
// backend 422 error feedback without auto-reset, reset, and one filter-change event for all panels.
export function createCreativeDeskDashboard(today) {
    let onThemeChange = null;
    let onFilterError = null;
    const defaults = defaultState(today);
    const initial = fromUrlQuery(window.location.search, defaults);

    return {
        darkMode: document.documentElement.getAttribute('data-ck-theme') === 'dark',
        contentTypes: CONTENT_TYPES,
        presets: PRESETS,
        apps: [],
        optionsLoaded: false,
        optionsError: null,
        defaults,
        ...initial,
        periodError: null,
        appError: null,
        preset: 'this_month',
        picking: false,
        month: safeMonth(initial.to, today),
        open: null,

        init() {
            this.darkMode = window.localStorage?.getItem('simarsel.createKonten.theme') === 'dark';
            document.documentElement.setAttribute('data-ck-page', 'true');
            document.documentElement.setAttribute('data-ck-theme', this.darkMode ? 'dark' : 'light');

            onThemeChange = (event) => {
                this.darkMode = Boolean(event?.detail?.darkMode);
            };
            window.addEventListener('creative-desk:theme-changed', onThemeChange);

            onFilterError = (event) => {
                this.handleFilterError(event?.detail);
            };
            window.addEventListener(FILTER_ERROR_EVENT, onFilterError);

            this.preset = presetOf(this.from, this.to, today);
            this.month = safeMonth(this.to, today);
            this.$watch(
                () => [this.type, this.app, this.from, this.to, this.picking].join('|'),
                () => this.apply({ syncUrl: true }),
            );
            this.loadOptions();
            // Dispatch initial filter without rewriting URL so invalid URL params stay intact for backend 422.
            this.$nextTick(() => this.apply({ syncUrl: false }));
        },

        destroy() {
            if (onThemeChange) {
                window.removeEventListener('creative-desk:theme-changed', onThemeChange);
                onThemeChange = null;
            }
            if (onFilterError) {
                window.removeEventListener(FILTER_ERROR_EVENT, onFilterError);
                onFilterError = null;
            }
        },

        async loadOptions() {
            this.optionsError = null;

            try {
                const options = await fetchFilterOptions();
                this.apps = options.apps;
                this.optionsLoaded = true;
                window.dispatchEvent(new CustomEvent(OPTIONS_EVENT, { detail: options }));
            } catch (error) {
                this.optionsError = describeError(error).message;
            }
        },

        // Surface backend 422 messages in the filter area while keeping current selection and URL intact.
        handleFilterError(error) {
            const { period, app } = extractValidationErrors(error);

            if (period) {
                this.periodError = period;
                this.preset = 'custom';
            }

            if (app) {
                this.appError = app;
            }
        },

        get filterErrors() {
            return [this.periodError, this.appError].filter(Boolean);
        },

        get hasFilterError() {
            return this.filterErrors.length > 0;
        },

        get filter() {
            return toContractFilter(this);
        },

        get activeFilters() {
            return activeCount(this, this.defaults, { period: this.periodError, app: this.appError });
        },

        // Keep the URL in step (when changed by the user) and notify every panel; skipped mid range pick.
        apply({ syncUrl = true } = {}) {
            if (this.picking) return;

            let query;
            if (syncUrl) {
                query = toUrlQuery(this, this.defaults);
                window.history.replaceState(window.history.state, '', `${window.location.pathname}${query ? `?${query}` : ''}`);
            } else {
                query = window.location.search.replace(/^\?/, '');
            }

            window.dispatchEvent(new CustomEvent(FILTER_EVENT, { detail: { filter: this.filter, query } }));
        },

        reset() {
            const unchanged = this.type === this.defaults.type
                && this.app === this.defaults.app
                && this.from === this.defaults.from
                && this.to === this.defaults.to;

            this.periodError = null;
            this.appError = null;
            Object.assign(this, this.defaults, {
                preset: 'this_month',
                picking: false,
                month: this.defaults.to.slice(0, 7),
            });
            this.close();

            if (unchanged) {
                this.apply({ syncUrl: true });
            }
        },

        selectType(value) {
            this.type = value;
        },

        // Arrow keys move the selection inside the segmented control (radio group pattern).
        moveType(step, event) {
            const values = this.contentTypes.map((item) => item.value);
            const next = values[(values.indexOf(this.type) + step + values.length) % values.length];

            this.type = next;
            event.currentTarget.querySelector(`[data-type="${next}"]`)?.focus();
        },

        get appLabel() {
            if (this.app === null) return 'Semua Apps';

            const found = this.apps.find((item) => item.value === this.app);
            if (found) return found.label;
            if (this.appError) return 'App tidak tersedia';

            return this.optionsLoaded ? this.app : 'Memuat Apps…';
        },

        selectApp(value) {
            this.appError = null;
            this.app = value;
            this.close();
        },

        get periodLabel() {
            if (this.periodError) return 'Periode tidak valid';

            if (ISO_DATE.test(this.from) && ISO_DATE.test(this.to)) {
                const formatted = formatRange(this.from, this.to);
                if (!formatted.includes('NaN') && !formatted.includes('undefined')) {
                    return formatted;
                }
            }

            return [this.from, this.to].filter(Boolean).join(' s/d ') || 'Periode tidak valid';
        },

        selectPreset(value) {
            this.periodError = null;
            this.preset = value;
            this.picking = false;

            if (value !== 'custom') {
                Object.assign(this, presetRange(value, today));
                this.month = this.to.slice(0, 7);
                this.close();
            }
        },

        get monthName() {
            return monthLabel(this.month);
        },

        get days() {
            return calendarDays(this.month);
        },

        shiftMonth(delta) {
            this.month = shiftMonth(this.month, delta);
        },

        pick(date) {
            this.periodError = null;
            this.preset = 'custom';
            Object.assign(this, pickDate(this, date));
        },

        inRange(date) {
            return date >= this.from && date <= this.to;
        },

        toggle(name) {
            this.open = this.open === name ? null : name;
        },

        // Escape and outside clicks close the panel; Escape also returns focus to its trigger.
        close(focus = false) {
            const name = this.open;
            this.open = null;
            this.picking = false;

            if (focus && name) {
                this.$refs[`${name}Trigger`]?.focus();
            }
        },
    };
}

Alpine.data('creativeDeskDashboard', createCreativeDeskDashboard);
Alpine.data('creativeDeskContribution', creativeDeskContribution);
Alpine.data('creativeDeskDeadline', creativeDeskDeadline);
Alpine.data('creativeDeskQueue', creativeDeskQueue);
Alpine.data('creativeDeskTarget', creativeDeskTarget);
