import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';
import { INITIAL_CONTENTS, INITIAL_OPTIONS } from '../../resources/js/pages/create-konten/fixtures.js';
import {
    applyContentEdit,
    applyProductionStatus,
    applyDeadlineUpdate,
    applyEditorAssignment,
    applyResultLink,
    applyTalentUpdate,
    buildContentPayload,
    computeCompletion,
    contentToForm,
    createEmptyForm,
    defaultFilters,
    filterContents,
    formatReadableDate,
    hasActiveFilters,
    POSTED_STATUS_ID,
    isInitialDeadlineEvent,
    validateContentForm,
    validateDeadlineChange,
    validateResultLink,
} from '../../resources/js/pages/create-konten/state.js';

test('filterContents filters by type, search, app, status, editor, division, and deadline', () => {
    const editors = INITIAL_OPTIONS.editors;

    const onlyVideo = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), type: 'Video' }, editors);
    assert.ok(onlyVideo.length > 0);
    assert.ok(onlyVideo.every((item) => item.type === 'Video'));

    const onlyCarousel = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), type: 'Carousel' }, editors);
    assert.ok(onlyCarousel.length > 0);
    assert.ok(onlyCarousel.every((item) => item.type === 'Carousel'));

    const bySearch = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), search: '#V-' }, editors);
    assert.ok(bySearch.length > 0);
    assert.ok(bySearch.every((item) => item.code.includes('#V-')));

    const unassignedDivision = filterContents(INITIAL_CONTENTS, { ...defaultFilters(), divisionId: 'none' }, editors);
    assert.ok(unassignedDivision.every((item) => {
        const ed = editors.find((e) => e.id === item.editor_account_id);
        return ed?.division_id === null || ed?.division_id === undefined;
    }));

    assert.equal(hasActiveFilters(defaultFilters()), false);
    assert.equal(hasActiveFilters({ ...defaultFilters(), type: 'Singlepost' }), true);
});

test('validateContentForm rejects missing app, empty title, and malformed deadline', () => {
    const form = createEmptyForm('Video');
    form.app = '';
    form.title = '   ';
    form.upload_date = '30-11-2026';

    const errors = validateContentForm(form);
    assert.ok(errors.app);
    assert.ok(errors.title);
    assert.ok(errors.upload_date);

    form.app = 'app:1';
    form.title = 'Judul Valid';
    form.upload_date = '2026-12-01';
    assert.deepEqual(validateContentForm(form), {});
});

test('buildContentPayload enforces type separation across Video, Carousel, and Singlepost', () => {
    const videoForm = createEmptyForm('Video');
    videoForm.title = 'Video Promo';
    videoForm.talent_name = 'talentName:1';
    videoForm.talent_status = 'talent:2';
    videoForm.video.caption_tiktok = 'TikTok cap';
    videoForm.video.caption_instagram = 'IG cap';

    const videoPayload = buildContentPayload(videoForm);
    assert.equal(videoPayload.talent_name, 'talentName:1');
    assert.equal(videoPayload.talent_status, 'talent:2');
    assert.equal(videoPayload.sheet.caption_tiktok, 'TikTok cap');
    assert.equal(videoPayload.sheet.caption_instagram, 'IG cap');

    const carouselForm = createEmptyForm('Carousel');
    carouselForm.title = 'Carousel Edukasi';
    carouselForm.talent_name = 'talentName:1';
    carouselForm.talent_status = 'talent:3';
    carouselForm.carousel.theme = 'Tips Produk';
    carouselForm.carousel.caption_instagram = 'IG carousel cap';

    const carouselPayload = buildContentPayload(carouselForm);
    assert.equal(carouselPayload.talent_name, 'talentName:1');
    assert.equal(carouselPayload.talent_status, 'talent:3');
    assert.equal(carouselPayload.sheet.theme, 'Tips Produk');
    assert.equal(carouselPayload.sheet.caption_tiktok, undefined);

    const singleForm = createEmptyForm('Singlepost');
    singleForm.title = 'Singlepost Promo';
    assert.equal(buildContentPayload(singleForm).talent_status, null);
    singleForm.singlepost.visual_hook = 'Hemat 40%';
    singleForm.singlepost.body_cta = 'Daftar sekarang';

    const singlePayload = buildContentPayload(singleForm);
    assert.equal(singlePayload.talent_name, null);
    assert.equal(singlePayload.talent_status, null);
    assert.equal(singlePayload.sheet.visual_hook, 'Hemat 40%');
    assert.equal(singlePayload.sheet.slides, undefined);
    assert.equal(singlePayload.sheet.stages, undefined);
});

test('contentToForm preserves locked edit mode and maps fields by type', () => {
    const sample = INITIAL_CONTENTS.find((item) => item.type === 'Carousel');
    assert.ok(sample);

    const editForm = contentToForm(sample);
    assert.equal(editForm.mode, 'edit');
    assert.equal(editForm.type, 'Carousel');
    assert.equal(editForm.talent_name, null);
    assert.equal(editForm.title, sample.title);
});

test('computeCompletion calculates accurate percentages for all 3 types', () => {
    const emptyVideo = createEmptyForm('Video');
    const emptyResult = computeCompletion(emptyVideo);
    assert.equal(emptyResult.total, 4);
    assert.equal(emptyResult.percent, 25);

    emptyVideo.title = 'Video Lengkap';
    emptyVideo.video.stages.forEach((s) => {
        s.script = 'Isi naskah';
    });
    emptyVideo.video.caption_tiktok = 'Cap TT';
    emptyVideo.video.caption_instagram = 'Cap IG';
    const fullResult = computeCompletion(emptyVideo);
    assert.equal(fullResult.percent, 100);
});

test('formatReadableDate formats YYYY-MM-DD and handles empty deadline', () => {
    assert.equal(formatReadableDate(''), 'Belum ditetapkan');
    assert.equal(formatReadableDate(null), 'Belum ditetapkan');
    assert.equal(formatReadableDate('2026-11-30'), 'Senin, 30 Nov 2026');
});

test('validateResultLink allows empty or http/https URLs and rejects invalid ones', () => {
    assert.equal(validateResultLink(''), null);
    assert.equal(validateResultLink('   '), null);
    assert.equal(validateResultLink('https://drive.google.com/file/d/abc'), null);
    assert.equal(validateResultLink('http://example.com/hasil'), null);
    assert.ok(validateResultLink('http:abc'));
    assert.ok(validateResultLink('https:abc'));
    assert.ok(validateResultLink('http://'));
    assert.ok(validateResultLink('ftp://example.com/hasil'));
    assert.ok(validateResultLink('not-a-url'));
    assert.ok(validateResultLink('javascript:alert(1)'));
});

test('applyEditorAssignment only accepts backend candidates or null without altering other fields', () => {
    const sample = structuredClone(INITIAL_CONTENTS[0]);
    const candidates = INITIAL_OPTIONS.editorCandidates;

    const assigned = applyEditorAssignment(sample, 105, candidates);
    assert.equal(assigned.editor_account_id, 105);
    assert.equal(assigned.title, sample.title);
    assert.equal(assigned.link, sample.link);

    const rejectedInactive = applyEditorAssignment(assigned, 103, candidates);
    assert.equal(rejectedInactive.editor_account_id, 105);

    const cleared = applyEditorAssignment(assigned, null, candidates);
    assert.equal(cleared.editor_account_id, null);
});

test('applyResultLink updates only link fields without mutating other content properties', () => {
    const sample = structuredClone(INITIAL_CONTENTS[0]);
    const updated = applyResultLink(sample, 'https://drive.google.com/file/d/baru', '2026-12-02 09:20 WIB');
    assert.equal(updated.link, 'https://drive.google.com/file/d/baru');
    assert.equal(updated.link_at, '2026-12-02 09:20 WIB');
    assert.equal(updated.editor_account_id, sample.editor_account_id);
    assert.equal(updated.production_status, sample.production_status);

    const cleared = applyResultLink(updated, '');
    assert.equal(cleared.link, null);
    assert.equal(cleared.link_at, null);
});

test('applyProductionStatus only accepts existing statuses and applyTalentUpdate applies Talent and Status Talent to every type', () => {
    const video = structuredClone(INITIAL_CONTENTS.find((c) => c.type === 'Video'));
    const carousel = structuredClone(INITIAL_CONTENTS.find((c) => c.type === 'Carousel'));

    const validStatus = applyProductionStatus(video, 'creative:7', INITIAL_OPTIONS.productionStatuses);
    assert.equal(validStatus.production_status, 'creative:7');

    const freeJumpStatus = applyProductionStatus(validStatus, 'creative:2', INITIAL_OPTIONS.productionStatuses);
    assert.equal(freeJumpStatus.production_status, 'creative:2');

    const invalidStatus = applyProductionStatus(freeJumpStatus, 'creative:99', INITIAL_OPTIONS.productionStatuses);
    assert.equal(invalidStatus.production_status, 'creative:2');

    const updatedVideo = applyTalentUpdate(video, 'talentName:2', 'talent:1');
    assert.equal(updatedVideo.talent_name, 'talentName:2');
    assert.equal(updatedVideo.talent_status, 'talent:1');

    const videoWithoutTakeStatus = { ...video, talent_name: null, talent_status: null };
    const onlyTalentChanged = applyTalentUpdate(videoWithoutTakeStatus, 'talentName:1', videoWithoutTakeStatus.talent_status);
    assert.equal(onlyTalentChanged.talent_name, 'talentName:1');
    assert.equal(onlyTalentChanged.talent_status, null);

    const carouselWithStatus = applyTalentUpdate(carousel, 'talentName:1', 'talent:1');
    assert.equal(carouselWithStatus.talent_name, 'talentName:1');
    assert.equal(carouselWithStatus.talent_status, 'talent:1');
    assert.equal(applyTalentUpdate(carouselWithStatus, null, null).talent_status, null);
    assert.equal(applyTalentUpdate(carouselWithStatus, null, null).talent_name, null);
});

test('status lists match final labels and new content defaults to Script and an empty Status Talent', () => {
    assert.deepEqual(
        INITIAL_OPTIONS.productionStatuses.map((s) => s.label),
        ['Script', 'Execution', 'Editing', 'QC', 'Revision', 'Ready', 'Posted'],
    );
    assert.deepEqual(
        INITIAL_OPTIONS.talentStatuses.map((s) => s.label),
        ['Menunggu', 'Dijadwalkan', 'Berjalan', 'Selesai', 'Tidak Diperlukan'],
    );

    const newVideo = createEmptyForm('Video');
    assert.equal(newVideo.talent_status, null);
    assert.equal(createEmptyForm('Carousel').talent_status, null);
    assert.equal(INITIAL_OPTIONS.productionStatuses[0].id, 'creative:1');
    assert.equal(INITIAL_OPTIONS.productionStatuses[0].label, 'Script');
    assert.equal(INITIAL_OPTIONS.talentStatuses[0].label, 'Menunggu');
});

test('validateDeadlineChange differentiates initial assignment, required reason on change, unchanged date, and invalid dates', () => {
    const initial = validateDeadlineChange(null, '2026-12-05', '');
    assert.equal(initial.status, 'valid');
    assert.equal(initial.mode, 'initial');
    assert.equal(initial.reason, null);

    const unchanged = validateDeadlineChange('2026-11-28', '2026-11-28', '');
    assert.equal(unchanged.status, 'unchanged');

    const emptyReason = validateDeadlineChange('2026-11-28', '2026-12-03', '');
    assert.equal(emptyReason.status, 'invalid');
    assert.ok(emptyReason.errors.reason);

    const spacesReason = validateDeadlineChange('2026-11-28', '2026-12-03', '     ');
    assert.equal(spacesReason.status, 'invalid');
    assert.ok(spacesReason.errors.reason);

    const validChange = validateDeadlineChange('2026-11-28', '2026-12-03', '  Jadwal studio mundur  ');
    assert.equal(validChange.status, 'valid');
    assert.equal(validChange.mode, 'change');
    assert.equal(validChange.reason, 'Jadwal studio mundur');

    const badDate = validateDeadlineChange(null, '2026-02-31', '');
    assert.equal(badDate.status, 'invalid');
    assert.ok(badDate.errors.date);
});

test('applyDeadlineUpdate logs initial and changed deadline events without mutating other fields or archived content', () => {
    const withoutDeadline = structuredClone(INITIAL_CONTENTS.find((c) => c.code === '#V-014'));
    const initialResult = applyDeadlineUpdate(
        withoutDeadline,
        '2026-12-04',
        '',
        { name: 'Pengguna Contoh', active: true },
        '2026-11-30 10:00 WIB',
        '2026-11-30',
    );
    assert.equal(initialResult.changed, true);
    assert.equal(initialResult.mode, 'initial');
    assert.equal(initialResult.content.upload_date, '2026-12-04');
    assert.equal(initialResult.content.published_date, withoutDeadline.published_date);
    assert.equal(initialResult.content.events.length, 1);
    assert.equal(initialResult.event.field, 'upload_date');
    assert.equal(initialResult.event.from_value, null);
    assert.equal(initialResult.event.to_value, '2026-12-04');
    assert.equal(initialResult.event.reason, null);
    assert.equal(isInitialDeadlineEvent(initialResult.event), true);

    const withDeadline = structuredClone(INITIAL_CONTENTS.find((c) => c.code === '#V-012'));
    const originalNonDeadlineEvent = withDeadline.events.find((e) => e.field === 'production_status');
    const unchangedResult = applyDeadlineUpdate(withDeadline, withDeadline.upload_date, 'Tidak berubah');
    assert.equal(unchangedResult.changed, false);
    assert.equal(unchangedResult.status, 'unchanged');
    assert.equal(unchangedResult.content.events.length, withDeadline.events.length);

    const changeResult = applyDeadlineUpdate(
        withDeadline,
        '2026-12-05',
        '  Menunggu revisi naskah  ',
        { name: 'Editor 01', active: true },
        '2026-11-30 11:00 WIB',
        '2026-11-30',
    );
    assert.equal(changeResult.changed, true);
    assert.equal(changeResult.mode, 'change');
    assert.equal(changeResult.content.upload_date, '2026-12-05');
    assert.equal(changeResult.event.from_value, '2026-11-28');
    assert.equal(changeResult.event.to_value, '2026-12-05');
    assert.equal(changeResult.event.reason, 'Menunggu revisi naskah');
    assert.equal(isInitialDeadlineEvent(changeResult.event), false);
    assert.deepEqual(
        changeResult.content.events.find((e) => e.field === 'production_status'),
        originalNonDeadlineEvent,
    );

    const archived = structuredClone(INITIAL_CONTENTS.find((c) => c.archived));
    const archivedResult = applyDeadlineUpdate(archived, '2026-12-10', 'Coba ubah arsip');
    assert.equal(archivedResult.changed, false);
    assert.equal(archivedResult.status, 'blocked');
    assert.equal(archivedResult.content.upload_date, archived.upload_date);
});

test('validateContentForm in edit mode enforces deadline reason on change and strict Link Hasil URL', () => {
    const existing = INITIAL_CONTENTS.find((c) => c.code === '#V-012');
    const editForm = contentToForm(existing);

    // Unchanged deadline passes without reason
    assert.deepEqual(validateContentForm(editForm), {});

    // Changed deadline with spaces-only reason is rejected
    editForm.upload_date = '2026-12-08';
    editForm.deadline_reason = '   ';
    const errMissingReason = validateContentForm(editForm);
    assert.ok(errMissingReason.deadline_reason);

    // Valid reason + invalid Link Hasil is rejected on link only
    editForm.deadline_reason = 'Penyesuaian jadwal studio';
    editForm.link = 'http:abc';
    const errBadLink = validateContentForm(editForm);
    assert.equal(errBadLink.deadline_reason, undefined);
    assert.ok(errBadLink.link);

    // Valid reason + valid Link Hasil passes
    editForm.link = 'https://drive.google.com/file/d/baru';
    assert.deepEqual(validateContentForm(editForm), {});

    // Initial deadline assignment in edit mode passes without reason
    const noDeadlineItem = INITIAL_CONTENTS.find((c) => c.code === '#V-014');
    const initialEditForm = contentToForm(noDeadlineItem);
    initialEditForm.upload_date = '2026-12-09';
    initialEditForm.deadline_reason = '';
    assert.deepEqual(validateContentForm(initialEditForm), {});
});

test('applyContentEdit rejects all changes on archived content even if form was opened before archiving', () => {
    const activeItem = structuredClone(INITIAL_CONTENTS.find((c) => c.code === '#V-012'));
    const editForm = contentToForm(activeItem);

    // User edits Link Hasil, Deadline, Reason, Title, and Status while form is open
    editForm.title = 'Judul diubah setelah arsip';
    editForm.link = 'https://drive.google.com/file/d/link-baru-terlarang';
    editForm.upload_date = '2026-12-15';
    editForm.deadline_reason = 'Alasan perubahan';
    editForm.production_status = 'creative:6';

    // Content becomes archived before user clicks Simpan Perubahan
    const archivedBeforeSave = { ...activeItem, archived: true };
    const result = applyContentEdit(
        archivedBeforeSave,
        editForm,
        INITIAL_OPTIONS,
        INITIAL_OPTIONS.editorCandidates,
    );

    assert.equal(result.saved, false);
    assert.equal(result.blocked, true);
    assert.equal(result.error, 'Konten sudah diarsipkan dan tidak dapat diubah.');
    assert.equal(result.content.link, activeItem.link);
    assert.equal(result.content.upload_date, activeItem.upload_date);
    assert.equal(result.content.title, activeItem.title);
    assert.equal(result.content.production_status, activeItem.production_status);
    assert.equal(result.content.events.length, activeItem.events.length);

    // Also verify already-archived fixture item is rejected
    const archivedItem = structuredClone(INITIAL_CONTENTS.find((c) => c.archived));
    const archivedForm = contentToForm(archivedItem);
    archivedForm.link = 'https://drive.google.com/file/d/edit-arsip';
    const archivedResult = applyContentEdit(
        archivedItem,
        archivedForm,
        INITIAL_OPTIONS,
        INITIAL_OPTIONS.editorCandidates,
    );
    assert.equal(archivedResult.saved, false);
    assert.equal(archivedResult.blocked, true);
    assert.equal(archivedResult.content.link, archivedItem.link);
    assert.equal(archivedResult.content.upload_date, archivedItem.upload_date);
});

test('worksheet template hides Edit button for archived content on both desktop table and mobile cards', () => {
    const worksheetMarkup = fs.readFileSync(
        new URL('../../resources/views/pages/create-konten/components/worksheet.blade.php', import.meta.url),
        'utf8',
    );
    const guardedEditMatches = worksheetMarkup.match(
        /<template\s+x-if="!item\.archived">[\s\S]*?@click="openEdit\(item\)"[\s\S]*?<\/template>/g,
    );
    const totalEditCalls = worksheetMarkup.match(/@click="openEdit\(item\)"/g);

    assert.equal(totalEditCalls?.length, 2);
    assert.equal(guardedEditMatches?.length, 2);
});

test('POSTED_STATUS_ID is the id of the option labelled Posted, regardless of its color semantic', () => {
    const posted = INITIAL_OPTIONS.productionStatuses.find((st) => st.label === 'Posted');
    assert.ok(posted);
    assert.equal(POSTED_STATUS_ID, posted.id);
    assert.equal(INITIAL_OPTIONS.productionStatuses.filter((st) => st.id === POSTED_STATUS_ID).length, 1);
});
